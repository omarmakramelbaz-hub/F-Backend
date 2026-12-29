<?php

namespace App\Services\Dashboard;

use App\Support\Client;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Where an order goes: from the branch that prepares it to the customer's pin, and how far that is. Only an order the
 * account may open is answered, and nothing is guessed: an address without a pin has no point on the map.
 */
class OrderRouteMap
{
    /** Orders of the app orders board that go from a branch to an address. */
    public const BOARD_SOURCES = ['legacy', 'store', 'website'];

    public function board(string $source, int $id, $actor, bool $road = false): array
    {
        abort_unless(in_array($source, self::BOARD_SOURCES, true), 404);
        $row = app(OrderBoardService::class)->scopedRow($source, $id, $actor);
        if ($source === 'website') {
            return $this->ticket((string) $row->branch, json_decode($row->delivery_snapshot ?? 'null', true) ?: [], (string) ($row->address ?? ''), $road) + ['delivery_fee' => self::cents($row->delivery_cents ?? null)];
        }
        if ($source === 'store') {
            $snapshot = json_decode($row->snapshot ?? '{}', true) ?: [];
            abort_if(($row->fulfillment ?? '') === 'pickup', 404, 'الطلب ده استلام من المتجر.');
            $address = $snapshot['address'] ?? [];
            return $this->answer($this->storePoint((int) $row->store_id, (string) ($snapshot['store_name'] ?? 'المتجر')),
                self::point($address['lat'] ?? null, $address['lng'] ?? null), (string) ($address['address'] ?? ''), null, $road) + ['delivery_fee' => self::cents($row->delivery_cents ?? null)];
        }
        if (($row->type ?? '') === 'shipping') {
            $shipping = DB::table('shippings')->where('order_id', $id)->first();
            $from = self::point($shipping->from_lat ?? null, $shipping->from_lng ?? null);
            return $this->answer($from ? $from + ['name' => 'مكان الاستلام'] : null, self::point($shipping->to_lat ?? null, $shipping->to_lng ?? null),
                (string) ($shipping->to_address ?? ''), null, $road);
        }
        $address = !empty($row->user_address_id) ? DB::table('user_address')->where('id', $row->user_address_id)->first() : null;
        return $this->fromBranch('f:'.(int) ($row->resturant_id ?? 0), self::point($address->lat ?? null, $address->lng ?? null),
            (string) ($address->address ?? $address->street_name ?? ''), null, $road)
            + ['delivery_fee' => number_format((float) ($row->delivery_price ?? 0), 2, '.', '')];
    }

    public function phone(int $id, $actor, bool $road = false): array
    {
        $ticket = app(PosServiceTicket::class)->show('phone', $id, $actor)['ticket'];
        return $this->ticket((string) $ticket['branch']['value'], $ticket['delivery_location'] ?? [], (string) $ticket['address'], $road) + ['delivery_fee' => $ticket['delivery_fee']];
    }

    /** A delivery or website order keeps the pin it was priced from, and the point the fee was counted from. */
    private function ticket(string $branch, array $location, string $address, bool $road): array
    {
        $priced = self::point($location['branch_latitude'] ?? null, $location['branch_longitude'] ?? null);
        if ($priced) $priced['name'] = (string) ($location['delivery_origin']['name'] ?? $this->branchPoint((string) ($location['delivery_origin_branch'] ?? $branch))['name'] ?? '');
        return $this->fromBranch($branch, self::point($location['latitude'] ?? null, $location['longitude'] ?? null), $address, $priced, $road);
    }

    /** Shubra prepares its online stores' orders: the courier leaves from there, while the fee is counted from the store. */
    private function fromBranch(string $ordered, ?array $customer, string $address, ?array $priced, bool $road): array
    {
        $priced ??= $this->branchPoint($ordered);
        $from = FasakhanstaStoreFulfillment::branch($ordered);
        return $this->answer($this->branchPoint($from) ?? $priced, $customer, $address, $priced, $road);
    }

    private function answer(?array $branch, ?array $customer, string $address, ?array $priced, bool $road): array
    {
        $result = ['success' => true, 'branch' => $branch, 'customer' => $customer, 'address' => $address, 'direct_km' => null,
            'priced' => null, 'road_available' => false, 'road_km' => null, 'path' => null, 'tile_url' => (string) config('services.maps.tile_url')];
        if (!$branch || !$customer) return $result;
        $km = static fn (array $from) => round(BranchDeliveryTariff::distance($from['latitude'], $from['longitude'], $customer['latitude'], $customer['longitude']) / 1000, 1);
        $result['direct_km'] = $km($branch);
        if ($priced && BranchDeliveryTariff::distance($priced['latitude'], $priced['longitude'], $branch['latitude'], $branch['longitude']) > 200)
            $result['priced'] = ['name' => $priced['name'] ?? '', 'km' => $km($priced)];
        $maps = app(PhoneMapProvider::class);
        $result['road_available'] = $maps->routesEnabled();
        if ($road && $result['road_available']) {
            $found = $maps->road($branch, $customer['latitude'], $customer['longitude']);
            $result['road_km'] = round($found['meters'] / 1000, 1);
            $result['path'] = $found['path'];
        }
        return $result;
    }

    private function branchPoint(string $value): ?array
    {
        if (!preg_match('/\A(f|gs):([1-9][0-9]{0,18})\z/', $value, $match)) return null;
        if ($match[1] === 'gs') return $this->storePoint((int) $match[2], 'المتجر');
        $row = DB::table('resturants')->where('id', (int) $match[2])->first();
        $point = self::point($row->lat ?? null, $row->lng ?? null);
        return $point ? $point + ['name' => (string) ($row->name ?? Client::name('ar'))] : null;
    }

    /** A GO store's pin is on its owner's application. */
    private function storePoint(int $owner, string $name): ?array
    {
        $application = Schema::hasTable('pending_vendors') && Schema::hasColumn('users', 'pending_vendor_id')
            ? DB::table('pending_vendors')->where('id', DB::table('users')->where('id', $owner)->value('pending_vendor_id'))->first() : null;
        $point = self::point($application->lat ?? null, $application->lng ?? null);
        return $point ? $point + ['name' => $name] : null;
    }

    private static function cents($value): ?string
    {
        return is_numeric($value) ? \App\Services\GoServices\Money::decimal((int) $value) : null;
    }

    private static function point($latitude, $longitude): ?array
    {
        if (!is_numeric($latitude) || !is_numeric($longitude)) return null;
        [$latitude, $longitude] = [(float) $latitude, (float) $longitude];
        return abs($latitude) <= 90 && abs($longitude) <= 180 && ($latitude !== 0.0 || $longitude !== 0.0)
            ? ['latitude' => $latitude, 'longitude' => $longitude] : null;
    }
}
