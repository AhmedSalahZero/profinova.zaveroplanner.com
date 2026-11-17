<?php

namespace App\Support;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — month-by-month (or year-by-year) saved series
//  Location: app/Support/MonthlySeries.php
//
//  Rule: a rate stays until it changes. A month with nothing saved takes
//  the last saved month before it; the standard value is used only when
//  nothing was saved before it. The same rule as the pages
//  (resources/js/Utils/restoreSeries.js), so the page and the results agree.
// ══════════════════════════════════════════════════════════════════
final class MonthlySeries
{
    /** Value of month $index; nothing saved there → the last saved month before it → $default. */
    public static function valueAt(mixed $series, int $index, float $default): float
    {
        if (! is_array($series)) {
            return $default;
        }
        if (array_key_exists($index, $series) && is_numeric($series[$index])) {
            return (float) $series[$index];
        }
        for ($i = $index - 1; $i >= 0; $i--) {
            if (array_key_exists($i, $series) && is_numeric($series[$i])) {
                return (float) $series[$i];
            }
        }

        return $default;
    }

    /**
     * The series moved by $shift positions (old position i → i + $shift) and fitted to $length: positions that fall
     * before 0 or after the end are dropped, the first positions take the first known value and the last ones the
     * last known value. A series with no value is returned as it is.
     *
     * @return list<mixed>
     */
    public static function shiftAndFit(array $series, int $shift, int $length): array
    {
        $moved = [];
        foreach ($series as $key => $value) {
            if (is_int($key) || ctype_digit((string) $key)) {
                $to = (int) $key + $shift;
                if ($to >= 0 && $to < $length) {
                    $moved[$to] = $value;
                }
            }
        }
        if ($moved === []) {
            if ($series === []) {
                return [];
            }
            // every saved month fell outside the new window: the nearest one is the best guess
            $values = array_values($series);

            return array_fill(0, $length, $shift < 0 ? end($values) : $values[0]);
        }
        ksort($moved);
        $out = [];
        $current = $moved[array_key_first($moved)];
        for ($i = 0; $i < $length; $i++) {
            if (array_key_exists($i, $moved)) {
                $current = $moved[$i];
            }
            $out[] = $current;
        }

        return $out;
    }

    /**
     * The series in its own order, fitted to $length: extra values are dropped, new positions take the last value
     * (or $default when the series is empty).
     *
     * @return list<mixed>
     */
    public static function fit(array $series, int $length, mixed $default = 0): array
    {
        $values = array_values($series);
        $out = array_slice($values, 0, $length);
        $last = $values === [] ? $default : end($values);
        while (count($out) < $length) {
            $out[] = $last;
        }

        return $out;
    }
}
