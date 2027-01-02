<?php

namespace Tests\Feature;

use App\Models\Resturant;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema, Storage};
use Tests\TestCase;

class MenuOffersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('o', 32)), 'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array']);
        DB::purge('sqlite'); Schema::clearResolvedInstance('db.schema'); Storage::fake('products');
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('name')->nullable(); });
        Schema::create('categories', function (Blueprint $t) { $t->id(); $t->integer('added_by'); $t->integer('parent_id')->nullable(); $t->string('name_ar'); $t->string('name_en'); $t->string('status'); $t->integer('order'); $t->timestamps(); });
        Schema::create('products', function (Blueprint $t) { $t->id(); $t->integer('added_by'); $t->integer('category_id'); $t->integer('subcategory_id')->nullable(); $t->string('name_ar'); $t->string('name_en')->nullable(); $t->string('status'); $t->integer('has_clean')->default(0); $t->timestamps(); });
        Schema::create('product_features', function (Blueprint $t) { $t->id(); $t->integer('product_id'); $t->string('name'); });
        Schema::create('resturants', function (Blueprint $t) { $t->id(); $t->integer('user_id')->nullable(); $t->string('name'); $t->timestamps(); });
        Schema::create('resturant_products', function (Blueprint $t) { $t->id(); $t->integer('added_by'); $t->integer('resturant_id'); $t->integer('product_id')->nullable(); $t->text('price')->nullable(); $t->string('product_name'); $t->text('product_description')->nullable(); $t->decimal('product_price', 8, 2); $t->integer('category_id')->nullable(); $t->string('status'); $t->string('highest_rated')->default('no'); $t->timestamps(); });
        Schema::create('stock_ingredients', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('unit'); });
        Schema::create('branch_stock_recipes', function (Blueprint $t) { $t->id(); $t->string('branch'); $t->integer('product_id'); $t->string('unit'); $t->integer('revision'); $t->text('variants'); $t->integer('updated_by'); $t->timestamps(); });
        Schema::create('media', function (Blueprint $t) { $t->id(); $t->morphs('model'); $t->uuid('uuid')->nullable(); foreach (['collection_name', 'name', 'file_name', 'mime_type', 'disk', 'conversions_disk'] as $c) $t->string($c)->nullable(); $t->integer('size'); foreach (['manipulations', 'custom_properties', 'generated_conversions', 'responsive_images'] as $c) $t->text($c); $t->integer('order_column')->nullable(); $t->timestamps(); });
        $row = fn ($id, $name, $order) => ['id' => $id, 'added_by' => 1, 'name_ar' => $name, 'name_en' => $name, 'status' => 'show', 'order' => $order];
        DB::table('categories')->insert([$row(1, 'الفسيخ', 10), $row(4, 'معلبات', 13)]);
        DB::table('stock_ingredients')->insert([['id' => 1, 'name' => 'فسيخ كيلو 4 سمكات', 'unit' => 'kg'], ['id' => 2, 'name' => 'فسيخ كيلو 3 سمكات', 'unit' => 'kg'], ['id' => 3, 'name' => 'فسيخ كيلو سمكتين', 'unit' => 'kg']]);
        DB::table('products')->insert([['id' => 7, 'added_by' => 1, 'category_id' => 4, 'name_ar' => 'علبة', 'status' => 'show']]);
        foreach ([48, 49, 50] as $id) DB::table('products')->insert(['id' => $id, 'added_by' => 1, 'category_id' => 1, 'name_ar' => 'فسيخ', 'status' => 'show']);
        foreach ([363, 94] as $branch) {
            DB::table('resturants')->insert(['id' => $branch, 'name' => 'Branch']);
            foreach ([7 => 4, 48 => 1, 49 => 1, 50 => 1] as $product => $category) DB::table('resturant_products')->insert(['added_by' => $branch, 'resturant_id' => $branch, 'product_id' => $product,
                'price' => '{"extra_combo":null,"extra_large":null,"extra_medium":null,"extra_clean":"20","extra_clear":"50","extra_vacuim":"0"}', 'product_name' => 'item '.$product, 'product_price' => 400, 'category_id' => $category, 'status' => 'show']);
        }
    }

    private function sections(int $branch): array { return array_map('intval', array_keys(Resturant::withoutGlobalScopes()->find($branch)->resturant_category_products()->all())); }

    public function test_offers_open_the_menu_of_their_branches_and_take_a_kilo_of_their_own_size(): void
    {
        $this->assertSame([1, 4], $this->sections(363));
        $add = require __DIR__.'/../../database/menu/offers-20270102/add.php';
        $result = $add([363]); $offers = $result['category'];
        $this->assertSame($result, $add([363]));
        $rows = DB::table('resturant_products')->where('category_id', $offers)->orderBy('id')->get();
        $this->assertSame([200.0, 300.0, 350.0], $rows->map(fn ($r) => (float) $r->product_price)->all());
        $this->assertSame([363], $rows->pluck('added_by')->unique()->map(fn ($v) => (int) $v)->all());
        foreach ($rows as $i => $row) {
            $recipe = DB::table('branch_stock_recipes')->where('branch', 'f:363')->where('product_id', $row->id)->first();
            $part = json_decode($recipe->variants, true)['0'][0];
            $this->assertSame(['piece', $i + 1, 1000000], [$recipe->unit, $part['ingredient_id'], $part['quantity_units']]);
        }
        $this->assertSame(3, DB::table('media')->count());
        foreach (DB::table('media')->get() as $media) Storage::disk('products')->assertExists($media->id.'/'.$media->file_name);
        $this->assertSame([(int) $offers, 4, 1], $this->sections(363));
        // A branch without offers keeps its own order (by item).
        $this->assertSame([4, 1], $this->sections(94));
    }

    public function test_a_missing_size_adds_nothing(): void
    {
        DB::table('resturant_products')->where('resturant_id', 94)->where('product_id', 48)->delete();
        try { (require __DIR__.'/../../database/menu/offers-20270102/add.php')([363, 94]); $this->fail('Expected a stop'); } catch (\RuntimeException $e) { $this->assertStringContainsString('94', $e->getMessage()); }
        $this->assertSame([2, 0], [DB::table('categories')->count(), DB::table('branch_stock_recipes')->count()]);
    }
}
