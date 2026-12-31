<?php

namespace App\Services\Site;

use App\Support\Client;
use App\Models\User;
use App\Support\SoldPortion;
use App\Services\Dashboard\{BranchCustomers, MetaInboxAccess, MetaReplyService, PhoneDelivery, TakeawayCatalog, WhatsAppInboxAccess, WhatsAppReplyService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt, DB, Schema, Validator};
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * «إرسال المنيو»: the employee sends a personal link in the chat; the customer picks products (+/-) and fills the
 * delivery details; the order summary is then sent back into the same chat in the «ملخص الطلب النهائي» form the
 * order analysis already reads. After the customer's «موافق على الطلب», ChatMenuDispatch sends it to the branch by
 * itself; anything unsure stays for the employee to review and send, as before.
 */
class ChatMenu extends WebStorefront
{
    private const TTL_HOURS = 24;
    private const MAX_TEXT = 1000;

    public function ready(): bool { return Schema::hasTable('chat_menu_links'); }

    /** Dashboard: a new link for this conversation. */
    public function create($actor, string $channel, int $conversation): array
    {
        abort_unless($this->ready(), 503, 'CHAT_MENU_UNAVAILABLE');
        abort_unless(in_array($channel, ['whatsapp', 'meta'], true), 422);
        $actor = $channel === 'whatsapp' ? app(WhatsAppInboxAccess::class)->actor($actor) : app(MetaInboxAccess::class)->actor($actor);
        $state = $this->replies($channel)->state($actor, $conversation);
        abort_unless(($state['available'] ?? false) === true, 409, 'REPLIES_UNAVAILABLE');
        $token = Str::random(40);
        DB::table('chat_menu_links')->insert(['token_hash' => hash('sha256', $token), 'channel' => $channel,
            'conversation_id' => $conversation, 'actor_id' => (int) $actor->id,
            'expires_at' => now()->addHours(self::TTL_HOURS), 'created_at' => now(), 'updated_at' => now()]);
        $url = route('chat-menu.show', $token);
        // The customer sees a button, not a raw link; it opens the menu over the chat.
        $title = 'منيو فسخانستا 🐟'; $subtitle = 'اختار الأصناف والكميات وأكّد بياناتك، والأوردر هيوصلك خلال 60 : 90 دقيقة.';
        $prices = app(ChatMenuPrices::class)->text();
        // *…* is bold in WhatsApp; Messenger and Instagram would show the stars, so their text goes without them.
        $text = '*'.$title.'*'.($prices === '' ? '' : "\n\n".$prices)
            ."\n\n🛒 *طريقة الطلب*\nاختار الأصناف والكميات وأكّد بياناتك، والأوردر هيوصلك خلال 60 : 90 دقيقة"
            ."\n\n🕙 *المواعيد*\nالعمل: من 10 ص حتى 1 ليلًا\nالتوصيل: من 12 ظهرًا حتى 12:30 ليلًا";
        // Another restaurant promises no hours or delivery time that it did not set itself.
        if (!Client::isHome()) {
            $title = 'منيو '.Client::name('ar').' 🍽️'; $subtitle = 'اختار الأصناف والكميات وأكّد بياناتك.';
            $text = $title."\n\n🛒 اختار الأصناف والكميات وأكّد بياناتك، وإحنا نجهّز طلبك.";
        }
        $button = 'اطلب من المنيو';
        abort_unless(($state['can_reply'] ?? false) === true && $state['latest_inbound_id'], 409, 'مهلة الرد على العميل ده انتهت (٢٤ ساعة من آخر رسالة ليه).');
        if ($channel === 'whatsapp') {
            $sent = app(WhatsAppReplyService::class)->sendButton($actor, $conversation, ['client_request_id' => (string) Str::uuid(),
                'expected_inbound_id' => (int) $state['latest_inbound_id'], 'text' => $text], $button, $url);
            abort_unless(($sent['success'] ?? false) === true, 502, 'واتساب مقبلش رسالة المنيو، جرّب تاني.');
        } else {
            app(MetaReplyService::class)->sendMenuCard($actor, $conversation, ['title' => $title, 'subtitle' => $subtitle,
                'text' => Client::isHome() ? str_replace('*', '', $text) : $text,
                'button' => $button, 'url' => $url, 'image' => url('/'.Client::logo())]);
        }
        return ['success' => true, 'message' => 'اتبعت المنيو للعميل ✓'];
    }

