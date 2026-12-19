<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Carbon\Carbon;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use App\Models\Wallet;
use Notification;
class SendUserMoneybackCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'notify:moneyback';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Note: moneyback for user !';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
             $twoMinutesAgo = now()->subHours(2);

            // Refund only money that was really taken: a confirmed Paymob payment for
            // card/mobile-wallet orders, or the wallet debit for app-wallet orders.
            // Unpaid cancelled orders used to be refunded in full, creating balance.
            $orders=Order::where('status','cancelled')->whereIn('type',['current','shipping'])->whereNull('transfer_price_by')->whereIn('payment_type',['online','v_cash','wallet'])->where('updated_at','<=', $twoMinutesAgo)
                ->where(function ($paid) {
                    $paid->where(function ($online) {
                        $online->whereIn('orders.payment_type', ['online', 'v_cash'])->whereExists(fn ($q) => $q->selectRaw('1')->from('payments')
                            ->whereColumn('payments.order_id', 'orders.id')->whereIn(DB::raw('LOWER(TRIM(payments.status))'), ['1', 'true']));
                    })->orWhere(function ($wallet) {
                        $wallet->where('orders.payment_type', 'wallet')->whereExists(fn ($q) => $q->selectRaw('1')->from('wallets')
                            ->whereColumn('wallets.order_id', 'orders.id')->whereColumn('wallets.from_user', 'orders.user_id')->where('wallets.status', 'completed'));
                    });
                })->get();
           foreach($orders as $order){

                (new \App\Http\Controllers\Dashboard\OrderController)->transferCancelledOrderPrice($order->id);
           }
    }
}
