<?php

namespace App\Services\Site;

use App\Models\User;
use Carbon\Carbon;
use App\Services\Dashboard\{BranchCustomers, BranchOrderSequence, MetaOrderWorkflow, MetaReplyService, WhatsAppOrderWorkflow, WhatsAppReplyService};
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * «إرسال المنيو» automatic sending, with no employee:
 *   the customer orders from the menu page → our «ملخص الطلب النهائي» goes into the chat → the customer answers
 *   «موافق على الطلب» → this sends the order to the branch (phone ticket + kitchen print) through the same
 *   analyse → quote → send steps the employee's «تحليل وإرسال الأوردر للفرع» button uses, then tells the customer.
 * Anything unsure (a change or question from the customer, closed branch, changed price, too far, a second order
 * on the same phone, missing branch pin …) is left in the chat for the employee, who still has the same button.
 */
class ChatMenuDispatch
{
    /** Short waits inside the order engine: try again next minute. */
    private const RETRY = ['TRANSCRIPT_SETTLING', 'ANALYSIS_BUSY', 'ACCEPTED_REPLIES_PENDING', 'CAPTURE_PENDING',
        'ANALYSIS_BACKOFF', 'DRAFT_REVISION_CHANGED', 'STALE_TRANSCRIPT'];
    private const MAX_ATTEMPTS = 15;
    private const LOOKBACK_HOURS = 12;

    public function __construct(private ChatMenu $menu) {}

    public function ready(): bool
    {
        return Schema::hasTable('chat_menu_links') && Schema::hasColumn('chat_menu_links', 'auto_status');
    }

    public function run(int $limit = 10): array
    {
        $metrics = ['dispatched' => 0, 'review' => 0, 'waiting' => 0, 'retry' => 0, 'skipped' => 0, 'errors' => 0];
        if (!$this->ready() || !in_array(true, (array) config('chat_menu.auto_dispatch', []), true)) return ['disabled' => 1] + $metrics;
        $links = DB::table('chat_menu_links')->whereNull('auto_status')->whereNotNull('submitted_at')->whereNotNull('summary')
            ->where('submitted_at', '>=', now()->subHours(self::LOOKBACK_HOURS))->orderBy('submitted_at')->limit($limit)->get();
        foreach ($links as $link) {
            try {
                $metrics[$this->handle($link)]++;
            } catch (\Throwable $error) {
                report($error); $metrics['errors']++;
                $this->leave($link, 'ERROR', false);
            }
        }
        return $metrics;
    }

