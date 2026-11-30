<?php

namespace Tests\Unit\Documents;

use App\Modules\Documents\Scanning\ClamAvScanner;
use App\Modules\Documents\Scanning\ScannerUnavailable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The clamd client without a network: strict reply interpretation and the
 * zINSTREAM wire format over a local socket pair (M2 Stage 6, D-038, D-088).
 */
class ClamAvScannerTest extends TestCase
{
    /** @var resource|null the "server" end of the socket pair */
    private $server = null;

    protected function tearDown(): void
    {
        if (is_resource($this->server)) {
            fclose($this->server);
        }
        parent::tearDown();
    }

    /** A scanner whose connection is one end of a socket pair; $reply is queued on the other end. */
    private function scanner(string $reply, int $maxStreamBytes = 6291456, int $readTimeout = 2): ClamAvScanner
    {
        [$client, $this->server] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        fwrite($this->server, $reply);

        return new ClamAvScanner('unused', 0, 1.0, $readTimeout, 8192, $maxStreamBytes, fn () => $client);
    }

    /** Everything the scanner sent (call after it has closed its end). */
    private function sent(): string
    {
        return stream_get_contents($this->server);
    }

    /** @return resource */
    private function content(string $bytes)
    {
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $bytes);
        rewind($stream);

        return $stream;
    }

    public function test_only_the_exact_ok_reply_is_clean(): void
    {
        $this->assertTrue(ClamAvScanner::interpret('stream: OK')->isClean());
    }

    public function test_found_replies_are_infected_including_heuristics(): void
    {
        $result = ClamAvScanner::interpret('stream: Win.Test.EICAR_HDB-1 FOUND');
        $this->assertFalse($result->isClean());
        $this->assertSame('Win.Test.EICAR_HDB-1', $result->threat);

        $this->assertSame('Heuristics.Limits.Exceeded.MaxFileSize', ClamAvScanner::interpret('stream: Heuristics.Limits.Exceeded.MaxFileSize FOUND')->threat);
        $this->assertSame('Heuristics.Encrypted.PDF', ClamAvScanner::interpret('stream: Heuristics.Encrypted.PDF FOUND')->threat);
    }

    /** @return array<string, array{string}> */
    public static function notVerdicts(): array
    {
        return [
            'empty' => [''],
            'error' => ['INSTREAM size limit exceeded. ERROR'],
            'other error' => ['stream: Can\'t allocate memory ERROR'],
            'trailing space' => ['stream: OK '],
            'trailing newline' => ["stream: OK\n"],
            'upper case' => ['STREAM: OK'],
            'no name' => ['stream:  FOUND'],
            'space in name' => ['stream: Some Threat FOUND'],
            'unrelated' => ['PONG'],
            'ok inside text' => ['xstream: OK'],
        ];
    }

    #[DataProvider('notVerdicts')]
    public function test_anything_else_is_never_clean(string $reply): void
    {
        $this->expectException(ScannerUnavailable::class);
        ClamAvScanner::interpret($reply);
    }

    public function test_instream_sends_length_prefixed_chunks_and_a_zero_terminator(): void
    {
        $content = str_repeat('a', 8192).str_repeat('b', 8192).str_repeat('c', 100);

        $result = $this->scanner("stream: OK\0")->scan($this->content($content));

        $this->assertTrue($result->isClean());
        $this->assertSame(
            "zINSTREAM\0"
            .pack('N', 8192).str_repeat('a', 8192)
            .pack('N', 8192).str_repeat('b', 8192)
            .pack('N', 100).str_repeat('c', 100)
            .pack('N', 0),
            $this->sent(),
        );
    }

    public function test_an_empty_file_sends_only_the_terminator(): void
    {
        $this->scanner("stream: OK\0")->scan($this->content(''));

        $this->assertSame("zINSTREAM\0".pack('N', 0), $this->sent());
    }

    public function test_a_found_reply_over_the_wire_is_infected(): void
    {
        $result = $this->scanner("stream: Win.Test.EICAR_HDB-1 FOUND\0")->scan($this->content('x'));

        $this->assertSame('Win.Test.EICAR_HDB-1', $result->threat);
    }

    public function test_content_over_the_limit_is_refused_before_it_is_sent(): void
    {
        $scanner = $this->scanner("stream: OK\0", maxStreamBytes: 10);

        try {
            $scanner->scan($this->content(str_repeat('z', 20)));
            $this->fail('Expected ScannerUnavailable.');
        } catch (ScannerUnavailable) {
            $this->assertSame("zINSTREAM\0", $this->sent(), 'No chunk beyond the limit is sent.');
        }
    }

    /**
     * A controlled stream: each read returns the next scripted value; EOF is
     * reported only when the script is exhausted and $endsAtEof is true.
     *
     * @param  list<string|false>  $script
     * @return resource
     */
    private function scripted(array $script, bool $endsAtEof)
    {
        if (! in_array('ytp-scripted', stream_get_wrappers(), true)) {
            stream_wrapper_register('ytp-scripted', ScriptedStream::class);
        }
        ScriptedStream::$script = $script;
        ScriptedStream::$endsAtEof = $endsAtEof;

        return fopen('ytp-scripted://content', 'r');
    }

    public function test_an_empty_read_before_eof_is_never_treated_as_the_end_of_the_file(): void
    {
        // The source yields part of the file, then empty reads without ever reaching EOF.
        // The scanner itself would answer "stream: OK" if it were told the stream had ended.
        $scanner = $this->scanner("stream: OK\0");

        try {
            $scanner->scan($this->scripted(['part-1'], endsAtEof: false));
            $this->fail('Expected ScannerUnavailable: the whole file was never read.');
        } catch (ScannerUnavailable $e) {
            $this->assertStringContainsString('stopped before its end', $e->getMessage());
        }

        // The partial content was sent, but never the zero-length terminator that would
        // tell clamd the file is complete, so clamd never gives a verdict on it.
        $this->assertSame("zINSTREAM\0".pack('N', 6).'part-1', $this->sent());
    }

    public function test_a_transient_empty_read_followed_by_more_data_still_scans_the_whole_file(): void
    {
        $result = $this->scanner("stream: OK\0")->scan($this->scripted(['abc', '', 'def'], endsAtEof: true));

        $this->assertTrue($result->isClean());
        $this->assertSame("zINSTREAM\0".pack('N', 3).'abc'.pack('N', 3).'def'.pack('N', 0), $this->sent());
    }

    public function test_a_read_error_mid_file_is_not_a_verdict_and_sends_no_terminator(): void
    {
        $scanner = $this->scanner("stream: OK\0");

        try {
            $scanner->scan($this->scripted(['abc', false], endsAtEof: false));
            $this->fail('Expected ScannerUnavailable.');
        } catch (ScannerUnavailable) {
            $this->assertSame("zINSTREAM\0".pack('N', 3).'abc', $this->sent());
        }
    }

    public function test_a_connection_closed_without_a_reply_is_not_a_verdict(): void
    {
        $scanner = $this->scanner('stream: OK'); // no terminating NUL
        fclose($this->server);
        $this->server = null;

        $this->expectException(ScannerUnavailable::class);
        $scanner->scan($this->content('x'));
    }

    public function test_a_silent_scanner_times_out(): void
    {
        $this->expectException(ScannerUnavailable::class);
        $this->expectExceptionMessage('timed out');
        $this->scanner('', readTimeout: 1)->scan($this->content('x'));
    }

    public function test_an_unreachable_scanner_is_not_a_verdict(): void
    {
        $scanner = new ClamAvScanner('unused', 0, connector: fn () => false);

        $this->expectException(ScannerUnavailable::class);
        $scanner->scan($this->content('x'));
    }

    public function test_ping_needs_pong(): void
    {
        $this->scanner("PONG\0")->ping();
        $this->assertSame("zPING\0", $this->sent());

        $this->expectException(ScannerUnavailable::class);
        $this->scanner("NOPE\0")->ping();
    }

    public function test_version_is_read_and_checked(): void
    {
        $this->assertSame('ClamAV 1.5.5/28191/Sun Nov 22 06:27:13 2026', $this->scanner("ClamAV 1.5.5/28191/Sun Nov 22 06:27:13 2026\0")->version());

        $this->expectException(ScannerUnavailable::class);
        $this->scanner("something else\0")->version();
    }
}

/**
 * Test double for ClamAvScannerTest: a read-only stream whose reads follow a
 * fixed script (strings, empty strings or false), so partial-read behaviour is
 * deterministic and independent of timing or the operating system.
 */
final class ScriptedStream
{
    /** @var list<string|false> */
    public static array $script = [];

    public static bool $endsAtEof = false;

    /** @var resource|null */
    public $context;

    /** @var list<string|false> */
    private array $pieces = [];

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        $this->pieces = self::$script;

        return true;
    }

    public function stream_read(int $count): string|false
    {
        return $this->pieces === [] ? '' : array_shift($this->pieces);
    }

    public function stream_eof(): bool
    {
        return self::$endsAtEof && $this->pieces === [];
    }

    /** @return array<int|string, int> */
    public function stream_stat(): array
    {
        return [];
    }
}
