<?php

namespace Tests\Unit;

use App\Services\Site\{ChatMenu, ChatMenuPrices};
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ChatMenuPricesTest extends TestCase
{
    private function text(array $menus): string
    {
        config(['cache.default' => 'array', 'chat_menu.message_prices.branches' => array_keys($menus)]);
        Cache::flush();
        $menu = $this->createMock(ChatMenu::class);
        $menu->method('menu')->willReturnCallback(function (int $id) use ($menus) {
            if ($menus[$id] === null) throw new \RuntimeException('closed');
            $products = [];
            foreach ($menus[$id] as $name => $price) $products[] = ['name' => $name, 'price' => $price];
            return ['products' => $products];
        });
        return (new ChatMenuPrices($menu))->text();
    }

    public function test_the_message_carries_the_price_the_branches_share(): void
    {
        $text = $this->text([1 => ['فسيخ دسوق 3 قطعه' => 400, 'سردين' => 200], 2 => ['فسيخ دسوق 3 سمكات ' => '400.00', 'سردين' => 200]]);
        $this->assertStringContainsString('• كيلو فسيخ دسوق (3 سمكات): *400 ج*', $text);
        $this->assertStringContainsString('• كيلو سردين: *200 ج*', $text);
        $this->assertStringContainsString('لباقي الأسعار والفروع', $text);
    }

    public function test_a_price_that_differs_between_branches_is_never_written(): void
    {
        $text = $this->text([1 => ['سردين' => 200, 'رنجه هيرنج' => 200], 2 => ['سردين' => 220, 'رنجه هيرنج' => 200]]);
        $this->assertStringNotContainsString('سردين', $text);
        $this->assertStringContainsString('• كيلو رنجة: *200 ج*', $text);
    }

    public function test_no_sure_price_or_an_error_leaves_the_message_without_prices(): void
    {
        $this->assertSame('', $this->text([1 => ['مشروب كولا' => 17]]));
        $this->assertSame('', $this->text([1 => ['سردين' => 200], 2 => null]));
        config(['chat_menu.message_prices.enabled' => false]);
        $this->assertSame('', $this->text([1 => ['سردين' => 200]]));
    }

    public function test_the_whole_message_fits_messenger(): void
    {
        $menu = [];
        foreach (config('chat_menu.message_prices.lines') as $names) $menu[$names[0]] = 1000.5;
        // 220: the title, order and hours lines around the prices; Messenger gets the text without the bold stars.
        $this->assertLessThanOrEqual(640 - 220, mb_strlen(str_replace('*', '', $this->text([1 => $menu])), 'UTF-8'));
    }
}
