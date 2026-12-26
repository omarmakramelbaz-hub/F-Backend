<?php

namespace App\Http\Controllers\Api\V1\Delegate;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponses;
use App\Models\Order;
use App\Models\Resturant;
use App\Models\User;
use App\Services\Chat\ChatPush;
use Illuminate\Http\Request;

/**
 * POST /api/delegate/chat_notify: tells the other person of a courier's chat that a message arrived. The courier app
 * holds no Firebase key; the server picks the device, and only for people the courier really works with.
 *   - chat "order": the customer of an order assigned to this courier (chat_id DC<order> or VD<order>);
 *   - chat "branch": the account of a branch (receiver_id) that has an order assigned to this courier;
 *   - chat "support": the support team.
 */
class ChatPushController extends Controller
{
    use ApiResponses;

    public function __invoke(Request $request, ChatPush $push)
    {
        $values = $request->validate([
            'chat' => ['required', 'in:order,branch,support'],
            'chat_id' => ['required_if:chat,order', 'nullable', 'string', 'regex:/^(DC|VD)[1-9][0-9]{0,18}$/D'],
            'receiver_id' => ['required_if:chat,branch', 'nullable', 'integer', 'min:1'],
            'message' => ['required', 'string', 'max:1000'],
        ]);
        $courier = auth('api')->user();
        if (!$courier || $courier->account_type !== 'delegate') return $this->errorResponse(__('api.not found'), 403);
        $text = mb_substr(trim($values['message']), 0, 300);
        if ($text === '') return $this->errorResponse(__('api.empty'), 422);

        $receiver = $this->receiver($values, (int) $courier->id);
        if (!$receiver) return $this->errorResponse(__('api.not found'), 404);

        try {
            $push->send($this->devices($values['chat'], $receiver), ['title' => (string) $courier->name, 'text' => $text,
                'data' => $this->data($values, $courier, $receiver)]);
        } catch (\Throwable $error) {
            // The message itself is saved by the app; only its notice failed.
            \Log::warning('Courier chat push unavailable', ['user_id' => (int) $courier->id, 'chat' => $values['chat'], 'error_class' => get_class($error)]);
            return $this->errorResponse(__('api.error in sent '), 502);
        }
        return $this->successResponse(true, '');
    }

    private function receiver(array $values, int $courierId): ?User
    {
        if ($values['chat'] === 'support') return User::where('account_type', 'admin')->first();
        if ($values['chat'] === 'order') {
            $order = Order::query()->whereKey((int) substr($values['chat_id'], 2))->where('delegate_id', $courierId)->first();
            return $order?->user;
        }
        // A reply opened from a support notice names the support account itself.
        $support = User::where('account_type', 'admin')->find((int) $values['receiver_id']);
        if ($support) return $support;
        $branches = Resturant::where('user_id', (int) $values['receiver_id'])->pluck('id');
        $works = $branches->isNotEmpty() && Order::query()->where('delegate_id', $courierId)->whereIn('resturant_id', $branches)->exists();
        return $works ? User::find((int) $values['receiver_id']) : null;
    }

    private function devices(string $chat, User $receiver): array
    {
        if ($chat === 'order') return [$receiver->fcm_id];
        if ($chat === 'support') return [$receiver->device_token];
        // A branch reads its chats in its app and on the dashboard.
        return array_unique([(string) $receiver->fcm_id, (string) $receiver->device_token]);
    }

    /** The same fields the courier app used to send itself, so the receiving app and the dashboard open the chat as before. */
    private function data(array $values, User $courier, User $receiver): array
    {
        $people = ['sender_name' => (string) $courier->name, 'receiver_name' => (string) $receiver->name,
            'sender_device_token' => (string) $courier->fcm_id, 'account_type' => 'delegate'];
        if ($values['chat'] === 'order') {
            return $people + ['notification_type' => '8', 'order_id' => $values['chat_id'], 'receiver_device_token' => (string) $receiver->fcm_id];
        }
        return $people + ['notification_type' => '10', 'msg_type' => '4', 'sender_id' => (string) $courier->id, 'receiver_id' => (string) $receiver->id,
            'receiver_device_token' => (string) ($receiver->fcm_id ?: $receiver->device_token), 'admin_device_token' => (string) $receiver->device_token,
            'click_action' => rtrim((string) config('app.url'), '/').'/admin/chat/?user_id='.$courier->id];
    }
}
