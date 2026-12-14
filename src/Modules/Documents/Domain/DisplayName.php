<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Domain;

/**
 * The name a document is shown and downloaded under. It comes from the uploader's file name with paths, control
 * characters and the extension removed; the extension is always the one of the format the file really is.
 */
final class DisplayName
{
    public const MAX = 150;

    public static function clean(string $clientName): string
    {
        $name = str_replace('\\', '/', $clientName);
        $name = substr($name, (int) strrpos('/' . $name, '/'));
        $name = (string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $name);
        if (!mb_check_encoding($name, 'UTF-8')) {
            $name = '';
        }
        $dot = mb_strrpos($name, '.');
        if ($dot !== false && $dot > 0) {
            $name = mb_substr($name, 0, $dot);
        }
        $name = trim((string) preg_replace('/\s+/u', ' ', $name), " .\t");
        $name = (string) preg_replace('/[\/:*?"<>|]+/u', '_', $name);
        if ($name === '') {
            $name = 'document';
        }
        return mb_substr($name, 0, self::MAX);
    }

    public static function download(string $name, FileFormat $format): string
    {
        return $name . '.' . $format->extension();
    }
}
