<?php

namespace Tests\Unit;

use App\Services\Site\ChatMenu;
use PHPUnit\Framework\TestCase;

class ChatMenuMealContentsTest extends TestCase
{
    public function test_a_description_becomes_the_parts_of_the_meal(): void
    {
        $this->assertSame(['ربع كيلو فسيخ (قبل التنظيف)', '5 عيش بلدي', 'بطاطس', 'مشروب غازي'],
            ChatMenu::contents('ربع كيلو فسيخ (قبل التنظيف) - 5 عيش بلدي- بطاطس -مشروب غازي'));
        $this->assertSame(['نص كيلو رنجة', 'نص كيلو فسيخ', 'بصل'], ChatMenu::contents("نص كيلو رنجة + نص كيلو فسيخ+\n بصل -"));
    }

    public function test_an_empty_description_shows_nothing(): void
    {
        $this->assertSame([], ChatMenu::contents(null));
        $this->assertSame([], ChatMenu::contents(' - '));
    }
}
