<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How a sold weight is written on invoices and kitchen slips. An item sold by its half or quarter choice is priced per
 * half or quarter kilo, so its quantity counts those portions: one is "half a kilo", never "1 kg".
 */
class SoldPortion
{
    private const KILOS = ['half'=>0.5, 'quarter'=>0.25];
    // Sold by the pack: half of a meal, an offer or a tin is a size of its own, not a weight.
    private const PACKED = '/(?:عرض|باقة|وجبة|وجبات|علبة|عبوة|ساندوتش|سندوتش|ميكس|\b(?:meal|pack|package|box|sandwich)\b)/iu';

    /** Kilograms in a catalog choice («نصف» 0.5, «ربع» 0.25) of a product sold by weight; null for any other choice. */
    public static function kilos(array $product, array $option): ?float
    {
        if ((int) ($option['feature_id'] ?? 0) < 1 || ($product['quantity_mode'] ?? '') === 'piece'
            || preg_match(self::PACKED, (string) ($product['name'] ?? ''))) return null;
        return self::KILOS[self::of($option['label'] ?? '')] ?? null;
    }

    /** Chat orders take half and quarter kilos as weights (0.5, 0.25), never as a choice with a weight of its own. */
    public static function withoutChoices(array $products): array
    {
        return array_map(function ($product) {
            if (is_array($product) && is_array($product['options'] ?? null)) {
                $product['options'] = array_values(array_filter($product['options'],
                    fn($option) => !is_array($option) || self::kilos($product, $option) === null));
            }
            return $product;
        }, $products);
    }

    /**
     * One ordered half becomes 0.5 kilo of the same product with the same preparation: the same price, stock and weight.
     */
    public static function asWeight(array $item): array
    {
        $option = (string) ($item['option_id'] ?? ''); $feature = (int) ($item['feature_id'] ?? 0); $clean = (string) ($item['product_clean'] ?? '');
        if (preg_match('/\Af:([0-9]{1,18}):([a-z_]+)\z/', $option, $match)) {
            $feature = $feature ?: (int) $match[1];
            if ($clean === '' && $match[2] !== 'base') $clean = $match[2];
        }
        if ($feature < 1 || preg_match(self::PACKED, (string) ($item['name'] ?? self::productName((int) ($item['product_id'] ?? 0))))) return $item;
        $kilos = self::KILOS[(string) DB::table('product_features')->where('id', $feature)->value('name')] ?? null;
        if ($kilos === null) return $item;
        $item['quantity'] = rtrim(rtrim(number_format((float) $item['quantity'] * $kilos, 3, '.', ''), '0'), '.');
        $item['quantity_mode'] = 'weight';
        $item['option_id'] = $clean === '' ? '' : 'f:0:'.$clean;
        if (array_key_exists('feature_id', $item)) $item['feature_id'] = 0;
        if (isset($item['option_hint'])) $item['option_hint'] = self::preparation($item['option_hint']);
        return $item;
    }

    private static function productName(int $id): string
    {
        if ($id < 1 || !Schema::hasTable('resturant_products')) return '';
        $column = Schema::hasColumn('resturant_products', 'product_name') ? 'product_name' : 'name_ar';
        return (string) DB::table('resturant_products')->where('id', $id)->value($column);
    }

    /** «نصف / مخلي» → «مخلي»; «نصف» → null. */
    public static function preparation(string $label): ?string
    {
        $rest = self::of($label) === '' ? $label : trim(preg_replace('/\A\s*\S+\s*\/?\s*/u', '', $label));
        return $rest === '' ? null : $rest;
    }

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
