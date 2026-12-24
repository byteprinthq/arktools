<?php

declare(strict_types=1);

namespace ToolsforARK;

/**
 * GameUserSettings.ini and Game.ini. One value is changed, every other byte stays: comments, order, unknown keys, line ends, and UTF-16 if the
 * file is written so.
 */
final class Ini
{
    /** The game writes its numbers its own way: 20 comes back as 20.000000. */
    public static function same(?string $a, ?string $b): bool
    {
        if ($a === null || $b === null) {
            return $a === $b;
        }

        return is_numeric($a) && is_numeric($b) ? abs((float) $a - (float) $b) < 0.00001 : strcasecmp($a, $b) === 0;
    }

    public static function get(string $file, string $section, string $key): ?string
    {
        $inside = false;
        $found = null;
        foreach (self::lines(self::utf8($file)) as $line) {
            $text = trim($line, " \t\r\n");
            if (str_starts_with($text, '[')) {
                $inside = strcasecmp($text, "[$section]") === 0;
            } elseif ($inside && ($at = strpos($text, '=')) !== false && strcasecmp(trim(substr($text, 0, $at)), $key) === 0) {
                $found = trim(substr($text, $at + 1));
            }
        }

        return $found;
    }

    /** @param string|null $value null takes the line away */
    public static function set(string $file, string $section, string $key, ?string $value): string
    {
        $wide = str_starts_with($file, "\xFF\xFE");
        $text = self::utf8($file);
        $mark = str_starts_with($text, "\xEF\xBB\xBF") ? "\xEF\xBB\xBF" : '';
        $lines = self::lines(substr($text, strlen($mark)));
        $end = str_contains($text, "\r\n") ? "\r\n" : "\n";
        $inside = false;
        $done = false;
        $last = null; // the last line with something in it, inside the section
        foreach ($lines as $place => $line) {
            $plain = trim($line, " \t\r\n");
            if (str_starts_with($plain, '[')) {
                $inside = strcasecmp($plain, "[$section]") === 0;
            } elseif ($inside && ($at = strpos($plain, '=')) !== false && strcasecmp(trim(substr($plain, 0, $at)), $key) === 0) {
                $tail = substr($line, strlen(rtrim($line, "\r\n")));
                if ($value === null) {
                    unset($lines[$place]);
                } else {
                    $lines[$place] = substr($line, 0, strpos($line, '=') + 1).$value.$tail;
                }
                $done = true;

                continue;
            }
            if ($inside && $plain !== '') {
                $last = $place;
            }
        }
        if (! $done && $value !== null) {
            if ($last === null) {
                $body = implode('', $lines);
                $body .= $body === '' || str_ends_with($body, "\n") ? '' : $end;
                $lines = [$body.($body === '' ? '' : $end)."[$section]$end$key=$value$end"];
            } else {
                $lines[$last] = rtrim($lines[$last], "\r\n").$end."$key=$value".(str_ends_with($lines[$last], "\n") ? $end : '');
            }
        }
        $out = $mark.implode('', $lines);

        return $wide ? "\xFF\xFE".mb_convert_encoding($out, 'UTF-16LE', 'UTF-8') : $out;
    }

    private static function utf8(string $file): string
    {
        return str_starts_with($file, "\xFF\xFE") ? (string) mb_convert_encoding(substr($file, 2), 'UTF-8', 'UTF-16LE') : $file;
    }

    /** @return array<int, string> with their line ends */
    private static function lines(string $text): array
    {
        return preg_split('/(?<=\n)/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }
}
