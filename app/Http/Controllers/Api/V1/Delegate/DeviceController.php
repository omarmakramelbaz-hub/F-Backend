<?php

namespace App\Http\Controllers\Api\V1\Delegate;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponses;
use App\Models\User;
use App\Models\UserToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * POST /api/delegate/device: the phone the signed-in partner uses now, so order and chat notices reach it. Login saves it
 * too, but Firebase may give or replace the device's id later.
 */
class DeviceController extends Controller
{
    use ApiResponses;

    private const PARTNERS = ['delegate', 'vendor'];

    public function __invoke(Request $request)
    {
        $token = $request->validate(['fcm_id' => ['required', 'string', 'min:20', 'max:255', 'regex:/^\S+$/D']])['fcm_id'];
        $partner = auth('api')->user();
        if (!$partner || !in_array($partner->account_type, self::PARTNERS, true)) return $this->errorResponse(__('api.not found'), 403);

        DB::transaction(function () use ($partner, $token) {
            // A phone handed to another partner stops getting the previous partner's notices.
            $others = User::whereIn('account_type', self::PARTNERS)->where('id', '!=', $partner->id);
            UserToken::where('token', $token)->whereIn('user_id', (clone $others)->select('id'))->delete();
            (clone $others)->where('fcm_id', $token)->update(['fcm_id' => null]);
            User::whereKey($partner->id)->update(['fcm_id' => $token]);
            $partner->newOrExistingToken($token);
        });
        return $this->successResponse(true, '');
    }
}
