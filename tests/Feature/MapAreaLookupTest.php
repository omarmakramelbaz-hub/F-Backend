<?php
namespace Tests\Feature;

use App\Http\Controllers\Api\V1\Vendor\ResturantController;
use App\Models\Area;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MapAreaLookupTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropIfExists('areas');
        Schema::create('areas', function (Blueprint $t) { $t->id(); $t->string('title_ar')->nullable(); $t->string('title_en')->nullable(); $t->unsignedBigInteger('parent_id')->nullable(); $t->timestamps(); });
        DB::table('areas')->insert([['id' => 1, 'title_ar' => 'القاهرة', 'title_en' => 'Cairo'], ['id' => 2, 'title_ar' => 'المنصورة', 'title_en' => 'Mansoura']]);
        config(['services.maps.server_key' => 'test-server-key']);
    }

    protected function tearDown(): void { Schema::dropIfExists('areas'); parent::tearDown(); }

    private function google(array $answer, int $status = 200): void { Http::fake(['maps.googleapis.com/*' => Http::response($answer, $status)]); }

    private function city(string $name): array
    {
        return ['status' => 'OK', 'results' => [['address_components' => [['long_name' => $name, 'types' => ['locality', 'political']]]]]];
    }

    public function test_the_city_gives_its_area_with_the_key_of_the_settings(): void
    {
        $this->google($this->city('مدينة المنصورة'));
        $this->assertSame(2, Area::ofPoint(31.04, 31.37)->id);
        Http::assertSent(fn ($request) => $request['key'] === 'test-server-key' && $request['latlng'] === '31.04,31.37');
    }

    /** An empty name used to match every area, so the first one was saved. */
    public function test_an_unknown_city_gives_no_area(): void
    {
        $this->google(['status' => 'REQUEST_DENIED', 'results' => []]);
        $this->assertNull(Area::ofPoint(31.04, 31.37));
        $this->google($this->city('مدينة'));
        $this->assertNull(Area::ofPoint(31.04, 31.37));
    }

    public function test_a_google_failure_does_not_break_the_request(): void
    {
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('offline'));
        $this->assertNull(getCityName(31.04, 31.37));
    }

    public function test_nothing_is_sent_without_a_key(): void
    {
        config(['services.maps.server_key' => null]);
        Http::fake();
        $this->assertNull(Area::ofPoint(31.04, 31.37));
        Http::assertNothingSent();
    }

    public function test_the_server_code_holds_no_google_key(): void
    {
        foreach (['app', 'config'] as $folder) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($folder), \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() !== 'php') continue;
                $this->assertDoesNotMatchRegularExpression('/AIza[0-9A-Za-z_-]{30}/', file_get_contents($file->getPathname()), $file->getPathname());
            }
        }
    }

    /** @dataProvider branchCities */
    public function test_moving_a_branch_keeps_its_area_when_the_city_is_unknown(string $city, int $area, int $areas): void
    {
        $this->google($city === '' ? ['status' => 'ZERO_RESULTS', 'results' => []] : $this->city($city));
        foreach (['resturant_areas', 'resturants', 'users'] as $table) Schema::dropIfExists($table);
        try {
            Schema::create('resturants', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('area_id')->nullable(); foreach (['country_name', 'city_name', 'address', 'lat', 'lng'] as $c) $t->string($c)->nullable(); $t->timestamps(); });
            Schema::create('resturant_areas', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('resturant_id'); $t->unsignedBigInteger('area_id')->nullable(); $t->timestamps(); });
            DB::table('resturants')->insert(['id' => 9, 'user_id' => 5, 'area_id' => 2]);
            DB::table('resturant_areas')->insert(['resturant_id' => 9, 'area_id' => 2]);
            $controller = new class extends ResturantController {
                public function __construct() {}
            };
            $branch = \App\Models\Resturant::withoutGlobalScopes()->findOrFail(9);
            try { $controller->updateResturantLocation(\Illuminate\Http\Request::create('/', 'POST', ['lat' => 31.04, 'lng' => 31.37]), $branch); } catch (\Illuminate\Database\QueryException $e) { /* the reply reads tables this test does not need */ }
            $this->assertSame($area, (int) DB::table('resturants')->value('area_id'));
            $this->assertSame($areas, DB::table('areas')->count());
        } finally {
            foreach (['resturant_areas', 'resturants', 'users'] as $table) Schema::dropIfExists($table);
        }
    }

    public function branchCities(): array { return ['unknown' => ['', 2, 2], 'known' => ['القاهرة', 1, 2], 'new' => ['طنطا', 3, 3]]; }
}
