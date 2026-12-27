<?php
namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AppPlaceSearchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['services.maps.server_key' => 'test-server-key', 'services.maps.app_search_daily_limit' => 2]);
    }

    private function google(array $answer, int $status = 200): void { Http::fake(['maps.googleapis.com/*' => Http::response($answer, $status)]); }

    private function place(string $name, array $types = ['route']): array
    {
        return ['formatted_address' => $name, 'types' => $types, 'geometry' => ['location' => ['lat' => 31.04, 'lng' => 31.37]]];
    }

    public function test_it_returns_addresses_in_egypt_with_their_point(): void
    {
        $this->google(['status' => 'OK', 'results' => [$this->place('شارع الجيش، المنصورة'), $this->place('مصر', ['country', 'political'])]]);
        $this->getJson('/api/places/search?q=' . urlencode('شارع الجيش'))->assertOk()
            ->assertExactJson(['status' => 'Success', 'data' => [['description' => 'شارع الجيش، المنصورة', 'lat' => 31.04, 'lng' => 31.37]]]);
        Http::assertSent(fn ($r) => $r['key'] === 'test-server-key' && $r['components'] === 'country:EG' && $r['address'] === 'شارع الجيش');
    }

    public function test_an_unknown_address_gives_an_empty_list(): void
    {
        $this->google(['status' => 'ZERO_RESULTS', 'results' => []]);
        $this->getJson('/api/places/search?q=xxxxxx')->assertOk()->assertJsonPath('data', []);
    }

    public function test_a_short_text_never_reaches_google(): void
    {
        $this->google([]);
        $this->getJson('/api/places/search?q=ab')->assertStatus(422);
        $this->getJson('/api/places/search')->assertStatus(422);
        Http::assertNothingSent();
    }

    public function test_a_refusal_says_unavailable_without_details(): void
    {
        $this->google(['status' => 'REQUEST_DENIED', 'error_message' => 'secret detail']);
        $this->getJson('/api/places/search?q=mansoura')->assertStatus(503)->assertExactJson(['status' => 'Error', 'code' => 'search_unavailable', 'data' => []]);
    }

    public function test_no_key_means_no_request(): void
    {
        config(['services.maps.server_key' => null]);
        $this->google([]);
        $this->getJson('/api/places/search?q=mansoura')->assertStatus(503);
        Http::assertNothingSent();
    }

    public function test_the_daily_limit_stops_requests_to_google(): void
    {
        $this->google(['status' => 'OK', 'results' => [$this->place('المنصورة')]]);
        $this->getJson('/api/places/search?q=mansoura')->assertOk();
        $this->getJson('/api/places/search?q=mansoura')->assertOk();
        $this->getJson('/api/places/search?q=mansoura')->assertStatus(503);
        Http::assertSentCount(2);
    }
}
