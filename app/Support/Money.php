<?php

namespace App\Support;

/** Indian rupee formatting: ₹1,25,40,000 (full) and ₹1.25 Cr / ₹48.5 L (short). */
class Money
{
    public static function full(?int $amount): string
    {
        if ($amount === null) {
            return '—';
        }

        return '₹'.self::group($amount);
    }

    public static function short(?int $amount): string
    {
        if ($amount === null) {
            return '—';
        }
        if ($amount >= 1_00_00_000) {
            return '₹'.self::trim($amount / 1_00_00_000).' Cr';
        }
        if ($amount >= 1_00_000) {
            return '₹'.self::trim($amount / 1_00_000).' L';
        }

        return self::full($amount);
    }

    public static function group(int $n): string
    {
        $neg = $n < 0;
        $s = (string) abs($n);
        if (strlen($s) > 3) {
            $last3 = substr($s, -3);
            $rest = substr($s, 0, -3);
            $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
            $s = $rest.','.$last3;
        }

        return ($neg ? '-' : '').$s;
    }

    private static function trim(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }
}