    /** One menu order: returns the metrics key. */
    public function handle(object $link): string
    {
        $conversation = (int) $link->conversation_id;
        $channel = $this->channel($link);
        if ($channel === null || !(bool) config('chat_menu.auto_dispatch.'.$channel, false)) return 'skipped';
        // A newer menu order in the same chat replaces this one.
        if (DB::table('chat_menu_links')->where('channel', $link->channel)->where('conversation_id', $conversation)
            ->where('id', '>', $link->id)->whereNotNull('submitted_at')->exists()) return $this->leave($link, 'NEWER_MENU_ORDER', false, 'SKIPPED');
        $order = $this->menu->storedOrder($link);
        if (!$order || ($order['version'] ?? 1) < 2 || empty($order['branch_id']) || !isset($order['customer']['latitude'], $order['customer']['longitude']))
            return $this->leave($link, 'OLD_OR_BROKEN_ORDER', false, 'SKIPPED');
        $workflow = $link->channel === 'whatsapp' ? app(WhatsAppOrderWorkflow::class) : app(MetaOrderWorkflow::class);
        $drafts = $link->channel === 'whatsapp' ? 'whatsapp_order_drafts' : 'meta_order_drafts';
        // The employee was faster: nothing to do.
        // Drafts keep UTC times; menu links keep the app's (Cairo) time.
        $submittedUtc = Carbon::parse($link->submitted_at, config('app.timezone'))->utc()->format('Y-m-d H:i:s');
        if (Schema::hasTable($drafts) && DB::table($drafts)->where('conversation_id', $conversation)->where('status', 'DISPATCHED')
            ->where('dispatched_at', '>=', $submittedUtc)->exists()) return $this->leave($link, 'EMPLOYEE_SENT', false, 'SKIPPED');

        // The customer confirmed on the menu page, so no «موافق» is needed: the order goes as soon as its summary is in
        // the chat. A «موافق» or «شكرا» after the summary is fine; anything else the customer wrote (a change, a question)
        // hands the order to the employee.
        $approval = $workflow->chatMenuApproval($conversation);
        if ($approval['state'] === 'NONE') {
            if (now()->diffInMinutes($link->submitted_at) < (int) config('chat_menu.summary_wait_minutes', 15)) return 'waiting';
            return $this->leave($link, 'SUMMARY_NOT_IN_CHAT', true);
        }
        if ($approval['state'] !== 'APPROVED' && $approval['state'] !== 'WAITING')
            return $this->leave($link, $approval['reason'] ?? 'REVIEW_REQUIRED', true);

        // From here on a problem is handed to the employee, and the customer is told so.
        $phoneKey = BranchCustomers::phoneKey((string) ($order['customer']['phone'] ?? ''));
        if ($phoneKey === '') return $this->leave($link, 'INVALID_PHONE', true);
        if (DB::table('chat_menu_links')->where('id', '!=', $link->id)->where('phone_key', $phoneKey)->where('auto_status', 'DISPATCHED')
            ->where('auto_at', '>=', now()->subMinutes((int) config('chat_menu.duplicate_minutes', 120)))->exists())
            return $this->leave($link, 'DUPLICATE_ORDER', true);
        try { $branch = $this->menu->openBranch((int) $order['branch_id']); }
        catch (HttpException $error) { return $this->leave($link, $error->getStatusCode() === 409 ? 'BRANCH_CLOSED' : 'BRANCH_UNAVAILABLE', true); }
        $actor = $this->actor($link);
        if (!$actor) return $this->leave($link, 'NO_DISPATCH_ACTOR', true);

        try {
            // Forced: an earlier analysis of the same messages (not from the menu) must not stand in for this order.
            // A menu order is read from its stored copy, never by the AI, so this costs nothing.
            $analysis = $workflow->analyze($conversation, $actor, true);
            $draft = $analysis['draft'] ?? null;
            if (($draft['status'] ?? null) === 'DISPATCHED') return $this->leave($link, 'EMPLOYEE_SENT', false, 'SKIPPED');
            if (!$draft || ($draft['data']['source'] ?? null) !== 'chat_menu' || ($draft['data']['branch'] ?? null) !== 'f:'.(int) $order['branch_id'])
                return $this->leave($link, 'DRAFT_NOT_MENU_ORDER', true);
            $review = $this->review($order, (int) $draft['revision']);
            $quoted = $workflow->quote((int) $draft['id'], $review, $actor);
            $problem = $this->priceProblem($order, $quoted);
            if ($problem !== null) return $this->leave($link, $problem, true);
            $final = $quoted['draft']['review']; $final['expected_revision'] = (int) $quoted['draft']['revision'];
            $sent = $workflow->dispatch((int) $draft['id'], $final, $actor);
        } catch (ValidationException $error) {
            return $this->leave($link, 'INVALID_ORDER', true);
        } catch (HttpException $error) {
            $code = preg_match('/\A[A-Z][A-Z_]{2,58}\z/', $error->getMessage()) ? $error->getMessage() : 'HTTP_'.$error->getStatusCode();
            if (in_array($code, self::RETRY, true) && (int) $link->auto_attempts + 1 < self::MAX_ATTEMPTS) {
                DB::table('chat_menu_links')->where('id', $link->id)->update(['auto_attempts' => (int) $link->auto_attempts + 1, 'updated_at' => now()]);
                return 'retry';
            }
            return $this->leave($link, $code, true);
        }

        $ticket = (int) ($sent['ticket_id'] ?? 0);
        DB::table('chat_menu_links')->where('id', $link->id)->whereNull('auto_status')->update(['auto_status' => 'DISPATCHED',
            'auto_reason' => null, 'ticket_id' => $ticket ?: null, 'auto_at' => now(), 'updated_at' => now()]);
        $total = (string) ($quoted['quote']['total'] ?? $order['grand_total'] ?? '');
        $this->tell($link, $actor, implode("\n", array_filter([
            '✅ طلبك اتأكد واتبعت لـ'.$this->clean((string) $branch->name),
            $this->ticketNumber($ticket) ? 'رقم الطلب: '.$this->ticketNumber($ticket) : null,
            $total !== '' ? 'الإجمالي المطلوب: '.$this->number((float) $total).' جنيه' : null,
            '🛵 الأوردر هيوصلك خلال 60 : 90 دقيقة.',
            'لو محتاج تعدّل حاجة اكتبلنا هنا.',
        ])));
        return 'dispatched';
    }

