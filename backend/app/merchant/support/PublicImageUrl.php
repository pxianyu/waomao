<?php

declare(strict_types=1);

namespace app\merchant\support;

final class PublicImageUrl
{
    public static function normalize(string $value): string
    {
        $path = trim($value);
        if ($path === '' || $path === '/') {
            return '';
        }
        if (preg_match('#^https?://wmerp\.dayou9\.com/?$#i', $path) === 1) {
            return '';
        }
        if (
            str_starts_with($path, 'data:')
            || str_starts_with($path, 'http://')
            || str_starts_with($path, 'https://')
        ) {
            return $path;
        }

        $path = ltrim($path, '/');
        if (preg_match('#^\d{8}/#', $path) === 1) {
            $path = 'data/imgs/' . $path;
        }

        return '/' . $path;
    }
}
