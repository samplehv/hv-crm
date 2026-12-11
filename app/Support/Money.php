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

    /** "Rupees Twelve Lakh Thirty Four Thousand Only", Indian numbering, for quotes. */
    public static function words(int $n): string
    {
        if ($n === 0) {
            return 'Rupees Zero Only';
        }
        $parts = [];
        foreach ([[1_00_00_000, 'Crore'], [1_00_000, 'Lakh'], [1000, 'Thousand'], [100, 'Hundred']] as [$div, $name]) {
            if ($n >= $div) {
                $parts[] = self::below1000(intdiv($n, $div)).' '.$name;
                $n %= $div;
            }
        }
        if ($n > 0) {
            $parts[] = self::below1000($n);
        }

        return 'Rupees '.implode(' ', $parts).' Only';
    }

    private static function below1000(int $n): string
    {
        static $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        static $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
        if ($n >= 1000) {
            return substr(self::words($n), 7, -5); // over 999 crore: spell the crore count in full
        }
        $out = [];
        if ($n >= 100) {
            $out[] = $ones[intdiv($n, 100)].' Hundred';
            $n %= 100;
        }
        if ($n >= 20) {
            $out[] = trim($tens[intdiv($n, 10)].' '.$ones[$n % 10]);
        } elseif ($n > 0) {
            $out[] = $ones[$n];
        }

        return implode(' ', $out);
    }

    private static function trim(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }
}
