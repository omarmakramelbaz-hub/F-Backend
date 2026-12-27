<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\MetaInboxAccess;
use App\Services\Dashboard\MetaInboxConsumer;
use App\Services\Dashboard\MetaMediaService;
use App\Support\WhatsAppInboxProtocol;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class MetaInboxController extends Controller
{
    private const THREAD_LIMIT = 25;
    private const MESSAGE_LIMIT = 50;

    public function index(MetaInboxAccess $access)
    {
        try {
            $actor = $access->actor(auth('admin')->user());
            $available = $access->available();
            $whatsAppAccess = app(\App\Services\Dashboard\WhatsAppInboxAccess::class);
            $whatsAppInbox = $whatsAppAccess->canAccess($actor)
                ? app(WhatsAppInboxController::class)->bootstrap($whatsAppAccess) : null;
            return response()->view('admin.meta.index', ['waInbox' => [
                'available' => $available,
                'conversations_url' => route('meta-inbox.conversations'),
                'messages_base_url' => url('/admin/meta/conversations'),
                'initial_channel' => in_array(request()->query('channel'), ['messenger', 'instagram', 'whatsapp'], true) ? request()->query('channel') : '',
                'connection_url' => $access->canConnect($actor) ? route('meta-connection.index') : null,
                'labels' => $this->labels(),
            ], 'whatsAppInbox' => $whatsAppInbox])->withHeaders($this->privateHeaders());
        } catch (HttpException $error) {
            return response(app()->getLocale() === 'ar' ? 'غير مسموح بعرض المحادثات.' : 'Inbox access denied.',
                $error->getStatusCode())->withHeaders($this->privateHeaders());
        } catch (\Throwable $error) {
            return response(app()->getLocale() === 'ar' ? 'الرسائل غير متاحة الآن.' : 'Inbox temporarily unavailable.',
                503)->withHeaders($this->privateHeaders());
        }
    }

    public function conversations(Request $request, MetaInboxAccess $access)
    {
        return $this->read($access, function ($actor) use ($request) {
            $input = $request->validate(['cursor' => 'nullable|string|max:1500']);
            $query = $this->scopedConversations();
            $channel = $request->query('channel');
            abort_unless($channel === null || in_array($channel, ['messenger', 'instagram'], true), 422);
            if ($channel !== null) $query->where('waba_id', $channel);
            $total = (clone $query)->count();
            if (!empty($input['cursor'])) {
                $cursor = $this->decodeCursor($input['cursor'], $channel);
                $query->where(function ($q) use ($cursor) {
                    $q->where('last_message_at', '<', $cursor['last'])
                        ->orWhere(function ($same) use ($cursor) {
                            $same->where('last_message_at', $cursor['last'])->where('id', '<', $cursor['id']);
                        });
                });
            }
            $latestMessage = DB::table('meta_inbox_messages')->select('id')
                ->whereColumn('conversation_id', 'meta_inbox_conversations.id')
                ->orderByDesc('sent_at')->orderByDesc('id')->limit(1);
            $rows = $query->orderByDesc('last_message_at')->orderByDesc('id')
                ->select(['id', 'customer', 'last_message_at', 'waba_id', 'phone_number_id'])
                ->selectSub($latestMessage, 'preview_message_id')->limit(self::THREAD_LIMIT + 1)->get();
            $more = $rows->count() > self::THREAD_LIMIT;
            $rows = $rows->take(self::THREAD_LIMIT)->values();
            $ids = $rows->pluck('preview_message_id')->filter()->all();
            $hiddenIds = app(MetaMediaService::class)->hiddenIds($actor, $ids);
            $previews = [];
            if ($ids) {
                // One latest-by-sent-time message per conversation; no full histories are loaded.
                foreach (DB::table('meta_inbox_messages')->whereIn('id', $ids)
                    ->get(['id', 'conversation_id', 'content', 'type', 'direction']) as $message) {
                    $hidden = in_array((int) $message->id, $hiddenIds, true);
                    $dto = $hidden ? null : $this->decrypt($message->content);
                    $previews[(int) $message->conversation_id] = [
                        'text' => $hidden ? $this->hiddenText() : $this->displayText($dto, 160),
                        'type' => $hidden ? 'system' : $this->shownType((string) $message->type, $dto),
                        'direction' => $message->direction === 'outbound' ? 'outbound' : 'inbound',
                        'unavailable' => !$hidden && $dto === null, 'hidden' => $hidden,
                    ];
                }
            }
            $items = [];
            foreach ($rows as $row) {
                $customer = $this->decrypt($row->customer);
                $items[] = [
                    'id' => (int) $row->id,
                    'channel' => $row->waba_id, 'account_label' => MetaInboxAccess::label($row->waba_id, $row->phone_number_id),
                    'account_key' => hash('sha256', $row->waba_id . ':' . $row->phone_number_id),
                    'name' => $this->safeText($customer['name'] ?? null, 100),
                    'phone' => $this->phone($customer['phone'] ?? null),
                    'last_message_at' => $this->timestamp($row->last_message_at),
                    'preview' => $previews[(int) $row->id] ?? null,
                ];
            }
            $last = $rows->last();
            return ['success' => true, 'conversations' => $items, 'total' => $total,
                'next_cursor' => $more && $last ? Crypt::encryptString(json_encode([
                    'scope' => MetaInboxAccess::fingerprint(), 'channel' => $channel,
                    'last' => $last->last_message_at, 'id' => (int) $last->id,
                ], JSON_THROW_ON_ERROR)) : null];
        });
    }

    public function messages(Request $request, string $conversation, MetaInboxAccess $access)
    {
        return $this->read($access, function ($actor) use ($request, $conversation) {
            $conversation = filter_var($conversation, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            abort_unless(is_int($conversation), 404);
            $input = $request->validate([
                'before_id' => 'nullable|integer|min:1|max:' . PHP_INT_MAX,
                'after_id' => 'nullable|integer|min:0|max:' . PHP_INT_MAX,
            ]);
            abort_if(isset($input['before_id'], $input['after_id']), 422);
            $thread = $this->scopedConversations()->where('id', $conversation)
                ->first(['id', 'customer', 'peer_hash', 'last_message_at', 'waba_id', 'phone_number_id']);
            abort_unless($thread, 404);
            $query = DB::table('meta_inbox_messages')->where('conversation_id', $conversation);
            $newer = isset($input['after_id']);
            if ($newer) $query->where('id', '>', (int) $input['after_id']);
            if (isset($input['before_id'])) $query->where('id', '<', (int) $input['before_id']);
            $rows = $newer ? $query->orderBy('id') : $query->orderByDesc('id');
            $rows = $rows->limit(self::MESSAGE_LIMIT + 1)
                ->get(['id', 'conversation_id', 'message_key', 'content', 'direction', 'type', 'source', 'sent_at', 'created_at']);
            $more = $rows->count() > self::MESSAGE_LIMIT;
            $rows = $rows->take(self::MESSAGE_LIMIT)->values();
            if (!$newer) $rows = $rows->reverse()->values();
            $media = app(MetaMediaService::class);
            $hiddenIds = $media->hiddenIds($actor, $rows->pluck('id')->all());
            $items = []; $dtos = [];
            foreach ($rows as $row) if (!in_array((int) $row->id, $hiddenIds, true)) $dtos[(int) $row->id] = $this->decrypt($row->content);
            [$quotes, $reactions] = $this->chatMarks($actor, $thread, $rows, $dtos);
            foreach ($rows as $row) {
                $hidden = in_array((int) $row->id, $hiddenIds, true);
                $dto = $hidden ? null : ($dtos[(int) $row->id] ?? null);
                $items[] = [
                    'id' => (int) $row->id,
                    'projection_key' => is_string($row->message_key) && preg_match('/\A[a-f0-9]{64}\z/', $row->message_key) ? $row->message_key : null,
                    'direction' => $row->direction === 'outbound' ? 'outbound' : 'inbound',
                    'type' => $hidden ? 'system' : $this->shownType((string) $row->type, $dto),
                    'text' => $hidden ? $this->hiddenText() : $this->displayText($dto, 20000),
                    'cart' => $this->displayCart($dto),
                    'media' => $hidden ? [] : $media->descriptors($thread, $row, $dto),
                    'hidden' => $hidden,
                    'sent_at' => $this->timestamp($row->sent_at),
                    'received_at' => $this->timestamp($row->created_at),
                    'unavailable' => !$hidden && $dto === null,
                    'quote' => $hidden ? null : ($quotes[(int) $row->id] ?? null),
                    'reactions' => $hidden ? null : ($reactions[(string) $row->message_key] ?? null),
                ];
            }
            $customer = $this->decrypt($thread->customer);
            return ['success' => true, 'conversation' => [
                'id' => (int) $thread->id,
                'channel' => $thread->waba_id, 'account_label' => MetaInboxAccess::label($thread->waba_id, $thread->phone_number_id),
                'account_key' => hash('sha256', $thread->waba_id . ':' . $thread->phone_number_id),
                'name' => $this->safeText($customer['name'] ?? null, 100),
                'phone' => $this->phone($customer['phone'] ?? null),
            ], 'messages' => $items, 'has_more' => $more,
                'next_before_id' => !$newer && $more && $rows->first() ? (int) $rows->first()->id : null,
                'last_id' => $rows->last() ? (int) $rows->last()->id : ($newer ? (int) $input['after_id'] : 0)];
        });
    }

    public function profile(Request $request, string $conversation, MetaInboxAccess $access)
    {
        try {
            $access->actor(auth('admin')->user());
            abort_unless($access->available(), 503);
            abort_unless($request->except('_token') === [], 422);
            $id = filter_var($conversation, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            abort_unless(is_int($id) && $this->scopedConversations()->where('id', $id)->exists(), 404);
            app(\App\Services\Dashboard\MetaProfileService::class)->refresh(1, $id);
            $access->actor(auth('admin')->user());
            $row = $this->scopedConversations()->where('id', $id)->first(['customer']);
            abort_unless($row, 404);
            $customer = $this->decrypt($row->customer);
            return response()->json(['success' => true, 'conversation_id' => $id,
                'name' => $this->safeText($customer['name'] ?? null, 100)])->withHeaders($this->privateHeaders());
        } catch (HttpException $error) { return $this->failure($error->getStatusCode()); }
        catch (\Throwable $error) { return $this->failure(503); }
    }

    /** Quoted messages (from Meta's reply_to, or the dashboard's own record) and reactions, in two scoped lookups. */
    private function chatMarks($actor, object $thread, $rows, array $dtos): array
    {
        $quotes = []; $reactions = [];
        try {
            $scope = $thread->waba_id . ':' . $thread->phone_number_id . ':'; $wanted = [];
            $links = \Illuminate\Support\Facades\Schema::hasTable('meta_inbox_reply_links')
                ? DB::table('meta_inbox_reply_links')->where('conversation_id', $thread->id)
                    ->whereIn('message_key', $rows->pluck('message_key')->all())->pluck('quoted_key', 'message_key')->all() : [];
            foreach ($rows as $row) {
                $mid = $dtos[(int) $row->id]['content']['message']['meta']['reply_to']['mid'] ?? null;
                $key = is_string($mid) && $mid !== '' && strlen($mid) <= 512 ? hash('sha256', 'whatsapp-message-v1:' . $scope . $mid) : ($links[$row->message_key] ?? null);
                if (is_string($key)) $wanted[(int) $row->id] = $key;
            }
            if ($wanted) {
                $found = DB::table('meta_inbox_messages')->where('conversation_id', $thread->id)->whereIn('message_key', array_values(array_unique($wanted)))
                    ->get(['id', 'message_key', 'content', 'direction', 'type'])->keyBy('message_key');
                $hidden = app(MetaMediaService::class)->hiddenIds($actor, $found->pluck('id')->all());
                foreach ($wanted as $id => $key) {
                    $target = $found->get($key); if (!$target || in_array((int) $target->id, $hidden, true)) continue;
                    $dto = $this->decrypt($target->content);
                    $quotes[$id] = ['id' => (int) $target->id, 'direction' => $target->direction === 'outbound' ? 'outbound' : 'inbound',
                        'type' => $this->messageType($target->type), 'text' => $this->displayText($dto, 300)];
                }
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('meta_inbox_reactions')) {
                foreach (DB::table('meta_inbox_reactions')->where('conversation_id', $thread->id)->whereNotNull('emoji')
                    ->whereIn('message_key', $rows->pluck('message_key')->all())->get(['message_key', 'direction', 'emoji']) as $reaction)
                    $reactions[$reaction->message_key][$reaction->direction === 'outbound' ? 'business' : 'customer'] = $reaction->emoji;
            }
        } catch (\Throwable $error) {} // Quotes and reactions are decoration; the messages still load.
        return [$quotes, $reactions];
    }

    private function read(MetaInboxAccess $access, callable $callback)
    {
        try {
            $actor = $access->actor(auth('admin')->user());
            abort_unless($access->available(), 503);
            // Bounded local projection keeps the open inbox current without a background-worker assumption.
            // This only materializes received encrypted events; it never sends messages or creates orders.
            $warning = false;
            try {
                $projection = app(MetaInboxConsumer::class)->consume(20);
                $warning = ($projection['errors'] ?? 0) > 0 || ($projection['quarantined_events'] ?? 0) > 0;
            } catch (\Throwable $error) {
                $warning = true;
            }
            $result = $callback($actor);
            $result['projection_warning'] = $warning;
            return response()->json($result)->withHeaders($this->privateHeaders());
        } catch (ValidationException $error) {
            return $this->failure(422);
        } catch (HttpException $error) {
            return $this->failure($error->getStatusCode());
        } catch (\Throwable $error) {
            // Database errors and encrypted records must never be returned or logged with chat content.
            return $this->failure(503);
        }
    }

    private function scopedConversations()
    {
        return MetaInboxAccess::scope(DB::table('meta_inbox_conversations'));
    }

    private function decodeCursor(string $value, ?string $channel): array
    {
        try {
            $cursor = json_decode(Crypt::decryptString($value), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($cursor) || ($cursor['scope'] ?? null) !== MetaInboxAccess::fingerprint()
                || ($cursor['channel'] ?? null) !== $channel
                || !is_int($cursor['id'] ?? null) || $cursor['id'] < 1
                || !is_string($cursor['last'] ?? null)
                || !preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\z/', $cursor['last'])) {
                abort(422);
            }
            return $cursor;
        } catch (\Throwable $error) {
            abort(422);
        }
    }

    private function decrypt(string $value): ?array
    {
        try {
            $decoded = json_decode(Crypt::decryptString($value), true, 512, JSON_THROW_ON_ERROR);
            return is_array($decoded) ? $decoded : null;
        } catch (\Throwable $error) {
            return null;
        }
    }

    private function safeText($value, int $limit): ?string
    {
        return is_string($value) && $value !== '' ? mb_substr($value, 0, $limit) : null;
    }

    /** A card (Messenger/Instagram template, e.g. «إرسال المنيو») shows as its title and subtitle, like a text message. */
    private function templateText(?array $dto, int $limit): ?string
    {
        $attachment = $dto['content']['message']['meta']['attachments'][0] ?? null;
        if (!is_array($attachment) || ($attachment['type'] ?? null) !== 'template' || !is_array($attachment['payload'] ?? null)) return null;
        $payload = $attachment['payload'];
        $element = $payload['elements'][0] ?? $payload['generic']['elements'][0] ?? null;
        // A button message's echo keeps its text in the attachment's title.
        if (!is_array($element)) return $this->safeText($payload['text'] ?? $payload['button']['text'] ?? $attachment['title'] ?? null, $limit);
        $text = trim(implode("\n", array_filter([$element['title'] ?? null, $element['subtitle'] ?? null], 'is_string')));
        return $this->safeText($text === '' ? null : $text, $limit);
    }

    private function shownType(string $type, ?array $dto): string
    {
        return $type === 'document' && $this->templateText($dto, 300) !== null ? 'text' : $this->messageType($type);
    }

    private function displayText(?array $dto, int $limit): ?string
    {
        if ($dto === null) return null;
        $text = $this->safeText($dto['text'] ?? null, $limit);
        if ($text !== null) return $text;
        $type = $dto['type'] ?? null;
        $message = $dto['content']['message'] ?? null;
        if (!is_array($message)) return null;
        $card = $this->templateText($dto, $limit);
        if ($card !== null) return $card;
        // Display a small, explicit text selection from attachments; never expose the raw DTO.
        if (in_array($type, ['image', 'video', 'document'], true)) {
            return $this->safeText($message[$type]['caption'] ?? null, $limit);
        }
        if ($type === 'location') {
            $location = $message['location'] ?? null;
            if (!is_array($location)) return null;
            $parts = [];
            foreach (['name', 'address'] as $field) {
                $value = $this->safeText($location[$field] ?? null, 500);
                if ($value !== null) $parts[] = $value;
            }
            $latitude = $location['latitude'] ?? null;
            $longitude = $location['longitude'] ?? null;
            if (is_numeric($latitude) && is_numeric($longitude)
                && (float) $latitude >= -90 && (float) $latitude <= 90
                && (float) $longitude >= -180 && (float) $longitude <= 180) {
                $parts[] = number_format((float) $latitude, 6, '.', '') . ', '
                    . number_format((float) $longitude, 6, '.', '');
            }
            return $parts ? $this->safeText(implode("\n", $parts), $limit) : null;
        }
        if ($type === 'button') return $this->safeText($message['button']['text'] ?? null, $limit);
        if ($type === 'reaction') return $this->safeText($message['reaction']['emoji'] ?? null, $limit);
        if ($type === 'interactive') {
            return $this->safeText($message['interactive']['button_reply']['title']
                ?? $message['interactive']['list_reply']['title'] ?? null, $limit);
        }
        if ($type === 'order') {
            $cart = $this->displayCart($dto);
            return $cart === null ? null : $this->safeText($cart['text'] ?: count($cart['product_items'])
                . ' × ' . ($this->labels()['cart_title'] ?? 'Cart') . ' · ' . $cart['total_price'] . ' ' . $cart['currency'], $limit);
        }
        return null;
    }

    private function displayCart(?array $dto): ?array
    {
        if (($dto['type'] ?? null) !== 'order' || ($dto['direction'] ?? null) !== 'inbound') return null;
        $cart = WhatsAppInboxProtocol::cart($dto['content']['message']['order'] ?? null);
        if ($cart === null) return null;
        $names = config('whatsapp_cart.product_names', []);
        $catalogNames = is_array($names) && is_array($names[$cart['catalog_id']] ?? null)
            ? $names[$cart['catalog_id']] : [];
        foreach ($cart['product_items'] as &$item) {
            $name = $catalogNames[$item['product_retailer_id']] ?? null;
            if (is_string($name) && $name !== '' && trim($name) === $name && strlen($name) <= 800
                && preg_match('//u', $name) === 1 && mb_strlen($name, 'UTF-8') <= 200
                && !preg_match('/[\x00-\x1f\x7f]/', $name)) $item['name'] = $name;
        }
        unset($item);
        return $cart;
    }

    private function phone($value): ?string
    {
        return is_string($value) && preg_match('/\A[0-9]{6,20}\z/', $value) ? '+' . $value : null;
    }

    private function timestamp($value): ?string
    {
        try {
            return is_string($value) && $value !== '' ? CarbonImmutable::parse($value, 'UTC')->toIso8601String() : null;
        } catch (\Throwable $error) {
            return null;
        }
    }

    private function messageType($value): string
    {
        return in_array($value, ['text', 'image', 'video', 'audio', 'document', 'sticker', 'location',
            'contacts', 'interactive', 'button', 'reaction', 'order', 'system'], true) ? $value : 'other';
    }

    private function failure(int $status)
    {
        return response()->json(['success' => false, 'error' => 'INBOX_UNAVAILABLE'], $status)
            ->withHeaders($this->privateHeaders());
    }

    private function privateHeaders(): array
    {
        return ['Cache-Control' => 'private, no-store, max-age=0', 'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff'];
    }

    private function hiddenText(): string
    {
        return app()->getLocale() === 'ar' ? 'تم حذف هذه الرسالة من لوحتك.' : 'This message was deleted from your dashboard.';
    }

    private function labels(): array
    {
        if (app()->getLocale() !== 'ar') return [
            'title' => 'Meta inbox', 'subtitle' => \App\Support\Client::text('Fasakhansta · Instagram / Messenger'),
            'read_only' => 'Review received customer messages and outgoing business messages.',
            'no_send' => 'Reply through Meta Business Suite. This page displays received copies.',
            'central_scope' => 'Central inbox', 'refresh' => 'Refresh', 'loading' => 'Loading…',
            'connected' => 'Updated', 'offline' => 'Meta messaging requires an internet connection.',
            'unavailable' => 'The inbox is temporarily unavailable. Try refreshing.',
            'denied' => 'Your access has changed. The conversation is no longer available.',
            'projection_warning' => 'Some received messages could not be updated.',
            'empty' => 'No conversations received yet.', 'conversations' => 'Conversations',
            'choose_conversation' => 'Choose a conversation', 'messages' => 'Messages',
            'more_conversations' => 'More conversations', 'older_messages' => 'Older messages',
            'back' => 'Conversations', 'customer' => 'Customer', 'business' => 'Business message',
            'message_unavailable' => 'This message could not be read.', 'no_messages' => 'No messages in this conversation.',
            'cart_title' => 'Submitted cart', 'cart_product' => 'Catalog product', 'cart_quantity' => 'Catalog units',
            'cart_unit_price' => 'Quoted unit price', 'cart_total' => 'Quoted cart subtotal',
            'cart_note' => 'Product IDs are matched to the branch catalog before creating an order.',
            'types' => ['text' => 'Text', 'image' => 'Image', 'video' => 'Video', 'audio' => 'Voice message',
                'document' => 'Document', 'sticker' => 'Sticker', 'location' => 'Location', 'contacts' => 'Contact',
                'interactive' => 'Interactive message', 'button' => 'Button reply', 'reaction' => 'Reaction',
                'order' => 'WhatsApp order message', 'system' => 'System message', 'other' => 'Message'],
        ];
        return [
            'title' => 'رسائل ميتا', 'subtitle' => \App\Support\Client::text('فسخانستا · إنستجرام / ماسنجر'),
            'read_only' => 'متابعة رسائل العملاء والرسائل الصادرة من حساب النشاط.',
            'no_send' => 'الرد من ميتا بيزنس. هذه الصفحة تعرض نسخ الرسائل المستلمة.',
            'central_scope' => 'صندوق الإدارة', 'refresh' => 'تحديث', 'loading' => 'جارٍ التحميل…',
            'connected' => 'تم التحديث', 'offline' => 'رسائل ميتا تحتاج اتصالًا بالإنترنت.',
            'unavailable' => 'الرسائل غير متاحة الآن. حاول التحديث.',
            'denied' => 'تغيّرت صلاحية حسابك. المحادثة لم تعد متاحة.',
            'projection_warning' => 'تعذّر تحديث بعض الرسائل المستلمة.',
            'empty' => 'لم تصل محادثات بعد.', 'conversations' => 'المحادثات',
            'choose_conversation' => 'اختر محادثة لعرض الرسائل', 'messages' => 'الرسائل',
            'more_conversations' => 'عرض محادثات أخرى', 'older_messages' => 'رسائل أقدم',
            'back' => 'المحادثات', 'customer' => 'العميل', 'business' => 'رسالة من النشاط',
            'message_unavailable' => 'تعذّرت قراءة هذه الرسالة.', 'no_messages' => 'لا توجد رسائل في هذه المحادثة.',
            'cart_title' => 'سلة العميل', 'cart_product' => 'صنف الكتالوج', 'cart_quantity' => 'عدد وحدات الصنف',
            'cart_unit_price' => 'سعر الوحدة في السلة', 'cart_total' => 'إجمالي أصناف السلة',
            'cart_note' => 'تُطابق الأصناف مع قائمة الفرع قبل إنشاء الطلب.',
            'types' => ['text' => 'رسالة نصية', 'image' => 'صورة', 'video' => 'فيديو', 'audio' => 'رسالة صوتية',
                'document' => 'مستند', 'sticker' => 'ملصق', 'location' => 'موقع', 'contacts' => 'جهة اتصال',
                'interactive' => 'رسالة تفاعلية', 'button' => 'ردّ بزر', 'reaction' => 'تفاعل',
                'order' => 'رسالة طلب واتساب', 'system' => 'رسالة نظام', 'other' => 'رسالة'],
        ];
    }
}
