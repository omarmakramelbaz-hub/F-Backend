<?php

namespace App\Services\Trader;

use Illuminate\Support\Carbon;

/** How the traders' pages write money, balances, quantities and times. */
class TraderText
{
    public const MONTHS = [1 => 'يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];

    public static function money(int $cents): string { return preg_replace('/\.00\z/', '', number_format(abs($cents) / 100, 2)); }

    /** HTML: minus is what he owes, plus is what is owed to him. */
    public static function signed(int $cents): string
    {
        $class = $cents < 0 ? 'neg' : ($cents > 0 ? 'pos' : '');
        return '<bdi dir="ltr" class="'.$class.'">'.($cents < 0 ? '−' : ($cents > 0 ? '+' : '')).self::money($cents).'</bdi>';
    }

    public static function side(int $cents): string { return $cents < 0 ? 'عليه' : ($cents > 0 ? 'ليه' : 'خالص'); }

    public static function quantity(int $millis): string
    {
        return ($millis < 0 ? '−' : '').preg_replace('/\.?0+\z/', '', number_format(abs($millis) / 1000, 3));
    }

    public static function when($time): string
    {
        $time = Carbon::parse($time);
        return $time->format('d/m/Y').' · '.$time->format('h:i').' '.($time->hour < 12 ? 'ص' : 'م');
    }

    public static function month(string $key): string { return self::MONTHS[(int) substr($key, 5, 2)].' '.substr($key, 0, 4); }

    public static function helpers(): array
    {
        return ['money' => fn ($value) => self::money((int) $value), 'signed' => fn ($value) => self::signed((int) $value), 'side' => fn ($value) => self::side((int) $value),
            'quantity' => fn ($value) => self::quantity((int) $value), 'when' => fn ($value) => self::when($value), 'monthName' => fn ($key) => self::month($key), 'months' => self::MONTHS];
    }
}
