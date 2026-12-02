<?php

namespace App\Modules\Documents\Support;

use Illuminate\Http\UploadedFile;

/**
 * Upload checks without parsing (D-088 items 2 and 6): the extension, the type
 * PHP's built-in fileinfo detects and the file signature at byte 0 must agree.
 * The browser's declared content type is ignored. Nothing is decoded, rendered
 * or decompressed here; content is judged by the malware scanner.
 */
final class FileInspector
{
    /**
     * @return array{extension: string, mime: string}|null the canonical type, or null when the file is not acceptable
     */
    public static function detect(UploadedFile $file): ?array
    {
        $extension = strtolower((string) $file->getClientOriginalExtension());
        $path = $file->getRealPath();
        if ($path === false || ! is_readable($path)) {
            return null;
        }

        foreach (config('documents.types') as $canonical => $type) {
            if (! in_array($extension, $type['extensions'], true)) {
                continue;
            }
            $detected = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
            $head = (string) file_get_contents($path, false, null, 0, strlen($type['signature']));

            return $detected === $type['mime'] && $head === $type['signature']
                ? ['extension' => $canonical, 'mime' => $type['mime']]
                : null;
        }

        return null;
    }

    /**
     * A display name safe to store and to send back as a download name: no path,
     * no control or bidirectional-override characters, at most 255 characters,
     * always ending in the canonical extension.
     */
    public static function cleanName(string $original, string $extension): string
    {
        $name = str_replace('\\', '/', $original);
        $name = basename($name);
        $name = (string) preg_replace('/[\p{Cc}\p{Cf}\x{2028}\x{2029}]/u', '', $name);
        $name = trim((string) preg_replace('/\s+/u', ' ', $name), ' .');
        $stem = (string) preg_replace('/\.[^.]*$/', '', $name);
        $stem = mb_substr($stem === '' ? 'document' : $stem, 0, 240);

        return $stem.'.'.$extension;
    }
}
