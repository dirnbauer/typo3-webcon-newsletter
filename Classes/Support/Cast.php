<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Support;

/**
 * Narrow loosely typed values (database rows, JSON bodies, TCA) to what the code expects.
 */
final class Cast
{
    public static function int(mixed $value, int $default = 0): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }
        if (is_float($value)) {
            return (int)$value;
        }
        if (is_string($value) && is_numeric(trim($value))) {
            return (int)trim($value);
        }

        return $default;
    }

    public static function string(mixed $value, string $default = ''): string
    {
        if (is_string($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (string)$value;
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return $default;
    }

    public static function bool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_string($value)) {
            return !in_array(strtolower(trim($value)), ['', '0', 'false', 'off', 'no'], true);
        }

        return (bool)$value;
    }

    public static function float(mixed $value, float $default = 0.0): float
    {
        if (is_float($value) || is_int($value)) {
            return (float)$value;
        }
        if (is_string($value)) {
            $normalised = str_replace(',', '.', trim($value));
            if (is_numeric($normalised)) {
                return (float)$normalised;
            }
        }

        return $default;
    }

    /**
     * @return array<string, mixed>
     */
    public static function map(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $map = [];
        foreach ($value as $key => $item) {
            $map[(string)$key] = $item;
        }

        return $map;
    }

    /**
     * @return list<mixed>
     */
    public static function list(mixed $value): array
    {
        return is_array($value) ? array_values($value) : [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function listOfMaps(mixed $value): array
    {
        return array_values(array_map(self::map(...), array_filter(self::list($value), is_array(...))));
    }

    /**
     * Positive, unique integers from an array or a comma-separated string, in their order.
     *
     * @return list<int>
     */
    public static function uids(mixed $value): array
    {
        $values = is_array($value) ? $value : explode(',', self::string($value));
        $uids = array_filter(array_map(self::int(...), array_values($values)), static fn(int $uid): bool => $uid > 0);

        return array_values(array_unique($uids));
    }

    /**
     * Trimmed, non-empty strings from an array or a comma-separated string.
     *
     * @return list<string>
     */
    public static function strings(mixed $value): array
    {
        $values = is_array($value) ? $value : explode(',', self::string($value));

        return array_values(array_filter(array_map(static fn(mixed $item): string => trim(self::string($item)), $values), static fn(string $item): bool => $item !== ''));
    }

    /** A Unix timestamp column in the server's time zone. 0 means "not set". */
    public static function time(mixed $value): ?\DateTimeImmutable
    {
        $timestamp = self::int($value);

        return $timestamp === 0 ? null : (new \DateTimeImmutable('@' . $timestamp))->setTimezone(new \DateTimeZone(date_default_timezone_get()));
    }

    /** A JSON column: decoded, whether the driver returned text or the value itself. */
    public static function json(mixed $value): mixed
    {
        return is_string($value) ? json_decode($value, true) : $value;
    }
}
