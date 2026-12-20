<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Dashboard\PhoneDelivery;
use App\Services\Dashboard\TakeawayAccess;
use App\Services\Dashboard\TakeawayCatalog;
use App\Services\Dashboard\WhatsAppOrderWorkflow;
use App\Services\Dashboard\WhatsAppReplyService;
use App\Services\Site\ChatMenu;
use App\Support\SoldPortion;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** A customer who wants half a kilo gets half a kilo: the half is the weight, never a choice with a weight of its own. */
class WhatsAppHalfKiloTest extends TestCase
{
    private const FISH = ['id'=>7, 'name'=>'فسيخ نبروه', 'price'=>'450.00', 'available'=>true, 'image_url'=>'', 'category_id'=>null, 'quantity_mode'=>'weight', 'options'=>[
        ['id'=>'f:0:extra_clear', 'label'=>'مخلي', 'price'=>'750.00', 'feature_id'=>0, 'product_clean'=>'extra_clear'],
        ['id'=>'f:1:base', 'label'=>'نصف', 'price'=>'225.00', 'feature_id'=>1, 'product_clean'=>''],
        ['id'=>'f:1:extra_clear', 'label'=>'نصف / مخلي', 'price'=>'375.00', 'feature_id'=>1, 'product_clean'=>'extra_clear'],
        ['id'=>'f:2:base', 'label'=>'ربع', 'price'=>'112.50', 'feature_id'=>2, 'product_clean'=>''],
    ]];

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'sqlite', 'database.connections.sqlite.database'=>':memory:']);
        DB::purge('sqlite');
        Schema::create('product_features', function (Blueprint $t) {$t->id(); $t->unsignedBigInteger('product_id'); $t->string('name');});
        DB::table('product_features')->insert([['id'=>1,'product_id'=>7,'name'=>'half'],['id'=>2,'product_id'=>7,'name'=>'quarter'],['id'=>3,'product_id'=>7,'name'=>'large']]);
    }

    private function option(string $quantity, string $text, ?string $hint = null)
    {
        $method = new \ReflectionMethod(WhatsAppOrderWorkflow::class, 'catalogOption'); $method->setAccessible(true);
        $item = ['name'=>'فسيخ نبروه', 'quantity'=>$quantity, 'quantity_mode'=>'weight', 'option_hint'=>$hint];
        return $method->invoke(app(WhatsAppOrderWorkflow::class), $item, [$item], [$text], SoldPortion::withoutChoices([self::FISH])[0]);
    }

    public function test_a_written_weight_is_never_also_a_half_or_quarter_choice(): void
    {
        foreach ([['0.5','نصف كيلو فسيخ نبروه'],['1.5','كيلو ونصف فسيخ نبروه'],['1.25','كيلو وربع فسيخ نبروه'],['2.5','2 كيلو ونصف فسيخ نبروه']] as [$quantity, $text]) {
            $this->assertSame('', $this->option($quantity, $text), $text);
        }
        $this->assertSame('f:0:extra_clear', $this->option('0.5', 'نصف كيلو فسيخ نبروه مخلي', 'مخلي'));
    }

    public function test_packed_products_and_counted_pieces_keep_their_half(): void
    {
        $half = self::FISH['options'][1];
        $this->assertSame(0.5, SoldPortion::kilos(self::FISH, $half));
        $this->assertNull(SoldPortion::kilos(['name'=>'وجبة فسيخ', 'quantity_mode'=>'weight'], $half));
        $this->assertNull(SoldPortion::kilos(['name'=>'فسيخ', 'quantity_mode'=>'piece'], $half));
    }

    public function test_an_older_half_line_becomes_its_weight_once(): void
    {
        $line = ['product_id'=>7, 'quantity'=>'1', 'quantity_mode'=>'weight', 'option_id'=>'f:1:extra_clear', 'option_hint'=>'نصف / مخلي', 'name'=>'فسيخ نبروه'];
        $weight = SoldPortion::asWeight($line);
        $this->assertSame(['0.5', 'f:0:extra_clear', 'مخلي'], [$weight['quantity'], $weight['option_id'], $weight['option_hint']]);
        $this->assertSame($weight, SoldPortion::asWeight($weight));
        DB::statement('create table resturant_products (id integer, product_name text)');
        DB::table('resturant_products')->insert([['id'=>7, 'product_name'=>'فسيخ نبروه'], ['id'=>8, 'product_name'=>'عرض فوزي']]);
        $piece = ['product_id'=>7, 'quantity'=>'1', 'quantity_mode'=>'piece', 'option_id'=>'f:1:base'];
        $this->assertSame(['0.5', 'weight', ''], [SoldPortion::asWeight($piece)['quantity'], SoldPortion::asWeight($piece)['quantity_mode'], SoldPortion::asWeight($piece)['option_id']]);
        $offer = ['product_id'=>8] + $piece;
        $this->assertSame($offer, SoldPortion::asWeight($offer));
        $large = ['option_id'=>'f:3:base', 'quantity'=>'1', 'quantity_mode'=>'weight'];
        $this->assertSame($large, SoldPortion::asWeight($large));
    }

    private function submit(array $items): array
    {
        $catalog = \Mockery::mock(TakeawayCatalog::class); $catalog->shouldReceive('listing')->andReturn(['items'=>[self::FISH]]); app()->instance(TakeawayCatalog::class, $catalog);
        $delivery = \Mockery::mock(PhoneDelivery::class); $delivery->shouldReceive('quote')->andReturn(['delivery'=>['delivery_fee'=>'20', 'distance_km'=>3]]); app()->instance(PhoneDelivery::class, $delivery);
        $text = null; $reply = \Mockery::mock(WhatsAppReplyService::class); $reply->shouldReceive('state')->andReturn(['can_reply'=>true, 'latest_inbound_id'=>1]);
        $reply->shouldReceive('send')->andReturnUsing(function ($actor, $id, $message) use (&$text) { $text = $message['text']; return ['success'=>true]; }); app()->instance(WhatsAppReplyService::class, $reply);
        foreach (['chat_menu_links', 'users', 'resturants', 'resturant_vendors'] as $table) Schema::dropIfExists($table);
        Schema::create('users', function (Blueprint $t) {$t->id(); $t->string('name')->nullable(); $t->string('account_type'); $t->unsignedBigInteger('owner_resturant_id')->nullable(); $t->timestamps();});
        Schema::create('resturants', function (Blueprint $t) {$t->id(); $t->string('name'); $t->string('address')->nullable(); $t->string('status'); $t->unsignedBigInteger('user_id'); $t->timestamps();});
        DB::table('users')->insert(['id'=>10, 'name'=>'موظف', 'account_type'=>'vendor']);
        DB::table('resturants')->insert(['id'=>100, 'name'=>'نبروه', 'status'=>'opened', 'user_id'=>10]);
        $access = \Mockery::mock(TakeawayAccess::class); $access->shouldReceive('branch')->andReturn([]); app()->instance(TakeawayAccess::class, $access);
        Schema::create('chat_menu_links', function (Blueprint $t) {$t->id(); $t->string('channel'); $t->unsignedBigInteger('conversation_id'); $t->unsignedBigInteger('actor_id'); $t->text('summary')->nullable(); $t->timestamp('submitted_at')->nullable(); $t->timestamp('expires_at'); $t->timestamps();});
        DB::table('chat_menu_links')->insert(['id'=>1, 'channel'=>'whatsapp', 'conversation_id'=>5, 'actor_id'=>10, 'expires_at'=>now()->addHour()]);
        $menu = app(ChatMenu::class);
        $menu->submit(DB::table('chat_menu_links')->first(), Request::create('/', 'POST', ['branch'=>100, 'customer_name'=>'عميل تجربة', 'customer_phone'=>'01012345678',
            'address'=>'شارع التجربة 1', 'area'=>'نبروه', 'latitude'=>31.1, 'longitude'=>31.3, 'items'=>$items]));
        return [$text, $menu->storedOrder(DB::table('chat_menu_links')->first())];
    }

    public function test_a_chosen_half_is_sent_as_half_a_kilo_at_the_half_price(): void
    {
        [$text, $order] = $this->submit([['product_id'=>7, 'option_id'=>'f:1:base', 'quantity'=>'1']]);
        $this->assertStringContainsString('فسيخ نبروه | الكمية: 0.5 كيلو', $text);
        $this->assertStringNotContainsString('الاختيار', $text);
        $this->assertSame(['0.5', 'weight', null, '225'], [$order['items'][0]['quantity'], $order['items'][0]['quantity_mode'], $order['items'][0]['option_id'], $order['total']]);
    }

    public function test_the_half_keeps_its_preparation_and_joins_the_same_product(): void
    {
        [$text, $order] = $this->submit([['product_id'=>7, 'option_id'=>'f:1:extra_clear', 'quantity'=>'2'], ['product_id'=>7, 'option_id'=>'f:0:extra_clear', 'quantity'=>'0.5']]);
        $this->assertCount(1, $order['items']);
        $this->assertSame(['1.5', 'f:0:extra_clear', '1125'], [$order['items'][0]['quantity'], $order['items'][0]['option_id'], $order['total']]);
        $this->assertStringContainsString('الكمية: 1.5 كيلو | الاختيار: مخلي', $text);
    }

    public function test_half_of_a_half_is_refused(): void
    {
        try { $this->submit([['product_id'=>7, 'option_id'=>'f:1:base', 'quantity'=>'0.5']]); $this->fail('Half of a half was accepted.'); }
        catch (HttpException $error) { $this->assertSame(422, $error->getStatusCode()); }
    }
}
