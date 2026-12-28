<?php

declare(strict_types=1);

namespace App\Support;

final class GpsCoordinates
{
    /**
     * Billing stores coordinates as free text: swapped, quoted, with stray commas, as one pair or in
     * degrees-minutes-seconds. Returns usable values, or null when the text gives no certain position.
     *
     * @return array{latitude: string, longitude: string}|null
     */
    public static function normalize(mixed $latitude, mixed $longitude): ?array
    {
        $lat = trim((string) $latitude, " \t\n\r\0\x0B,\"'");
        $lng = trim((string) $longitude, " \t\n\r\0\x0B,\"'");

        if (!is_numeric($lng) && preg_match('/^(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)$/', $lat, $pair)) {
            [, $lat, $lng] = $pair;
        }

        if (!is_numeric($lat) || !is_numeric($lng)) {
            [$lat, $lng] = self::fromDegrees((string) $latitude, (string) $longitude) ?? [null, null];
        }

        if ((float) $lat == 0 || (float) $lng == 0) {
            return null;
        }

        if (abs((float) $lat) > 90) {
            [$lat, $lng] = [$lng, $lat];
        }

        return abs((float) $lat) <= 90 && abs((float) $lng) <= 180
            ? ['latitude' => $lat, 'longitude' => $lng]
            : null;
    }

    /** @return array{string, string}|null */
    private static function fromDegrees(string $first, string $second): ?array
    {
        $values = [];
        foreach ([$first, $second] as $text) {
            if (!preg_match('/(\d{1,3})[^\d.]+(\d{1,2})\s*[\'′]\s*(\d{1,2}(?:\.\d+)?)/u', mb_scrub($text), $m) || $m[2] >= 60 || $m[3] >= 60) {
                return null;
            }
            $values[] = $m[1] + $m[2] / 60 + $m[3] / 3600;
        }

        // Billing often splits the letters into the wrong field, so N/S is read from both. East is certain in Indonesia.
        $south = preg_match('/S/i', $first . $second) === 1;
        $north = preg_match('/N/i', $first . $second) === 1;
        sort($values);
        if ($south === $north || $values[0] > 90 || $values[1] <= 90) {
            return null;
        }

        return [number_format($south ? -$values[0] : $values[0], 7, '.', ''), number_format($values[1], 7, '.', '')];
    }
}
