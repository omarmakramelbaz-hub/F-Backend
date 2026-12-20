<?php

namespace Tests\Feature;

use App\Support\SoldPortion;
use Tests\TestCase;

class SoldPortionReceiptTest extends TestCase
{
    private function quantities(array $items): array
    {
        app()->setLocale('ar');
        $html = view('admin.printing.receipt_items', ['receipt'=>['items'=>$items], 'kitchenCopy'=>true, 'showUnitPrices'=>false, 'compactMoney'=>fn($v)=>$v])->render();
        preg_match_all('~<td class="ft-qty">(.*?)</td>~s', $html, $cells);
        return array_map(fn($cell)=>trim(preg_replace('/\s+/u', ' ', strip_tags($cell))), $cells[1]);
    }

    public function test_a_half_kilo_choice_is_never_printed_as_a_kilo(): void
    {
        $line = fn($quantity, $option = '', $mode = 'weight')=>['name'=>'فسيخ نبروه', 'option_label'=>$option, 'quantity_mode'=>$mode, 'quantity'=>$quantity];
        $this->assertSame(['نصف كيلو', '2 × نصف كيلو', 'ربع كيلو', '1 كجم', '1.25 كجم', 'نصف كيلو', 'ربع كيلو', '2 قطعة'], $this->quantities([
            $line('1.000', 'نصف / مخلي'), $line('2.000', 'نصف'), $line('1.000', 'ربع'), $line('1.000', 'مخلي'),
            $line('1.250'), $line('0.500'), $line('0.250'), $line('2.000', '', 'piece'),
        ]));
    }

    public function test_app_orders_already_in_kilograms_are_not_halved_again(): void
    {
        $this->assertSame(['نصف كيلو', '1 كجم'], $this->quantities([
            ['name'=>'فسيخ', 'option_label'=>'نصف', 'quantity'=>1, 'display_quantity'=>'0.500', 'quantity_unit'=>'كجم'],
            ['name'=>'فسيخ', 'option_label'=>'نصف', 'quantity'=>2, 'display_quantity'=>'1.000', 'quantity_unit'=>'كجم'],
        ]));
    }

    public function test_only_a_leading_half_or_quarter_choice_is_a_portion(): void
    {
        foreach (['نصف'=>'half', 'نصف / تنظيف'=>'half', 'half'=>'half', 'ربع'=>'quarter', 'مخلي'=>'', 'كامل'=>'', 'نصفين'=>'', ''=>''] as $label=>$portion) {
            $this->assertSame($portion, SoldPortion::of($label), $label);
        }
    }
}
