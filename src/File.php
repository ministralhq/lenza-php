<?php

declare(strict_types=1);

namespace Lenza;

/**
 * Files for envelopes->create(['file' => ...]). A \CURLFile or \CURLStringFile works too.
 */
final class File
{
    private const TYPES = [
        'pdf' => 'application/pdf',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'odt' => 'application/vnd.oasis.opendocument.text',
        'rtf' => 'application/rtf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
    ];

    /** A file on disk. */
    public static function fromPath(string $path, ?string $name = null, ?string $type = null): \CURLFile
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new \InvalidArgumentException("Arquivo não encontrado: {$path}");
        }
        $name ??= basename($path);

        return new \CURLFile($path, $type ?? self::typeOf($name), $name);
    }

    /** Contents already in memory (from storage, a download...). */
    public static function fromString(string $contents, string $name, ?string $type = null): \CURLStringFile
    {
        return new \CURLStringFile($contents, $name, $type ?? self::typeOf($name));
    }

    private static function typeOf(string $name): string
    {
        return self::TYPES[strtolower(pathinfo($name, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
    }
}