    /** «جميع الإستفسارات»: a message with a button to the links page (payment, branch locations, website, app, social). */
    public function sendLinks($actor, string $channel, int $conversation): array
    {
        abort_unless(in_array($channel, ['whatsapp', 'meta'], true), 422);
        $actor = $channel === 'whatsapp' ? app(WhatsAppInboxAccess::class)->actor($actor) : app(MetaInboxAccess::class)->actor($actor);
        $state = $this->replies($channel)->state($actor, $conversation);
        abort_unless(($state['available'] ?? false) === true, 409, 'REPLIES_UNAVAILABLE');
        abort_unless(($state['can_reply'] ?? false) === true && $state['latest_inbound_id'], 409, 'مهلة الرد على العميل ده انتهت (٢٤ ساعة من آخر رسالة ليه).');
        $url = url('/links.html'); $title = 'أهلًا بحضرتك في فسخانستا 🐟'; $button = 'جميع المعلومات';
        $text = $title."\n\nكل المعلومات اللي محتاجها في مكان واحد:\n💳 الدفع بإنستا باي أو فودافون كاش\n📍 لوكيشن الفروع"
            ."\n🌐 الموقع وتطبيق فسخانستا\n📱 تابعنا على السوشيال ميديا";
        $subtitle = 'الدفع، لوكيشن الفروع، الموقع والتطبيق والسوشيال ميديا.';
        if (!Client::isHome()) {
            // The links page is Fasakhansta's own; another restaurant sends its website.
            abort_unless(app(\App\Services\Clients\ClientSite::class)->open(), 409, 'افتح موقع العملاء من «موقع العملاء» الأول، وبعدها ابعت الرابط.');
            $url = route('home'); $title = 'أهلًا بحضرتك في '.Client::name('ar').' 🍽️'; $button = 'افتح الموقع';
            $subtitle = 'المنيو، لوكيشن الفروع وأرقامها.';
            $text = $title."\n\nكل المعلومات اللي محتاجها على موقعنا:\n🛒 المنيو والطلب أونلاين\n📍 لوكيشن الفروع وأرقامها";
        }
        if ($channel === 'whatsapp') {
            $sent = app(WhatsAppReplyService::class)->sendButton($actor, $conversation, ['client_request_id' => (string) Str::uuid(),
                'expected_inbound_id' => (int) $state['latest_inbound_id'], 'text' => $text], $button, $url);
            abort_unless(($sent['success'] ?? false) === true, 502, 'واتساب مقبلش الرسالة، جرّب تاني.');
        } else {
            app(MetaReplyService::class)->sendMenuCard($actor, $conversation, ['title' => $title, 'text' => $text,
                'subtitle' => $subtitle, 'button' => $button, 'url' => $url,
                'image' => url('/'.Client::logo())]);
        }
        return ['success' => true, 'message' => 'اتبعت الروابط للعميل ✓'];
    }

    public function link(string $token): object
    {
        abort_unless($this->ready() && preg_match('/\A[A-Za-z0-9]{40}\z/', $token), 404);
        $link = DB::table('chat_menu_links')->where('token_hash', hash('sha256', $token))->first();
        abort_unless($link, 404);
        return $link;
    }

    public function expired(object $link): bool { return now()->greaterThan($link->expires_at); }

    /** Public branch list for the menu page; no customer or internal data. */
    public function branchList(): array
    {
        $result = [];
        foreach ($this->publicBranchesQuery()->orderBy('id')->get() as $branch) {
            $result[] = ['id' => (int) $branch->id, 'name' => (string) $branch->name, 'address' => (string) $branch->address,
                'open' => $branch->effective_status === 'opened'];
        }
        // The customer sees the branches first, then the stores («… ستور»).
        $store = fn($item) => preg_match('/ستور/u', $item['name']) ? 1 : 0;
        usort($result, fn($a, $b) => [$store($a), $a['id']] <=> [$store($b), $b['id']]);
        return $result;
    }

