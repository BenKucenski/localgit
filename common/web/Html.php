<?php
declare(strict_types=1);

namespace common\web;

use DateTimeImmutable;

/** Small helpers for views */
final class Html
{
    /** Escape text for HTML. Bytes that aren't UTF-8 show as replacement characters. */
    public static function E(?string $text): string
    {
        return htmlspecialchars((string)$text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** in the time zone the commit was made in */
    public static function Date(DateTimeImmutable|string $date): string
    {
        return (is_string($date) ? new DateTimeImmutable($date) : $date)->format('M j, Y H:i');
    }

    public static function Size(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        return $bytes < 1024 * 1024
            ? number_format($bytes / 1024, 1) . ' KB'
            : number_format($bytes / 1024 / 1024, 1) . ' MB';
    }
}
