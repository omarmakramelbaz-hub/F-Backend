<?php
namespace App\Notifications;

use App\Http\Traits\FcmFirebase;
use Illuminate\Notifications\Notification;

/** Tells the owner that an unknown device waits for his approval to open the dashboard. */
class DashboardDeviceNotice extends Notification
{
    use FcmFirebase;

    public function __construct(private string $account, private string $device) {}

    public function via($notifiable) { return ['database']; }

    public function toDatabase($notifiable)
    {
        $body = ['title'=>'جهاز جديد بيطلب يفتح الداشبورد', 'text'=>$this->device.' — حساب '.$this->account.'. وافق أو ارفض من صفحة أجهزة الدخول.',
            'url'=>'/admin/dashboard-devices', 'created_at'=>now(),
            'data'=>['notification_type'=>'dashboard_device', 'account_type'=>$notifiable->account_type, 'notification_sound'=>'long']];
        if ($notifiable->my_tokens) $this->sendFcmNotification($notifiable->my_tokens, $body);
        return $body;
    }
}
