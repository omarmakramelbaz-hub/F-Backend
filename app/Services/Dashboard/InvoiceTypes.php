<?php

namespace App\Services\Dashboard;

use App\Services\GoServices\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The invoice review's types. Takeaway, dine-in and delivery are the invoice's own channel; a WhatsApp or a
 * website order is saved as a delivery ticket, so its type is where that ticket came from. App orders have no invoice.
 */
class InvoiceTypes
{
    public function __construct(private TakeawayAccess $access) {}

    public function only($query, string $type): void
    {
        if (!$this->access->has('takeaway_orders', 'channel')) {
            if ($type !== 'takeaway') $query->whereRaw('1 = 0');
            return;
        }
        if ($type === 'app') { $query->whereRaw('1 = 0'); return; }
        if (in_array($type, ['takeaway', 'dine'], true)) { $query->where('channel', $type); return; }
        $query->where('channel', 'phone');
        if ($type === 'whatsapp') $this->from($query, $this->whatsapp());
        elseif ($type === 'website') { $this->from($query, $this->storefront()); $this->notFrom($query, $this->whatsapp()); }
        else $this->notFrom($query, array_merge($this->whatsapp(), $this->storefront()));
    }

    /** Invoice id => 'whatsapp' or 'website', for the invoices which came from there. */
    public function sources($rows): array
    {
        $tickets = $rows->filter(fn ($row) => ($row->channel ?? '') === 'phone' && !empty($row->ticket_id))
            ->mapWithKeys(fn ($row) => [(int) $row->ticket_id => (int) $row->id])->all();
        $result = [];
        if ($tickets) foreach (['website'=>$this->storefront(), 'whatsapp'=>$this->whatsapp()] as $type => $origins) foreach ($origins as $origin)
            foreach ($origin->whereIn('origin.ticket_id', array_keys($tickets))->pluck('origin.ticket_id') as $ticket) $result[$tickets[(int) $ticket]] = $type;
        return $result;
    }

    /** The app's completed orders of the operating day. They have no register invoice; their details open as on the app orders page. */
    public function appOrders(array $branches, string $date): array
    {
        foreach (['resturant_id', 'type', 'status', 'created_at', 'payment_type'] as $column) if (!$this->access->has('orders', $column)) return [];
        $owners = [];
        foreach ($branches as $branch) if (str_starts_with($branch, 'f:'))
            foreach (FasakhanstaStoreFulfillment::sourceRestaurantIdsForBranch((int) substr($branch, 2)) as $id) $owners[$id] = $branch;
        $zone = config('app.timezone', 'Africa/Cairo');
        $orders = DB::table('orders')->whereIn('resturant_id', array_keys($owners))->where('type', 'current')->where('status', 'completed')
            ->where('created_at', '>=', OperatingDay::start($date)->setTimezone($zone)->toDateTimeString())
            ->where('created_at', '<', OperatingDay::end($date)->setTimezone($zone)->toDateTimeString())->orderByDesc('id')->get();
        if ($orders->isEmpty()) return [];
        $names = DB::table('resturants')->whereIn('id', $orders->pluck('resturant_id')->unique()->all())->pluck('name', 'id');
        $carts = DB::table('carts')->whereIn('order_id', $orders->pluck('id')->all())->get()->groupBy('order_id');
        $amounts = app(BranchShiftClosing::class); $board = app(OrderBoardService::class); $rate = null; $result = [];
        foreach ($orders as $order) {
            try { [$cents] = $amounts->appAmount($order, $carts->get($order->id, collect()), $rate); }
            catch (HttpException $error) { $cents = (int) round((float) ($order->total_price ?? 0) * 100); }
            $branch = $owners[(int) $order->resturant_id];
            $result[] = ['id'=>(int) $order->id, 'number'=>trim((string) ($order->order_no ?? '')) ?: BranchOrderSequence::display($order, $branch, 'app', '#'.$order->id),
                'branch'=>['value'=>$branch, 'name'=>$names[$order->resturant_id] ?? '—'], 'channel'=>'app', 'source'=>'app',
                'created_at'=>Carbon::parse($order->created_at, $zone)->setTimezone($zone)->toIso8601String(),
                'payment_method'=>(string) $order->payment_type, 'payment_label'=>$board->payment((string) $order->payment_type),
                'total'=>Money::decimal($cents), 'status'=>'completed', 'can_reprint'=>false, 'receipt_url'=>null,
                'details_url'=>route('order-board.details', ['source'=>'legacy', 'id'=>$order->id])];
        }
        return $result;
    }

    private function whatsapp(): array
    {
        $origins = array_filter([$this->origin('whatsapp_order_drafts', 'dispatched_at'), $this->origin('chat_menu_links', 'auto_at')]);
        foreach ($origins as $origin) if ($origin->from === 'chat_menu_links as origin') $origin->where('origin.channel', 'whatsapp');
        return array_values($origins);
    }

    private function storefront(): array { return array_values(array_filter([$this->origin('web_storefront_orders', 'created_at')])); }

    /** The tickets a table's rows made; a row older than its ticket belongs to an id reused after a data reset. */
    private function origin(string $table, string $madeAt)
    {
        foreach (['ticket_id', $madeAt] as $column) if (!$this->access->has($table, $column)) return null;
        return DB::table($table.' as origin')->join('pos_service_tickets as made', 'made.id', '=', 'origin.ticket_id')
            ->whereColumn('origin.'.$madeAt, '>=', 'made.created_at')->select('origin.ticket_id');
    }

    private function from($query, array $origins): void
    {
        $query->where(function ($any) use ($origins) {
            $any->whereRaw('1 = 0');
            foreach ($origins as $origin) $any->orWhereIn('ticket_id', $origin);
        });
    }

    private function notFrom($query, array $origins): void
    {
        foreach ($origins as $origin) $query->where(fn ($q) => $q->whereNull('ticket_id')->orWhereNotIn('ticket_id', $origin));
    }
}
