<?php

namespace App\Support;

/**
 * How a sold weight is written on invoices and kitchen slips. An item sold by its half or quarter choice is priced per
 * half or quarter kilo, so its quantity counts those portions: one is "half a kilo", never "1 kg".
 */
class SoldPortion
{
    /** 'half', 'quarter' or '' from the choice saved with the line ("نصف / مخلي"). */
    public static function of(?string $optionLabel): string
    {
        if (!preg_match('/\A\s*(نصف|نص|half|ربع|quarter)(?![\p{L}\p{N}])/iu', (string) $optionLabel, $match)) return '';
        return in_array(mb_strtolower($match[1]), ['ربع', 'quarter'], true) ? 'quarter' : 'half';
    }

    /** [quantity, unit] of a weighed line as sold: ['', 'نصف كيلو'], ['2 ×', 'نصف كيلو'] or ['1.25', 'كجم']. */
    public static function weight($quantity, string $portion, string $kilogram): array
    {
        $number = (string) $quantity;
        if (strpos($number, '.') !== false) $number = rtrim(rtrim($number, '0'), '.');
        if ($portion !== '') return [$number === '1' ? '' : $number.' ×', __('takeaway.'.$portion.'_kilo')];
        if ($number === '0.5') return ['', __('takeaway.half_kilo')];
        if ($number === '0.25') return ['', __('takeaway.quarter_kilo')];
        return [$number, $kilogram];
    }
}
