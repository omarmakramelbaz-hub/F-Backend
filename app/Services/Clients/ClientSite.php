<?php

namespace App\Services\Clients;

use App\Models\Resturant;
use App\Models\User;
use App\Services\Site\ChatMenu;
use App\Support\Client;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The customer website and chat menu of another restaurant: its owner writes the headline, picks the colour, says where
 * each branch delivers and for how much, and opens the site when it is ready. Fasakhansta's own site never reads it.
 */
class ClientSite
{
    use KeepsPrivateFiles;

    private const START = ['open' => false, 'headline' => '', 'color' => '#c2410c', 'automatic_menu' => false];

    /** The ordering steps are written for Fasakhansta's branches and partner stores; a restaurant has branches only. */
    private const WORDS = [
        'حسب نطاقات التوصيل المسجلة في التطبيق' => 'حسب نطاق توصيل كل فرع', 'متجر وفرع' => 'فرع',
        'المتاجر' => 'الفروع', 'متاجر' => 'فروع', 'المتجر' => 'الفرع', 'للمتجر' => 'للفرع', 'متجر' => 'فرع',
        'اللمة تبدأ من عنوانك' => 'مكان التوصيل', 'كل مزاج وليه اختياره' => 'الأصناف والأسعار', 'المنيو اللي يجمعنا.' => 'المنيو',
        'اللمة بتبدأ من هنا' => 'راجع أصنافك', 'فاضل خطوة على الأكلة الحلوة' => 'آخر خطوة', 'اتضاف لسلتك. جهّز اللمة!' => 'اتضاف لسلتك.',
        'سلتك مستنية اللمة' => 'السلة فاضية', 'اللمة في الطريق.' => 'طلبك اتسجل.',
    ];

    public static function words(string $text): string
    {
        return strtr($text, self::WORDS);
    }

    public function settings(): array
    {
        if (Client::isHome() || !is_file($this->file('site'))) return self::START;
        $saved = json_decode((string) file_get_contents($this->file('site')), true);
        return is_array($saved) ? array_intersect_key($saved, self::START) + self::START : self::START;
    }

    /** Whether customers can open the website. The menu link of a chat opens either way. */
    public function open(): bool
    {
        return $this->settings()['open'] === true;
    }

    /** The menu goes out by itself to a customer who has just written. */
    public function automaticMenu(): bool
    {
        return $this->settings()['automatic_menu'] === true;
    }

    public function save(array $values): void
    {
        abort_if(Client::isHome() || config('desktop_dashboard.local'), 404);
        abort_if($values['open'] && !array_filter($this->branches(), fn ($branch) => $branch->ready), 409,
            'حدد مكان فرع واحد على الأقل ونطاق توصيله قبل ما تفتح الموقع.');
        $this->write('site', json_encode(array_intersect_key($values, self::START) + self::START, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /** Each branch with its place, its delivery price for a kilometre and how far it delivers. */
    public function branches(): array
    {
        $areas = DB::table('resturant_areas')->whereNotNull('lat')->whereNotNull('lng')->orderBy('id')->get()->groupBy('resturant_id');
        return DB::table('resturants')->orderBy('id')->get(['id', 'name', 'address', 'status', 'resturant_phone', 'lat', 'lng', 'km_price', 'min_order_price', 'default_0_1', 'default_1_2', 'default_2_3'])
            ->each(function ($branch) use ($areas) {
                $area = optional($areas->get($branch->id))->first();
                $branch->radius = $area !== null && is_numeric($area->expected_delivery) ? (float) $area->expected_delivery : null;
                $branch->pinned = is_numeric($branch->lat) && is_numeric($branch->lng) && ((float) $branch->lat !== 0.0 || (float) $branch->lng !== 0.0);
                // The first three kilometres have their own prices (BranchDeliveryTariff); without them no delivery is priced.
                $branch->ready = $branch->pinned && $branch->radius > 0 && !in_array(null, [$branch->km_price, $branch->default_0_1, $branch->default_1_2, $branch->default_2_3], true);
                $branch->min_delivery = $branch->ready && (float) $branch->default_0_1 > (float) $branch->km_price ? (float) $branch->default_0_1 : null;
            })->all();
    }

    public function saveBranch(int $id, array $values, User $owner): void
    {
        abort_if(Client::isHome() || config('desktop_dashboard.local'), 404);
        DB::transaction(function () use ($id, $values, $owner) {
            $branch = Resturant::withoutGlobalScopes()->whereKey($id)->lockForUpdate()->firstOrFail();
            $near = fn (int $km) => (int) round(max($km * (float) $values['km_price'], (float) ($values['min_delivery'] ?? 0)));
            $branch->forceFill(['lat' => $values['lat'], 'lng' => $values['lng'], 'km_price' => $values['km_price'],
                'default_0_1' => $near(1), 'default_1_2' => $near(2), 'default_2_3' => $near(3), 'min_order_price' => $values['min_order_price'] ?? 0])->save();
            // One circle around the branch. A second one that someone added by hand stays as it is.
            $circle = ['lat' => $values['lat'], 'lng' => $values['lng'], 'expected_delivery' => $values['radius'], 'type' => 'kilo', 'updated_at' => now()];
            $area = DB::table('resturant_areas')->where('resturant_id', $id)->orderBy('id')->value('id');
            if ($area) DB::table('resturant_areas')->where('id', $area)->update($circle);
            else DB::table('resturant_areas')->insert($circle + ['resturant_id' => $id, 'added_by' => $owner->id, 'created_at' => now()]);
        });
        Cache::forget('client-site.showcase');
    }

    /** Dishes with their own photo, for the top of the website. Prices differ between branches, so none is shown. */
    public function showcase(): array
    {
        $site = rtrim((string) config('app.url'), '/');
        $kept = Cache::remember('client-site.showcase', 600, function () use ($site) {
            $dishes = [];
            foreach ($this->branches() as $branch) {
                try { $menu = app(ChatMenu::class)->menu((int) $branch->id); }
                catch (\Throwable $error) { continue; }
                foreach ($menu['products'] as $product)
                    if (!empty($product['image_url'])) $dishes[$product['name']] ??= ['name' => $product['name'], 'image' => $product['image_url']];
                if (count($dishes) >= 6) break;
            }
            return ['site' => $site, 'dishes' => array_slice(array_values($dishes), 0, 6)];
        });
        // Kept from a visit to the other address: each address shows its own links.
        return array_map(fn ($dish) => ['image' => str_starts_with($dish['image'], $kept['site'].'/') ? $site.substr($dish['image'], strlen($kept['site'])) : $dish['image']] + $dish, $kept['dishes']);
    }
}
