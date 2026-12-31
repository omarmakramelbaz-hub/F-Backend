<?php

namespace App\Services\Site;

use App\Support\Client;
use Illuminate\Support\Facades\Cache;

/**
 * The few prices written inside the automatic menu message. They are read from the branches' live menu, never typed
 * here. A product whose price is not the same in all the named branches is left out, and any trouble means a message
 * without prices: a customer never reads a price that a named branch does not sell at.
 */
class ChatMenuPrices
{
    private const KEY = 'chat-menu:message-prices:v2';

    private ChatMenu $menu;
    public function __construct(ChatMenu $menu) { $this->menu = $menu; }

    /** The prices block (*…* = bold in WhatsApp), or '' when there is nothing sure to say. */
    public function text(): string
    {
        if (!Client::isHome() || !config('chat_menu.message_prices.enabled')) return '';
        return (string) Cache::remember(self::KEY, now()->addMinutes(10), function () {
            try {
                return $this->build();
            } catch (\Throwable $error) {
                report($error); // Kept for the same ten minutes, so a broken menu is not read again for every chat.
                return '';
            }
        });
    }

    private function build(): string
    {
        $branches = [];
        foreach ((array) config('chat_menu.message_prices.branches') as $id) {
            $prices = [];
            foreach ($this->menu->menu((int) $id)['products'] as $product) $prices[$this->name($product['name'])] = (float) $product['price'];
            $branches[] = $prices;
        }
        if ($branches === []) return '';
        $lines = [];
        foreach ((array) config('chat_menu.message_prices.lines') as $label => $names) {
            $found = [];
            foreach ($branches as $prices) foreach ($names as $name) {
                $price = $prices[$this->name($name)] ?? null;
                if ($price > 0) $found[] = number_format($price, 2, '.', '');
            }
            // Out of the menu in one branch is fine; two different prices are not.
            if (count(array_unique($found)) === 1) $lines[] = '• '.$label.': *'.preg_replace('/\.00\z/', '', $found[0]).' ج*';
        }
        if ($lines === []) return '';
        return "💰 *".config('chat_menu.message_prices.title')."*\n".config('chat_menu.message_prices.places')."\n\n"
            .implode("\n", $lines)."\n\n".config('chat_menu.message_prices.note');
    }

    private function name($value): string { return trim(preg_replace('/\s+/u', ' ', (string) $value)); }
}
