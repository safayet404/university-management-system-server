<?php

namespace App\Support;

/** Bangladeshi mobile numbers, written the same way everywhere: 01XXXXXXXXX */
class Phone
{
    /** 01712-345678, +8801712345678 and 8801712345678 all become 01712345678; null if not a mobile number */
    public static function normalize(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if (str_starts_with($digits, '880')) {
            $digits = '0' . substr($digits, 3);
        } elseif (strlen($digits) === 10 && $digits[0] === '1') {
            $digits = '0' . $digits;
        }

        return preg_match('/^01[3-9]\d{8}$/', $digits) ? $digits : null;
    }
}
