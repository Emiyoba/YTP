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
     * @param  string  $set  `types` (evidence: PDF, JPG, PNG) or `cv_types` (uploaded CVs: PDF, DOCX)
     * @return array{extension: string, mime: string}|null the canonical type, or null when the file is not acceptable
     */
    public static function detect(UploadedFile $file, string $set = 'types'): ?array
    {
        $extension = strtolower((string) $file->getClientOriginalExtension());
        $path = $file->getRealPath();
        if ($path === false || ! is_readable($path)) {
            return null;
        }

        foreach (config("documents.{$set}") as $canonical => $type) {
            if (! in_array($extension, $type['extensions'], true)) {
                continue;
            }
            $detected = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
            $head = (string) file_get_contents($path, false, null, 0, strlen($type['signature']));
            if ($detected !== $type['mime'] || $head !== $type['signature']) {
                return null;
            }
            if ($canonical === 'docx' && ! self::isPlainWordDocument($path)) {
                return null;
            }

            return ['extension' => $canonical, 'mime' => $type['mime']];
        }

        return null;
    }

    /**
     * A DOCX must be a Word document without macros or embedded controls. Only the archive's
     * entry names are read (its central directory); nothing is extracted or decompressed.
     */
    public static function isPlainWordDocument(string $path): bool
    {
        $zip = new \ZipArchive;
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            return false;
        }
        try {
            $hasDocument = false;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = strtolower((string) $zip->getNameIndex($i));
                if (preg_match('#(^|/)vbaproject\.bin$|(^|/)vbadata\.xml$|(^|/)activex/|\.bin$#', $name)) {
                    return false;
                }
                $hasDocument = $hasDocument || $name === 'word/document.xml';
            }

            return $hasDocument && $zip->numFiles <= 1000;
        } finally {
            $zip->close();
        }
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
