<?php

declare(strict_types=1);

namespace App\Support;

final class PingResult
{
    /** @return array{status: string, packet_loss: float, min: ?float, avg: ?float, max: ?float} */
    public static function parse(string $output, ?int $exitCode, bool $isWindows): array
    {
        // Linux reports decimals: "33.3333% packet loss".
        $loss = preg_match('/(\d+(?:\.\d+)?)%\s*(?:packet\s*)?loss/i', $output, $m)
            ? round((float) $m[1], 1)
            : ($exitCode === 0 ? 0.0 : 100.0);

        // Windows counts "Destination host unreachable" and "TTL expired" as received; only replies with a time are real.
        if ($isWindows && preg_match('/=\s*(\d+)\s*,[^=]*=\s*\d+\s*,[^=]*=\s*\d+\s*\(/', $output, $m) && (int) $m[1] > 0) {
            $replies = min((int) $m[1], preg_match_all('/[=<]\d+\s?ms/i', $output));
            $loss = round((1 - $replies / (int) $m[1]) * 100, 1);
        }

        $min = $avg = $max = null;
        if (preg_match('/Minimum\s*=\s*([\d.]+)\s*ms,\s*Maximum\s*=\s*([\d.]+)\s*ms,\s*Average\s*=\s*([\d.]+)/i', $output, $m)) {
            [, $min, $max, $avg] = $m;
        } elseif (preg_match('/min\/avg\/max(?:\/mdev)?\s*=\s*([\d.]+)\/([\d.]+)\/([\d.]+)/i', $output, $m)) {
            [, $min, $avg, $max] = $m;
        } elseif (preg_match_all('/time[=<]([\d.]+)\s*ms/i', $output, $m)) {
            [$min, $avg, $max] = [min($m[1]), array_sum($m[1]) / count($m[1]), max($m[1])];
        }

        $round = fn ($value) => $value === null ? null : round((float) $value, 1);

        return [
            'status'      => $loss <= 0 ? 'online' : ($loss < 100 ? 'unstable' : 'offline'),
            'packet_loss' => $loss,
            'min'         => $round($min),
            'avg'         => $round($avg),
            'max'         => $round($max),
        ];
    }
}
