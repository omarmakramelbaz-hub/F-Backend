<?php

namespace App\Services\App;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Address search for the customer app through the server's Geocoding key, so the app carries no key. */
class PlaceSearch
{
    /** @return array<int, array{description: string, lat: float, lng: float}>|null null when the search is unavailable */
    public function find(string $query, string $language): ?array
    {
        $key = trim((string) config('services.maps.server_key'));
        if ($key === '' || !$this->withinDailyLimit()) return null;
        try {
            $answer = Http::withOptions(['connect_timeout' => 3])->timeout(6)->get('https://maps.googleapis.com/maps/api/geocode/json', [
                'address' => $query, 'components' => 'country:EG', 'region' => 'eg', 'language' => $language, 'key' => $key,
            ])->json();
        } catch (\Throwable $e) {
            // The message can carry the address and the key.
            Log::warning('Place search unavailable', ['error_class' => get_class($e)]);
            return null;
        }
        $status = is_array($answer) ? ($answer['status'] ?? '') : '';
        if ($status === 'ZERO_RESULTS') return [];
        if ($status !== 'OK') {
            Log::warning('Place search refused', ['status' => $status]);
            return null;
        }

        return collect($answer['results'] ?? [])
            // Google answers with the whole country when it does not know the address.
            ->reject(fn ($place) => in_array('country', $place['types'] ?? [], true) || !isset($place['geometry']['location']['lat'], $place['geometry']['location']['lng']))
            ->take(5)
            ->map(fn ($place) => ['description' => (string) ($place['formatted_address'] ?? ''), 'lat' => (float) $place['geometry']['location']['lat'], 'lng' => (float) $place['geometry']['location']['lng']])
            ->values()->all();
    }

    /** The app's own share of Google's free requests; the days turn over with Google's counter (Pacific time). */
    private function withinDailyLimit(): bool
    {
        $counter = 'app-place-search:' . now('America/Los_Angeles')->toDateString();
        Cache::add($counter, 0, now()->addDays(2));

        return (int) Cache::increment($counter) <= (int) config('services.maps.app_search_daily_limit');
    }
}
