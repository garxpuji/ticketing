<?php

declare(strict_types=1);

namespace App\Support;

final class PhoneNumber
{
    /** The number as wa.me expects it (62812...), or null when the text holds no usable number. */
    public static function whatsapp(?string $phone): ?string
    {
        // Billing sometimes stores two numbers in one field; the first one counts.
        if (!preg_match('/\+?\d[\d\s().-]*/', (string) $phone, $match)) {
            return null;
        }

        $digits = (string) preg_replace(['/\D/', '/^00/'], '', $match[0]);

        if (str_starts_with($digits, '0') || (str_starts_with($digits, '8') && $match[0][0] !== '+')) {
            $digits = '62' . ltrim($digits, '0');
        } elseif (str_starts_with($digits, '620')) {
            $digits = '62' . ltrim(substr($digits, 2), '0');
        }

        return strlen($digits) >= 9 && strlen($digits) <= 15 ? $digits : null;
    }
}
