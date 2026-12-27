<?php

namespace App\Http\Controllers\Clients;

use App\Http\Controllers\Controller;
use App\Services\Clients\ClientSubscription;
use App\Support\Client;
use Illuminate\Http\Request;

/** On a client's own copy: takes the subscription the main dashboard sends. */
class ClientStateController extends Controller
{
    public function __invoke(Request $request, ClientSubscription $subscription)
    {
        abort_if(Client::isHome(), 404);
        abort_if(strlen($request->getContent()) > 2000, 413);
        return response()->json($subscription->receive($request->getContent(), (string) $request->header(ClientSubscription::SIGNATURE, '')))
            ->header('Cache-Control', 'no-store');
    }
}