    /** The exact order the customer confirmed on the menu page, in the shape the employee's review form sends. */
    private function review(array $order, int $revision): array
    {
        $customer = $order['customer'];
        return ['expected_revision' => $revision, 'branch' => 'f:'.(int) $order['branch_id'],
            'customer_name' => (string) $customer['name'], 'customer_phone' => (string) $customer['phone'],
            'address' => (string) $customer['address'], 'area' => (string) ($customer['area'] ?? ''),
            'delivery_notes' => (string) ($customer['notes'] ?? ''),
            'latitude' => (float) $customer['latitude'], 'longitude' => (float) $customer['longitude'], 'location_confirmed' => true,
            'items' => array_map(static fn(array $item) => ['product_id' => (int) $item['product_id'], 'quantity' => (string) $item['quantity'],
                'quantity_mode' => (string) $item['quantity_mode'], 'option_id' => (string) ($item['option_id'] ?? '')], $order['items'])];
    }

    /** The customer approved the prices on the page: any change since then waits for the employee. */
    private function priceProblem(array $order, array $quoted): ?string
    {
        $cents = static fn($value) => (int) round((float) $value * 100);
        $quote = $quoted['quote'] ?? []; $delivery = $quoted['delivery'] ?? [];
        if (!isset($quote['subtotal']) || $cents($quote['subtotal']) !== $cents($order['total'] ?? -1)) return 'PRICE_CHANGED';
        if (($order['delivery_fee'] ?? null) === null) return 'DELIVERY_FEE_UNKNOWN';
        if (!isset($delivery['delivery_fee']) || abs($cents($delivery['delivery_fee']) - $cents($order['delivery_fee'])) > 100) return 'DELIVERY_FEE_CHANGED';
        if ((float) ($delivery['distance_km'] ?? 0) > (float) config('chat_menu.max_distance_km', 40)) return 'TOO_FAR';
        return null;
    }

    /**
     * Leave the order for the employee (or skip it). When the customer already approved, they hear that it
     * arrived and is being checked, so they don't wait in silence.
     */
    private function leave(object $link, string $reason, bool $tellCustomer, string $status = 'REVIEW'): string
    {
        $updated = DB::table('chat_menu_links')->where('id', $link->id)->whereNull('auto_status')
            ->update(['auto_status' => $status, 'auto_reason' => substr($reason, 0, 60), 'auto_at' => now(), 'updated_at' => now()]);
        if ($updated === 1 && $tellCustomer && ($actor = $this->actor($link))) {
            $this->tell($link, $actor, "✅ استلمنا طلبك، وزميلنا بيراجعه وهيأكدهولك خلال دقايق.");
        }
        return $status === 'REVIEW' ? 'review' : 'skipped';
    }

    /** A message to the customer in the same chat; a failed send never undoes the order. */
    private function tell(object $link, $actor, string $text): void
    {
        try {
            $service = $link->channel === 'whatsapp' ? app(WhatsAppReplyService::class) : app(MetaReplyService::class);
            $state = $service->state($actor, (int) $link->conversation_id);
            if (($state['can_reply'] ?? false) !== true || !$state['latest_inbound_id']) return;
            $service->send($actor, (int) $link->conversation_id, ['client_request_id' => (string) Str::uuid(),
                'expected_inbound_id' => (int) $state['latest_inbound_id'], 'text' => $text]);
        } catch (\Throwable $error) {
            report($error);
        }
    }

    /** whatsapp | messenger | instagram */
    private function channel(object $link): ?string
    {
        if ($link->channel === 'whatsapp') return 'whatsapp';
        $network = DB::table('meta_inbox_conversations')->where('id', $link->conversation_id)->value('waba_id');
        return in_array($network, ['messenger', 'instagram'], true) ? $network : null;
    }

    private function actor(object $link)
    {
        $id = (int) (config('chat_menu.dispatch_actor_id') ?: $link->actor_id);
        return $id > 0 ? User::withoutGlobalScopes()->find($id) : null;
    }

    private function ticketNumber(int $ticket): ?string
    {
        if ($ticket < 1) return null;
        $row = DB::table('pos_service_tickets')->where('id', $ticket)->first();
        return $row ? BranchOrderSequence::display($row, (string) $row->branch, 'phone', '#'.$ticket) : '#'.$ticket;
    }

    private function clean(string $value): string { return trim(preg_replace('/[\p{Z}\s|]+/u', ' ', strip_tags($value))); }
    private function number(float $value): string { return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.'); }
}