    public function menu(int $branchId): array
    {
        [$branch, $actor] = $this->branch($branchId);
        $products = [];
        $catalog = $this->catalogFor($branchId, $actor);
        $items = $this->sellable($catalog);
        $meals = $this->mealContents($items, $catalog['categories'] ?? []);
        foreach ($items as $item) {
            $product = array_intersect_key($item, array_flip(['id', 'name', 'price', 'image_url', 'category_id', 'options']));
            $product['mode'] = $this->mode($item);
            // «نصف» and «ربع» are whole portions on the page: their count, never a weight of a half.
            foreach ($product['options'] ?? [] as $index => $option) $product['options'][$index]['portion'] = SoldPortion::kilos($item, $option);
            if (isset($meals[$product['id']])) $product['contents'] = $meals[$product['id']];
            $products[] = $product;
        }
        return ['products' => $products, 'categories' => $catalog['categories'] ?? [], 'open' => $branch->effective_status === 'opened'];
    }

    /** What each meal («الوجبات») includes, from the product's own description («وصف الصنف»). */
    private function mealContents(array $items, $categories): array
    {
        $meal = [];
        foreach ($categories as $category) {
            $category = (array) $category;
            if (preg_match('/وجب/u', (string) ($category['name'] ?? ''))) $meal[(string) ($category['id'] ?? '')] = true;
        }
        $ids = [];
        foreach ($items as $item) if (isset($meal[(string) $item['category_id']]) || preg_match('/وجب[ةه]/u', (string) $item['name'])) $ids[] = (int) $item['id'];
        if ($ids === []) return [];
        return DB::table('resturant_products')->whereIn('id', $ids)->pluck('product_description', 'id')
            ->map(fn($text) => self::contents($text))->filter()->all();
    }

    /** «ربع كيلو فسيخ - 5 عيش بلدي - بطاطس» as a list of its parts. */
    public static function contents($description): array
    {
        $parts = preg_split('/[-–+،,\r\n]+/u', strip_tags((string) $description)) ?: [];
        $parts = array_map(fn($part) => mb_substr(trim((string) preg_replace('/\s+/u', ' ', $part)), 0, 60), $parts);
        return array_slice(array_values(array_filter($parts, fn($part) => $part !== '')), 0, 12);
    }

