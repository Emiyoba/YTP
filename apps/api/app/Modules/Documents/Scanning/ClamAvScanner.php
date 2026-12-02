<?php

namespace App\Modules\Documents\Scanning;

use Closure;

/**
 * Minimal clamd client over TCP (M2 Stage 6, D-088): zPING, zVERSION and
 * zINSTREAM, using PHP streams only (no extension or library).
 *
 * Fail closed (D-038): scan() returns a ScanResult only for an exact clean
 * reply or a FOUND reply; everything else throws ScannerUnavailable.
 */
final class ClamAvScanner implements MalwareScanner
{
    private const MAX_REPLY_BYTES = 1024;

    /**
     * Consecutive empty reads tolerated before the content source is treated as
     * stalled. Blocking file and storage streams return data or reach EOF; a
     * small bound allows a transient empty read without risking an endless loop.
     */
    private const MAX_EMPTY_READS = 3;

    /**
     * @param  Closure(): (resource|false)|null  $connector  Opens the connection (tests); defaults to TCP.
     */
    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly float $connectTimeout = 3.0,
        private readonly int $readTimeout = 30,
        private readonly int $chunkBytes = 8192,
        private readonly int $maxStreamBytes = 6291456,
        private readonly ?Closure $connector = null,
    ) {}

    /** @param array{host: string, port: int, connect_timeout: float, read_timeout: int, chunk_bytes: int, max_stream_bytes: int} $config */
    public static function fromConfig(array $config): self
    {
        return new self(
            $config['host'], $config['port'], $config['connect_timeout'],
            $config['read_timeout'], $config['chunk_bytes'], $config['max_stream_bytes'],
        );
    }

    /** Throws unless the scanner answers PONG. */
    public function ping(): void
    {
        if ($this->command('zPING') !== 'PONG') {
            throw new ScannerUnavailable('The scanner did not answer PING.');
        }
    }

    /** The engine and signature version, e.g. "ClamAV 1.5.5/28191/Sun Nov 22 06:27:13 2026". */
    public function version(): string
    {
        $reply = $this->command('zVERSION');
        if (! str_starts_with($reply, 'ClamAV ')) {
            throw new ScannerUnavailable('Unrecognised scanner version reply.');
        }

        return $reply;
    }

    /**
     * Streams the content to clamd and returns its verdict.
     *
     * @param  resource  $stream  readable stream positioned at the start of the content
     */
    public function scan($stream): ScanResult
    {
        $socket = $this->connect();

        try {
            $this->write($socket, "zINSTREAM\0");
            $sent = 0;
            $emptyReads = 0;
            while (! feof($stream)) {
                $chunk = fread($stream, $this->chunkBytes);
                if ($chunk === false) {
                    throw new ScannerUnavailable('The content could not be read for scanning.');
                }
                if ($chunk === '') {
                    // An empty read is not the end of the file: only feof() confirms that.
                    // A stalled source (a timed-out read, or repeated empty reads) means the
                    // whole file cannot be scanned, so no terminator is sent and no verdict given.
                    if (feof($stream)) {
                        break;
                    }
                    if ((stream_get_meta_data($stream)['timed_out'] ?? false) || ++$emptyReads >= self::MAX_EMPTY_READS) {
                        throw new ScannerUnavailable('The content stream stopped before its end.');
                    }

                    continue;
                }
                $emptyReads = 0;
                $sent += strlen($chunk);
                if ($sent > $this->maxStreamBytes) {
                    throw new ScannerUnavailable('The content is larger than the scanner accepts.');
                }
                $this->write($socket, pack('N', strlen($chunk)).$chunk);
            }

            // Only now, at confirmed end of file, tell clamd the content is complete.
            $this->write($socket, pack('N', 0));

            return self::interpret($this->read($socket));
        } finally {
            fclose($socket);
        }
    }

    /**
     * Strict interpretation of a zINSTREAM reply (without its terminating NUL).
     * Only "stream: OK" is clean; "stream: <name> FOUND" (including heuristic and
     * limit detections) is infected; anything else is not a verdict.
     */
    public static function interpret(string $reply): ScanResult
    {
        if ($reply === 'stream: OK') {
            return ScanResult::clean();
        }
        if (preg_match('/\Astream: ([\x21-\x7E]{1,200}) FOUND\z/', $reply, $m) === 1) {
            return ScanResult::infected($m[1]);
        }

        throw new ScannerUnavailable('Unrecognised scanner reply.');
    }

    private function command(string $command): string
    {
        $socket = $this->connect();

        try {
            $this->write($socket, $command."\0");

            return $this->read($socket);
        } finally {
            fclose($socket);
        }
    }

    /** @return resource */
    private function connect()
    {
        $socket = $this->connector !== null
            ? ($this->connector)()
            : self::quietly(fn () => stream_socket_client("tcp://{$this->host}:{$this->port}", $errno, $errstr, $this->connectTimeout));

        if (! is_resource($socket)) {
            throw new ScannerUnavailable('The scanner is unreachable.');
        }
        stream_set_timeout($socket, $this->readTimeout);

        return $socket;
    }

    /** @param resource $socket */
    private function write($socket, string $data): void
    {
        $length = strlen($data);
        for ($written = 0; $written < $length; $written += $bytes) {
            $bytes = self::quietly(fn () => fwrite($socket, substr($data, $written)));
            if ($bytes === false || $bytes === 0) {
                throw new ScannerUnavailable('The scanner closed the connection.');
            }
        }
    }

    /**
     * Socket warnings (for example a broken pipe) are expected failure modes here:
     * they become ScannerUnavailable through the return value, not PHP warnings.
     *
     * @template T
     *
     * @param  Closure(): T  $operation
     * @return T
     */
    private static function quietly(Closure $operation): mixed
    {
        set_error_handler(static fn (): bool => true);

        try {
            return $operation();
        } finally {
            restore_error_handler();
        }
    }

    /** Reads one NUL-terminated reply. @param resource $socket */
    private function read($socket): string
    {
        $reply = '';
        while (! str_contains($reply, "\0")) {
            $chunk = self::quietly(fn () => fread($socket, 256));
            if (stream_get_meta_data($socket)['timed_out']) {
                throw new ScannerUnavailable('The scanner timed out.');
            }
            if ($chunk === false || ($chunk === '' && feof($socket))) {
                throw new ScannerUnavailable('The scanner closed the connection without a reply.');
            }
            $reply .= $chunk;
            if (strlen($reply) > self::MAX_REPLY_BYTES) {
                throw new ScannerUnavailable('The scanner reply was too long.');
            }
        }

        return substr($reply, 0, (int) strpos($reply, "\0"));
    }
}
