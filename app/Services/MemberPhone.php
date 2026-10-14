<?php

namespace App\Services;

use InvalidArgumentException;

class MemberPhone
{
    public static function normalize(string $value): string
    {
        $value = trim($value);
        if ($value === '' || preg_match('/[^0-9+().\s-]/', $value) || str_contains(substr($value, 1), '+')) {
            throw new InvalidArgumentException('Format nomor HP tidak valid.');
        }

        $digits = preg_replace('/\D+/', '', $value);
        if (str_starts_with($digits, '08')) {
            $digits = '62' . substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62' . $digits;
        }

        if (!preg_match('/^628[1-9][0-9]{7,11}$/', $digits)) {
            throw new InvalidArgumentException('Gunakan nomor HP Indonesia yang valid, misalnya 081234567890.');
        }

        return $digits;
    }
}