    /** Customer confirms: the summary goes into the chat as the employee who sent the link. */
    public function submit(object $link, Request $request): array
    {
        abort_if($this->expired($link), 410, 'انتهت صلاحية الرابط، اطلب رابط منيو جديد من الشات.');
        abort_if($link->submitted_at !== null, 409, 'الطلب ده اتبعت قبل كده. لو عايز تعدّل اكتبلنا في الشات.');
        $digits = fn($v) => strtr(trim((string) $v), ['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
        $request->merge(['customer_phone' => preg_replace('/[\s-]+/', '', $digits($request->input('customer_phone')))]);
        $v = Validator::make($request->all(), [
            'branch' => 'required|integer|min:1', 'customer_name' => 'required|string|min:2|max:80',
            'customer_phone' => ['required', 'string', 'regex:/^01[0125][0-9]{8}$/D'],
            'address' => 'required|string|min:8|max:250', 'area' => 'required|string|min:2|max:80', 'notes' => 'nullable|string|max:200',
            'latitude' => 'required|numeric|between:21.5,32', 'longitude' => 'required|numeric|between:24.5,37.5',
            'items' => 'required|array|min:1|max:20', 'items.*.product_id' => 'required|integer|min:1',
            'items.*.option_id' => 'nullable|string|max:80', 'items.*.quantity' => 'required|numeric|min:0.25|max:99',
        ], ['customer_phone.regex' => 'اكتب رقم موبايل مصري صحيح من ١١ رقم.',
            'latitude.required' => 'حدد موقعك على الخريطة الأول.', 'longitude.required' => 'حدد موقعك على الخريطة الأول.',
            'latitude.between' => 'الموقع ده برّه مصر، حدد موقعك تاني.', 'longitude.between' => 'الموقع ده برّه مصر، حدد موقعك تاني.'])->validate();
        [$branch, $actor] = $this->branch((int) $v['branch']);
        $products = [];
        foreach ($this->listing((int) $v['branch'], $actor) as $item) $products[(int) $item['id']] = $item;
        $lines = []; $total = 0; $seen = []; $ordered = []; $orderItems = [];
        foreach ($v['items'] as $line) {
            $product = $products[(int) $line['product_id']] ?? null;
            abort_unless($product, 409, 'أحد الأصناف مش متاح دلوقتي. حدّث المنيو.');
            $optionId = (string) ($line['option_id'] ?? ''); $price = $product['price']; $label = null;
            if ($optionId !== '') {
                $option = collect($product['options'] ?? [])->firstWhere('id', $optionId);
                abort_unless($option, 409, 'أحد الاختيارات مش متاح دلوقتي. حدّث المنيو.');
                $price = $option['price']; $label = $this->clean((string) $option['label']);
            }
            $key = $product['id'].'|'.$optionId;
            abort_if(isset($seen[$key]), 422); $seen[$key] = true;
            $mode = $this->mode($product); $quantity = round((float) $line['quantity'], 3);
            $portion = $optionId !== '' ? SoldPortion::kilos($product, $option) : null;
            $step = $mode === 'weight' && $portion === null ? 0.25 : 1.0;
            abort_unless(abs($quantity / $step - round($quantity / $step)) < 0.0001, 422,
                $portion === null ? 'كمية غير صحيحة.' : 'اختيار «'.$label.'» بيتحسب بالعدد. حدّث الصفحة واختار تاني.');
            if ($portion !== null) {
                // A half is ordered as 0.5 kilo with the same preparation, so nothing later can take half of it again.
                $quantity *= $portion; $label = SoldPortion::preparation($label); $clean = (string) ($option['product_clean'] ?? '');
                $optionId = $clean === '' ? '' : 'f:0:'.$clean;
                $whole = $clean === '' ? $product : collect($product['options'])->firstWhere('id', $optionId);
                abort_unless($whole, 409, 'أحد الاختيارات مش متاح دلوقتي. حدّث المنيو.');
                $price = $whole['price'];
            }
            $ordered[$product['id'].'|'.$optionId] = ['product'=>$product, 'option_id'=>$optionId, 'label'=>$label, 'price'=>$price, 'mode'=>$mode,
                'quantity'=>$quantity + ($ordered[$product['id'].'|'.$optionId]['quantity'] ?? 0)];
        }
        foreach ($ordered as ['product'=>$product, 'option_id'=>$optionId, 'label'=>$label, 'price'=>$price, 'mode'=>$mode, 'quantity'=>$quantity]) {
            $total += (int) round((float) $price * 100) * $quantity;
            $orderItems[] = ['product_id' => (int) $product['id'], 'option_id' => $optionId === '' ? null : $optionId,
                'quantity' => $this->number($quantity), 'quantity_mode' => $mode, 'name' => $this->clean((string) $product['name']),
                'option_hint' => $label === '' ? null : $label];
            $lines[] = '- '.$this->clean((string) $product['name']).' | الكمية: '.$this->number($quantity).' '
                .($mode === 'weight' ? 'كيلو' : 'قطعة').($label !== null && $label !== '' ? ' | الاختيار: '.$label : '');
        }
        $notes = $this->clean((string) ($v['notes'] ?? ''));
        $delivery = $this->delivery((int) $branch->id, $actor, (float) $v['latitude'], (float) $v['longitude']);
        abort_if($delivery !== null && $delivery['too_far'], 422, $this->tooFarMessage((string) $branch->name));
        $itemsTotal = round($total / 100, 2);
        $grandTotal = $delivery !== null ? round($itemsTotal + (float) $delivery['fee'], 2) : null;
        $totals = $delivery !== null
            ? ['إجمالي الأصناف: '.$this->number($itemsTotal).' جنيه', 'التوصيل: '.$this->number((float) $delivery['fee']).' جنيه',
                'الإجمالي مع التوصيل: '.$this->number($grandTotal).' جنيه']
            : ['الإجمالي التقريبي: '.$this->number($itemsTotal).' جنيه', 'التوصيل: يتحدد من الفرع'];
        $text = implode("\n", array_merge(['ملخص الطلب النهائي:',
            'الاسم: '.$this->clean($v['customer_name']), 'رقم الهاتف: '.$v['customer_phone'], 'نوع الطلب: دليفري',
            'الفرع: '.$this->clean((string) $branch->name), 'العنوان: '.$this->clean($v['address']), 'المنطقة: '.$this->clean($v['area']),
            'ملاحظات: '.($notes === '' ? 'لا يوجد' : $notes), 'الأصناف:'], $lines,
            $totals, ['للموافقة على هذه البيانات اكتب: موافق على الطلب']));
        abort_if(mb_strlen($text, 'UTF-8') > self::MAX_TEXT, 422, 'الطلب طويل جدًا، قلل عدد الأصناف أو كمّل الباقي في الشات.');

        // Claim once; a failed send releases the claim so the customer can retry.
        $claimed = DB::table('chat_menu_links')->where('id', $link->id)->whereNull('submitted_at')
            ->update(['submitted_at' => now(), 'updated_at' => now()]);
        abort_unless($claimed === 1, 409, 'الطلب ده اتبعت قبل كده.');
        try {
            $employee = User::withoutGlobalScopes()->find($link->actor_id);
            abort_unless($employee, 503);
            $service = $this->replies($link->channel);
            $state = $service->state($employee, (int) $link->conversation_id);
            if (($state['can_reply'] ?? false) !== true || !$state['latest_inbound_id']) {
                throw new HttpException(409, 'مهلة المحادثة انتهت. ابعتلنا أي رسالة في الشات وبعدها اضغط تأكيد تاني.');
            }
            $sent = $service->send($employee, (int) $link->conversation_id, ['client_request_id' => (string) Str::uuid(),
                'expected_inbound_id' => (int) $state['latest_inbound_id'], 'text' => $text]);
            if (($sent['success'] ?? false) !== true) throw new \RuntimeException('CHAT_MENU_SUMMARY_'.($sent['state'] ?? 'FAILED'));
        } catch (\Throwable $error) {
            DB::table('chat_menu_links')->where('id', $link->id)->update(['submitted_at' => null, 'updated_at' => now()]);
            if ($error instanceof HttpException && preg_match('/\p{Arabic}/u', $error->getMessage())) throw $error;
            report($error);
            throw new HttpException(503, 'معرفناش نبعت الطلب للشات دلوقتي. جرّب تاني بعد شوية أو اكتب طلبك في الشات.');
        }
        // The exact order is kept beside its text, so the employee's analysis fills the same products and branch.
        $order = ['branch_id' => (int) $branch->id, 'branch_name' => $this->clean((string) $branch->name),
            'customer' => ['name' => $this->clean($v['customer_name']), 'phone' => $v['customer_phone'], 'address' => $this->clean($v['address']),
                'area' => $this->clean($v['area']), 'notes' => $notes === '' ? null : $notes,
                'latitude' => isset($v['latitude']) ? round((float) $v['latitude'], 7) : null,
                'longitude' => isset($v['longitude']) ? round((float) $v['longitude'], 7) : null],
            'items' => $orderItems, 'total' => $this->number($itemsTotal),
            'delivery_fee' => $delivery !== null ? $this->number((float) $delivery['fee']) : null,
            'grand_total' => $grandTotal !== null ? $this->number($grandTotal) : null, 'version' => 2];
        $stored = ['summary' => Crypt::encryptString(json_encode(['text' => $text, 'order' => $order],
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)), 'updated_at' => now()];
        if (Schema::hasColumn('chat_menu_links', 'phone_key')) $stored['phone_key'] = BranchCustomers::phoneKey($v['customer_phone']);
        DB::table('chat_menu_links')->where('id', $link->id)->update($stored);
        return ['success' => true, 'total' => $this->number($grandTotal ?? $itemsTotal)];
    }

    /** Menu page: delivery fee for the chosen branch and the customer's map pin, before they confirm. */
    public function deliveryQuote(object $link, Request $request): array
    {
        abort_if($this->expired($link) || $link->submitted_at !== null, 410, 'انتهت صلاحية الرابط.');
        $v = Validator::make($request->all(), ['branch' => 'required|integer|min:1',
            'latitude' => 'required|numeric|between:21.5,32', 'longitude' => 'required|numeric|between:24.5,37.5'])->validate();
        [$branch, $actor] = $this->branch((int) $v['branch']);
        $delivery = $this->delivery((int) $branch->id, $actor, (float) $v['latitude'], (float) $v['longitude']);
        if ($delivery === null) return ['success' => true, 'known' => false];
        return ['success' => true, 'known' => true, 'fee' => (float) $delivery['fee'], 'too_far' => $delivery['too_far'],
            'message' => $delivery['too_far'] ? $this->tooFarMessage((string) $branch->name) : null];
    }

    /** The stored order of a submitted link, with its chat text (null for a broken or missing one). */
    public function storedOrder(object $link): ?array
    {
        if ($link->summary === null) return null;
        try { $json = json_decode(Crypt::decryptString($link->summary), true); } catch (\Throwable $error) { return null; }
        if (!is_array($json['order'] ?? null)) return null;
        $json['order']['items'] = $this->weighed($json['order']['items'] ?? []);
        return $json['order'] + ['text' => (string) ($json['text'] ?? '')];
    }

    /** Automatic sending: the branch must still be open and taking orders right now (409 otherwise). */
    public function openBranch(int $branchId): object
    {
        [$branch] = $this->branch($branchId, true);
        return $branch;
    }

    /** Same delivery rule as the dashboard phone order: the branch pin, the customer's pin and the branch km price. */
    private function delivery(int $branchId, $actor, float $latitude, float $longitude): ?array
    {
        try {
            $quote = app(PhoneDelivery::class)->quote(['branch' => 'f:'.$branchId, 'latitude' => $latitude, 'longitude' => $longitude,
                'location_confirmed' => true], $actor)['delivery'];
        } catch (\Throwable $error) {
            return null; // no branch pin or km price yet: the branch prices it and the order waits for the employee
        }
        $km = (float) ($quote['distance_km'] ?? 0);
        return ['fee' => (string) $quote['delivery_fee'], 'km' => $km, 'too_far' => $km > (float) config('chat_menu.max_distance_km', 40)];
    }

    private function tooFarMessage(string $branch): string
    {
        return 'موقعك بعيد عن '.$this->clean($branch).'. اختار فرع أقرب ليك، أو اكتبلنا في الشات.';
    }

    /**
     * Employee analysis: the latest menu order whose summary is in this chat, as a draft for review (never automatic).
     * $transcript rows are the analysis snapshot; the summary must be one of our own messages in it.
     */
    public function draftFor(string $channel, int $conversation, array $transcript): ?array
    {
        if (!$this->ready()) return null;
        $norm = fn($text) => trim(preg_replace('/[\p{Z}\t]+/u', ' ', str_replace("\r\n", "\n", (string) $text)));
        $sent = [];
        foreach ($transcript as $row) {
            if (($row['speaker'] ?? null) === 'business' && is_string($row['text'] ?? null)
                && str_starts_with(trim($row['text']), 'ملخص الطلب النهائي:')) $sent[$norm($row['text'])] = $row['id'];
        }
        if ($sent === []) return null;
        $links = DB::table('chat_menu_links')->where('channel', $channel)->where('conversation_id', $conversation)
            ->whereNotNull('submitted_at')->whereNotNull('summary')->orderByDesc('id')->limit(10)->get();
        foreach ($links as $link) {
            try { $stored = Crypt::decryptString($link->summary); } catch (\Throwable $error) { continue; }
            $json = json_decode($stored, true);
            $text = is_array($json) ? (string) ($json['text'] ?? '') : $stored;
            $id = $sent[$norm($text)] ?? null;
            if ($id === null) continue;
            $order = is_array($json['order'] ?? null) ? $json['order'] : $this->parseSummary($text);
            return $order ? $this->draftData($order, $id) : null;
        }
        return null;
    }

    /** Summaries sent before the order was stored beside them: read back from the text this page wrote. */
    private function parseSummary(string $text): ?array
    {
        $fields = []; $items = [];
        foreach (preg_split('/\R/u', $text) as $line) {
            $line = trim($line);
            if (preg_match('/\A- (.+?) \| الكمية: ([0-9.]+) (كيلو|قطعة)(?: \| الاختيار: (.+))?\z/u', $line, $m)) {
                $items[] = ['product_id' => null, 'option_id' => null, 'quantity' => $m[2], 'quantity_mode' => $m[3] === 'كيلو' ? 'weight' : 'piece',
                    'name' => $m[1], 'option_hint' => $m[4] ?? null];
            } elseif (preg_match('/\A(الاسم|رقم الهاتف|الفرع|العنوان|المنطقة|ملاحظات|الإجمالي التقريبي):\s*(.+)\z/u', $line, $m)) {
                $fields[$m[1]] = $m[2];
            }
        }
        if ($items === [] || !isset($fields['الفرع'])) return null;
        $notes = $fields['ملاحظات'] ?? null;
        return ['branch_id' => null, 'branch_name' => $fields['الفرع'],
            'customer' => ['name' => $fields['الاسم'] ?? null, 'phone' => $fields['رقم الهاتف'] ?? null, 'address' => $fields['العنوان'] ?? null,
                'area' => $fields['المنطقة'] ?? null, 'notes' => $notes === 'لا يوجد' ? null : $notes],
            'items' => $items, 'total' => isset($fields['الإجمالي التقريبي']) ? preg_replace('/\s*جنيه\z/u', '', $fields['الإجمالي التقريبي']) : null];
    }

    private function draftData(array $order, $summaryId): array
    {
        $branchId = (int) ($order['branch_id'] ?? 0);
        if ($branchId < 1) {
            foreach ($this->branchList() as $branch) {
                if ($this->clean($branch['name']) === $this->clean((string) $order['branch_name'])) { $branchId = $branch['id']; break; }
            }
        }
        $items = $order['items'];
        if ($branchId > 0 && collect($items)->contains(fn($item) => empty($item['product_id']))) {
            try {
                [, $actor] = $this->branch($branchId);
                $byName = collect($this->listing($branchId, $actor))->groupBy(fn($product) => $this->clean((string) $product['name']));
                foreach ($items as &$item) {
                    if (!empty($item['product_id'])) continue;
                    $matches = $byName->get($this->clean((string) $item['name']));
                    if (!$matches || $matches->count() !== 1) continue;
                    $product = $matches->first(); $item['product_id'] = (int) $product['id'];
                    if ($item['option_hint'] !== null) {
                        $option = collect($product['options'] ?? [])->first(fn($o) => $this->clean((string) $o['label']) === $this->clean((string) $item['option_hint']));
                        $item['option_id'] = $option['id'] ?? null;
                    }
                }
                unset($item);
            } catch (\Throwable $error) {
                // The employee picks the products; the names and quantities stay as hints.
            }
        }
        $items = $this->weighed($items);
        return ['decision' => 'DRAFT', 'fulfillment' => 'DELIVERY', 'source' => 'chat_menu', 'employee_review' => true,
            'customer' => $order['customer'], 'branch_hint' => $order['branch_name'], 'branch' => $branchId > 0 ? 'f:'.$branchId : null,
            'items' => array_values($items), 'approximate_total' => $order['total'], 'issues' => [],
            'evidence' => ['confirmation_ids' => [$summaryId]]];
    }

    /** Orders confirmed before «نصف» was written as 0.5 kilo. */
    private function weighed(array $items): array
    {
        return array_map(fn($item) => is_array($item) && !empty($item['option_id']) ? SoldPortion::asWeight($item) : $item, $items);
    }

    private function catalogFor(int $branchId, $actor): array
    {
        app()->setLocale('ar'); // Product, option and category names as the customer reads them.
        return app(TakeawayCatalog::class)->listing(['branch' => 'f:'.$branchId, 'per_page' => 500, 'page' => 1], $actor);
    }

    /** Website rules: only available, priced products; staff-only items stay at the branch. */
    private function sellable(array $catalog): array
    {
        return array_values(array_filter($catalog['items'] ?? [], fn($item) => $item['available'] && $item['price'] !== null
            && !\App\Support\PosOnlyProducts::is($item['id'])));
    }

    private function listing(int $branchId, $actor): array { return $this->sellable($this->catalogFor($branchId, $actor)); }

    /** Same rule as the website cart: by the kilo when the product is sold by weight. */
    private function mode(array $item): string
    {
        $mode = $item['quantity_mode'] ?? 'select';
        // Sold by the half or quarter kilo too: its full price is per kilo.
        foreach ($item['options'] ?? [] as $option) if (SoldPortion::kilos($item, $option) !== null) return 'weight';
        return $mode === 'weight' || ($mode === 'select' && preg_match('/كيلو|كجم/u', (string) $item['name'])) ? 'weight' : 'piece';
    }

    private function replies(string $channel) { return $channel === 'whatsapp' ? app(WhatsAppReplyService::class) : app(MetaReplyService::class); }
    private function clean(string $value): string { return trim(preg_replace('/[\p{Z}\s|]+/u', ' ', strip_tags($value))); }
    private function number(float $value): string { return rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.'); }
}
