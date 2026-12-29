<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /** Laravel's own steps, with one more: a command started for one hosted restaurant (GO_RESTAURANT) works on it only. */
    protected $bootstrappers = [
        \Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables::class,
        \Illuminate\Foundation\Bootstrap\LoadConfiguration::class,
        \Illuminate\Foundation\Bootstrap\HandleExceptions::class,
        \App\Http\Bootstrap\SelectRestaurant::class,
        \Illuminate\Foundation\Bootstrap\RegisterFacades::class,
        \Illuminate\Foundation\Bootstrap\SetRequestForConsole::class,
        \Illuminate\Foundation\Bootstrap\RegisterProviders::class,
        \Illuminate\Foundation\Bootstrap\BootProviders::class,
    ];

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */

    protected $commands = [
        \App\Console\Commands\CouponWheelCommand::class,
        \App\Console\Commands\ScheduleOrder::class,
        \App\Console\Commands\DelegateNotificationCommand::class,
        \App\Console\Commands\SendPercentageCommand::class,
        \App\Console\Commands\SendVendorBalanceCommand::class,
         \App\Console\Commands\SendDelegateBalanceCommand::class,
         \App\Console\Commands\SendDailyReportCommand::class,
          \App\Console\Commands\SendMinWalletBalnaceCommand::class,
          \App\Console\Commands\OpenCloseResturantCommand::class,
          \App\Console\Commands\SendMonthlyReportCommand::class,
          \App\Console\Commands\SendYearlyReportCommand::class,
          \App\Console\Commands\SendUserMoneybackCommand::class,
          \App\Console\Commands\CancelledShippingOrderCommand::class,
          \App\Console\Commands\SendDailyDelegateReportCommand::class,
          \App\Console\Commands\SendMonthlyDelegateReportCommand::class,
          \App\Console\Commands\SendYearlyDelegateReportCommand::class,
              \App\Console\Commands\ResetOrderNumbers::class,

    ];

    protected function schedule(Schedule $schedule)
    {
        // A restaurant hosted on the main site: what its dashboard needs, and its messages once its owner connected them.
        if (\App\Support\HostedRestaurant::active()) {
            if (app(\App\Services\Clients\ClientSubscription::class)->blocked()) return;
            $schedule->command('order-board:advance')->everyMinute();
            $schedule->command('notify:open_close_resturant')->everyMinute();
            $schedule->command('crm:customers-sync')->everyFiveMinutes();
            $schedule->command('branch-stock:notify-minimum')->everyFiveMinutes();
            if (!app(\App\Services\Clients\ClientChannels::class)->connected()) return;
            $schedule->command('whatsapp:consume-inbox')->everyMinute();
            $schedule->command('meta:process-messages')->everyMinute();
            $schedule->command('crm:whatsapp-process')->everyMinute();
            if (app(\App\Services\Clients\ClientSite::class)->automaticMenu()) $schedule->command('chat-menu:auto-send')->everyMinute();
            $schedule->command('chat-menu:dispatch-orders')->everyMinute();
            $schedule->command('inbox:mark-answered')->everyMinute();
            $schedule->command('whatsapp:check-connection')->everyTenMinutes();
            return;
        }
        // A client whose subscription stopped: only its payments are still settled, nothing is sent to anyone.
        if (app(\App\Services\Clients\ClientSubscription::class)->blocked()) {
            $schedule->command('order-payments:reconcile --apply --limit=5')->everyFiveMinutes()->withoutOverlapping(5);
            return;
        }
        $schedule->command('orders:sync-live-activities')->everyMinute()->withoutOverlapping();
        // The GO apps and their marketplace belong to Fasakhansta's site only.
        $apps = \App\Support\Client::isHome();
        // Fasakhansta's server reads the received WhatsApp messages with its own timer.
        if (!$apps) $schedule->command('whatsapp:consume-inbox')->everyMinute()->withoutOverlapping(5);
        if (!$apps && app(\App\Services\Clients\ClientChannels::class)->connected()) $schedule->command('meta:process-messages')->everyMinute()->withoutOverlapping(5);
        // The central server owns provider dispatch, attendance automation and releases.
        if (config('desktop_dashboard.local')) return;
        // Server load (Hostinger CPU limit): jobs that need no minute precision run every five minutes.
        $schedule->command('crm:customers-sync')->everyFiveMinutes()->withoutOverlapping(5);
        $schedule->command('crm:whatsapp-process')->everyMinute()->withoutOverlapping(5);
        // «منيو فسخانستا» to customers who just wrote text, 2 hours after our last message.
        if (\App\Support\Client::isHome() || app(\App\Services\Clients\ClientSite::class)->automaticMenu())
            $schedule->command('chat-menu:auto-send')->everyMinute()->withoutOverlapping(5);
        // Menu orders go to the branch with no employee once the customer confirms on the page (per-channel switch).
        $schedule->command('chat-menu:dispatch-orders')->everyMinute()->withoutOverlapping(5);
        // A chat answered from any device (dashboard, phone app, Business Suite) stops counting as unread.
        $schedule->command('inbox:mark-answered')->everyMinute()->withoutOverlapping(5);
        // Notice a WhatsApp Cloud API disconnect within minutes: inbox banner + Owner email.
        $schedule->command('whatsapp:check-connection')->everyTenMinutes()->withoutOverlapping(5);
        if (\App\Services\Clients\ClientRegistry::enabled()) $schedule->command('erp-clients:deliver')->everyFiveMinutes()->withoutOverlapping(5);
        if (\App\Services\Clients\ClientRegistry::enabled()) $schedule->command('restaurants:run schedule')->everyMinute()->withoutOverlapping(15)->runInBackground();
        $schedule->command('dashboard-push:dispatch')->everyMinute()->withoutOverlapping(2);
        $schedule->command('order-board:advance')->everyMinute()->withoutOverlapping(5);
        $schedule->command('order-payments:reconcile --apply --limit=5')->everyFiveMinutes()->withoutOverlapping(5);
        $schedule->command('orders:retry-live-activities')->everyFiveMinutes()->withoutOverlapping(5);
        // Continue quotation waves and retry notices even while clients are closed.
        // The command checks schema/readiness before touching marketplace tables.
        if ($apps) $schedule->command('go-services:dispatch')->everyMinute()->withoutOverlapping();
        if ($apps) $schedule->command('go-stores:prune-signup-uploads')->hourly()->withoutOverlapping();
        $schedule->command('branch-stock:notify-minimum')->everyFiveMinutes()->withoutOverlapping(20);

        // The September 2026 menu, store-price and delivery-rate releases are applied on the live server, so their
        // one-time commands (menu:align-stores-to-zayed-20260923, delivery:apply-store-rates-20260923,
        // menu:apply-approved-20260923) are no longer scheduled. They stay available to run by hand.
        // Check every minute so the home screen can switch to the winner state
        // as soon as an ended competition becomes eligible for the draw.
        if ($apps) $schedule->command('notify:coupon')->everyFiveMinutes(); // expired coupons by date
        $schedule->command('notify:schedule')->daily();
        $schedule->command('notify:delete')->daily();
        // Completed orders' commission transfers: every 5 minutes (it walks the same unsettled orders each run).
        if ($apps) $schedule->command('notify:percentage')->everyFiveMinutes()->withoutOverlapping(10);
        if ($apps) $schedule->command('notify:vendor_balance')->daily();
        if ($apps) $schedule->command('notify:delegate_balance')->daily();
        $schedule->command('notify:resturantreportclosed')->everyMinute();
        if ($apps) $schedule->command('notify:min_wallet_balance')->daily();
        $schedule->command('notify:open_close_resturant')->everyMinute();
        $schedule->command('meta:process-comment-replies --once --budget=30 --limit=4')->everyMinute()->withoutOverlapping(2);
        $schedule->command('notify:resturantreportmonthly')->monthlyOn(1); // Runs on the 1st of every month at midnight
        $schedule->command('reports:resturantreportyearly')->yearlyOn(1); // Runs on January 1st at midnight
        // Cancelled orders' refunds wait two hours anyway: every 5 minutes.
        if ($apps) $schedule->command('notify:moneyback')->everyFiveMinutes()->withoutOverlapping(10);
        if ($apps) $schedule->command('notify:cancelledOrder')->everyMinute();
        if ($apps) $schedule->command('notify:delegatedailyreport')->daily();
        if ($apps) $schedule->command('notify:delegatemonthlyreport')->daily();
        if ($apps) $schedule->command('notify:delegateyearlyreport')->daily();

        // $schedule->command('inspire')->hourly();
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
