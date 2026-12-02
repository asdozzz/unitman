<?php

declare(strict_types=1);

namespace App\Unitman\Business\Utils;

final class PravilaImeniVetki
{
    private const MAX_DLINA = 255;

    /**
     * Правила соответствуют ограничениям git на имена ref.
     */
    public static function isValid(string $name): bool
    {
        if ($name === '' || strlen($name) > self::MAX_DLINA) {
            return false;
        }

        if (preg_match('/\s/u', $name) === 1) {
            return false;
        }

        if (preg_match('/[\x00-\x1F\x7F]/', $name) === 1) {
            return false;
        }

        if (str_contains($name, '..') || str_contains($name, '//') || str_contains($name, '@{')) {
            return false;
        }

        if (strpbrk($name, '~^:?*[\\') !== false) {
            return false;
        }

        if (str_starts_with($name, '/') || str_ends_with($name, '/')) {
            return false;
        }

        if (str_starts_with($name, '.') || str_ends_with($name, '.')) {
            return false;
        }

        if (str_ends_with($name, '.lock')) {
            return false;
        }

        foreach (explode('/', $name) as $segment) {
            if ($segment === '' || $segment === '@' || str_starts_with($segment, '.') || str_ends_with($segment, '.lock')) {
                return false;
            }
        }

        return true;
    }
}
