<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Clients\HostedRestaurants;
use App\Services\Dashboard\OperatingDay;
use App\Services\DesktopSync\DesktopSyncDevices;
use App\Services\DesktopSync\DesktopSyncOperations;
use App\Services\DesktopSync\DesktopSyncState;
use App\Support\HostedRestaurant;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** The GO ERP desktop app: set a device up once, then send its operations and fetch updates every 30 seconds. */
class DesktopSyncController extends Controller
{
    public function enroll(Request $request, DesktopSyncDevices $devices)
    {
        $values = $request->validate([
            'login' => 'required|string|max:120', 'password' => 'required|string|max:200',
            'device_name' => 'nullable|string|max:100', 'branches' => 'nullable|array|max:200',
            'branches.*' => ['string', 'regex:/^(f|gs):[1-9][0-9]{0,18}$/D'],
        ]);
        $enroll = fn (DesktopSyncDevices $devices) => $devices->enroll($values['login'], $values['password'],
            $values['device_name'] ?? '', $values['branches'] ?? null);
        try {
            $result = $enroll($devices);
            // Set up through the restaurant's own domain: the same key works on the main address too.
            if (HostedRestaurant::active() && isset($result['token'])) $result['token'] = HostedRestaurant::code().'.'.$result['token'];
        } catch (HttpException $error) {
            // Not an account of ours: one of a restaurant whose dashboard opens from this same site.
            $account = $error->getStatusCode() === 401 ? app(HostedRestaurants::class)->find($values['login'], $values['password']) : null;
            if ($account === null) throw $error;
            $result = HostedRestaurant::within($account[0], fn () => $enroll(app(DesktopSyncDevices::class)));
            // The key names the restaurant, so everything the device sends later reaches it (HostedRestaurant::fromRequest).
            if (isset($result['token'])) $result['token'] = $account[0].'.'.$result['token'];
        }
        return response()->json($result)->header('Cache-Control', 'no-store');
    }

    /**
     * The device stops its setup (the app first sends everything it recorded): its key no longer works, and the app
     * can be set up again, with any account.
     */
    public function release(Request $request, DesktopSyncDevices $devices)
    {
        $device = $devices->authenticate($request->header('X-GO-ERP-Device'), $request->bearerToken());
        $devices->release($device);
        return response()->json(['released' => true])->header('Cache-Control', 'no-store');
    }

    public function sync(Request $request, DesktopSyncDevices $devices, DesktopSyncOperations $operations, DesktopSyncState $state)
    {
        $device = $devices->authenticate($request->header('X-GO-ERP-Device'), $request->bearerToken());
        $values = $request->validate([
            'operations' => 'nullable|array|max:50', 'want_users' => 'nullable|boolean', 'users_hash' => 'nullable|string|max:64',
            'want_catalogs' => 'nullable|boolean', 'catalog_hashes' => 'nullable|array|max:200',
            'catalog_hashes.*' => 'nullable|string|max:64',
            'want_service' => 'nullable|boolean', 'service_hashes' => 'nullable|array|max:200', 'service_hashes.*' => 'nullable|string|max:64',
            'want_customers' => 'nullable|boolean', 'customers_cursor' => 'nullable|string|max:40',
            'want_running' => 'nullable|boolean', 'running_hashes' => 'nullable|array|max:200', 'running_hashes.*' => 'nullable|string|max:64',
        ]);
        $response = ['server_time' => now('UTC')->toIso8601String(), 'operating_day' => OperatingDay::metadata(),
            'restaurant' => \App\Support\ReceiptBranding::device(),
            'kinds' => DesktopSyncOperations::KINDS, 'results' => $operations->apply($device, $values['operations'] ?? [])];
        if (($values['want_users'] ?? false) || ($values['want_catalogs'] ?? false)) {
            $users = $state->users($device);
            $hash = hash('sha256', json_encode($users, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            if ($values['want_users'] ?? false) {
                $response['users_hash'] = $hash;
                if (($values['users_hash'] ?? null) !== $hash) $response['users'] = $users;
            }
            if ($values['want_catalogs'] ?? false) $response['branches'] = $state->catalogs($device, $values['catalog_hashes'] ?? [], $users);
        }
        // Open dine-in and delivery orders and the tables, every sync: what the device collects payment for offline.
        // A device that just sent operations gets them built after its own operations, never a copy shared from before.
        $fresh = ! empty($values['operations']);
        if ($values['want_service'] ?? false) $response['service'] = $state->service($device, $values['service_hashes'] ?? [], $users ?? [], $fresh);
        // The open shift's figures as its closing would report them: a closing made offline prints the same report.
        if ($values['want_running'] ?? false) $response['running'] = $state->running($device, $values['running_hashes'] ?? [], $users ?? [], $fresh);
        // Saved delivery customers changed since the device's copy: new delivery orders offline find returning customers.
        if ($values['want_customers'] ?? false) $response['customers'] = $state->customers($device, $values['customers_cursor'] ?? null);
        return response()->json($response)->header('Cache-Control', 'no-store');
    }
}
