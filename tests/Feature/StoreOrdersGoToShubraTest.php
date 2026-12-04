<?php

namespace Tests\Feature;

use App\Services\Dashboard\FasakhanstaDeliveryOrigin;
use App\Services\Dashboard\WhatsAppOrderWorkflow;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * A WhatsApp (or Meta) order the customer placed for a store is prepared and heard at Shubra: the review list marks
 * the store as delivered by Shubra, and an order reviewed for the store's own account is refused before its price.
 */
class StoreOrdersGoToShubraTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::clearResolvedInstance('db.schema');
        Schema::create('resturants', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->unsignedBigInteger('parent_id')->nullable(); $t->timestamps();
        });
        DB::table('resturants')->insert([
            ['id' => 301, 'name' => 'فرع شبرا', 'parent_id' => null],
            ['id' => 309, 'name' => 'المقطم ستور', 'parent_id' => null],
            ['id' => 310, 'name' => 'زايد ستور', 'parent_id' => 301],
            ['id' => 311, 'name' => 'التجمع ستور', 'parent_id' => 94],
            ['id' => 312, 'name' => 'اسم تاني', 'parent_id' => null],
            ['id' => 337, 'name' => 'مدينة نصر ستور', 'parent_id' => null],
            ['id' => 94, 'name' => 'فرع المنصورة', 'parent_id' => null],
            ['id' => 999, 'name' => 'جديد ستور', 'parent_id' => null],
        ]);
    }

    public function test_which_branches_are_shubra_stores(): void
    {
        $this->assertTrue(FasakhanstaDeliveryOrigin::isShubraStore('f:309'), 'registered store without a parent');
        $this->assertTrue(FasakhanstaDeliveryOrigin::isShubraStore('f:310'), 'registered store under Shubra');
        $this->assertTrue(FasakhanstaDeliveryOrigin::isShubraStore('f:337'), 'its registered name with one space');
        $this->assertFalse(FasakhanstaDeliveryOrigin::isShubraStore('f:311'), 'under another branch');
        $this->assertFalse(FasakhanstaDeliveryOrigin::isShubraStore('f:312'), 'another name than registered');
        foreach (['f:301', 'f:94', 'f:999', 'f:0', 'g:309', 'f:0309', 'f:404'] as $value) {
            $this->assertFalse(FasakhanstaDeliveryOrigin::isShubraStore($value), $value);
        }
    }

    public function test_an_order_reviewed_for_a_store_account_is_refused(): void
    {
        $workflow = (new \ReflectionClass(WhatsAppOrderWorkflow::class))->newInstanceWithoutConstructor();
        $notStore = new \ReflectionMethod(WhatsAppOrderWorkflow::class, 'notStore');
        $notStore->setAccessible(true);

        $notStore->invoke($workflow, ['branch' => 'f:301', 'delivery_origin_branch' => 'f:309']);
        $notStore->invoke($workflow, ['branch' => 'f:94']);
        try {
            $notStore->invoke($workflow, ['branch' => 'f:309']);
            $this->fail('A store account must not receive the order');
        } catch (HttpException $error) {
            $this->assertSame(422, $error->getStatusCode());
            $this->assertStringContainsString('فرع شبرا', $error->getMessage());
        }
    }

    public function test_quote_and_dispatch_check_the_branch_before_pricing(): void
    {
        $source = file_get_contents(app_path('Services/Dashboard/WhatsAppOrderWorkflow.php'));
        $this->assertMatchesRegularExpression('/function quote\(.*?\n.*?\$this->review\(.*?\$this->notStore\(\$v\);/s', $source);
        $this->assertMatchesRegularExpression('/\$this->mutable\(\$row,\$v\); \$this->notStore\(\$v\); abort_unless\(\$row->status===\'READY\'/', $source);
    }
}
