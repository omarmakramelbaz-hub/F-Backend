<?php

namespace Tests\Feature;

use App\Models\TraderAccount;
use App\Models\User;
use App\Services\Trader\TraderBooks;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/** A trader's account on the main dashboard: his own books, his partners, and what the main owner can see of them. */
class TraderAccountsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('d', 32)), 'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array', 'session.driver' => 'array', 'client.code' => 'fasakhansta']);
        DB::purge('sqlite'); Schema::clearResolvedInstance('db.schema');
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email')->nullable(); $t->string('mobile')->nullable(); $t->string('password')->nullable(); $t->string('account_type');
            $t->string('remember_token')->nullable(); $t->unsignedBigInteger('owner_resturant_id')->nullable(); $t->unsignedBigInteger('added_by')->nullable(); $t->timestamps();
        });
        require_once base_path('database/migrations/2026_12_31_000100_create_trader_accounts.php');
        (new \CreateTraderAccounts())->up();
        // The site's own «not found» page reads its name.
        Schema::create('settings', function (Blueprint $t) { $t->id(); $t->string('group'); $t->string('name'); $t->boolean('locked')->default(false); $t->text('payload'); $t->timestamps(); });
        foreach ((new \ReflectionClass(\App\Models\GeneralSettings::class))->getProperties(\ReflectionProperty::IS_PUBLIC) as $property)
            if (!$property->isStatic()) DB::table('settings')->insert(['group' => 'general', 'name' => $property->getName(), 'payload' => '"0"']);
        foreach ([1, 2] as $id) DB::table('users')->insert(['id' => $id, 'name' => 'Account '.$id, 'mobile' => '100000000'.$id, 'account_type' => 'admin']);
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00:00', config('app.timezone')));
    }

    protected function tearDown(): void { Carbon::setTestNow(); parent::tearDown(); }

    private function trader(string $mobile = '1012345678'): TraderAccount
    {
        return TraderAccount::create(['name' => 'تاجر '.$mobile, 'mobile' => $mobile, 'password' => bcrypt('trader-pass'), 'active' => true]);
    }

    private function as(TraderAccount $trader): self
    {
        Auth::guard('admin')->logout();
        return $this->actingAs($trader, 'trader')->withSession([\App\Http\Middleware\TraderGate::KEY => \App\Http\Middleware\TraderGate::key($trader)]);
    }

    private function owner(int $id = 1): self { return $this->actingAs(User::withoutGlobalScopes()->findOrFail($id), 'admin'); }

    private function key(): string { return (string) Str::uuid(); }

    private function on(string $day): void { Carbon::setTestNow(Carbon::parse($day.' 12:00:00', config('app.timezone'))); }

    public function test_the_trader_writes_his_books_through_the_pages(): void
    {
        $trader = $this->trader(); $books = new TraderBooks($trader->id);
        $post = fn (string $page, array $data) => $this->as($trader)->from('/trader')->post('/trader/'.$page, $data + ['request_id' => $this->key()])->assertSessionHasNoErrors()->assertRedirect();
        $post('people/customers', ['name' => 'محل أحمد', 'phone' => '01000000001', 'opening' => '٥٠٠', 'opening_side' => 'owes']);
        $post('people/suppliers', ['name' => 'شركة الدلتا', 'opening' => '', 'opening_side' => 'has']);
        [$customer, $supplier] = [$books->parties('customer')[0], $books->parties('supplier')[0]];
        $post('goods/suppliers', ['person' => $supplier->id, 'product' => 'أرز', 'quantity' => '100', 'price' => '30', 'discount' => '']);
        $post('goods/customers', ['person' => $customer->id, 'product' => ' أرز ', 'quantity' => '٤٠٫٥', 'price' => '36', 'discount' => '8']);
        $post('money/customers', ['person' => $customer->id, 'amount' => '1,000', 'note' => 'كاش']);
        $post('money/suppliers', ['person' => $supplier->id, 'amount' => '2500.50']);
        $post('expenses', ['note' => 'نقل', 'amount' => '50']);
        // 40.5 × 36 − 8 = 1450, with the 500 before the program and 1000 paid: he owes 950.
        $this->assertSame([-95000, 49950], [$books->parties('customer')[0]->balance, $books->parties('supplier')[0]->balance]);
        $overview = (new TraderBooks($trader->id))->overview();
        $this->assertSame([95000, 49950, 5000], [$overview['customers'], $overview['suppliers'], $overview['expenses']]);
        // 1450 sold, 40.5 × 30 their cost, 50 spent. The old 500 counts too, as the owner chose; payments do not.
        $this->assertSame(145000 - 121500 - 5000 + 50000, $overview['profit']['total']['net']);
        $this->assertSame([['name' => 'أرز', 'left' => 59500, 'value' => 178500]], $overview['profit']['stock']);
        $this->assertSame(['expense', 'pay', 'collect', 'sale', 'purchase', 'open_owes'], array_column($overview['recent'], 'kind'));
        $this->assertSame(['شركة الدلتا', 'محل أحمد', 'أرز'], [$overview['recent'][1]->name, $overview['recent'][2]->name, $overview['recent'][3]->product]);
        $this->as($trader)->get('/trader')->assertOk()->assertSee('950')->assertSee('499.50')->assertSee('685');
        $this->as($trader)->get('/trader/profit')->assertOk()->assertSee('أرصدة سابقة');
        $this->as($trader)->get('/trader/people/customers')->assertOk()->assertSee('−950', false);
        $this->as($trader)->get('/trader/person/'.$customer->id)->assertOk()->assertSee('رصيد سابق')->assertSee('40.5 × 36')->assertSee('10/12/2026 · 10:00 ص');
        foreach (['people/suppliers', 'expenses', 'expenses?month=2026-11', 'profit', 'partners', 'account'] as $page) $this->as($trader)->get('/trader/'.$page)->assertOk();
    }

    public function test_a_wrong_number_is_refused_and_a_repeated_form_counts_once(): void
    {
        $trader = $this->trader(); $books = new TraderBooks($trader->id);
        $id = $books->saveParty('customer', 'عميل', null);
        $goods = ['person' => $id, 'product' => 'سكر', 'quantity' => '2', 'price' => '10', 'request_id' => $this->key()];
        foreach (['quantity' => ['0', '-1', 'abc', '1.2345'], 'price' => ['0', '', '1.234'], 'discount' => ['21', 'x']] as $field => $values) foreach ($values as $value)
            $this->as($trader)->post('/trader/goods/customers', [$field => $value] + $goods)->assertSessionHasErrors($field);
        $this->assertSame(0, DB::table('trader_movements')->count());
        foreach ([1, 2] as $press) $this->as($trader)->post('/trader/goods/customers', $goods)->assertSessionHasNoErrors();
        $this->assertSame(-2000, $books->parties('customer')[0]->balance);
        // A customer is no supplier, and a name is written once on each side.
        $this->as($trader)->post('/trader/goods/suppliers', ['request_id' => $this->key()] + $goods)->assertNotFound();
        $this->as($trader)->post('/trader/people/customers', ['name' => 'عميل', 'request_id' => $this->key()])->assertSessionHasErrors('name');
        $books->opening($id, 'has', 100, $this->key());
        $this->as($trader)->post('/trader/person/'.$id, ['name' => 'عميل', 'opening' => '5', 'opening_side' => 'has', 'request_id' => $this->key()])->assertSessionHasErrors('opening');
    }

    public function test_a_cancelled_operation_stays_in_sight_and_counts_no_more(): void
    {
        $trader = $this->trader(); $books = new TraderBooks($trader->id);
        $id = $books->saveParty('customer', 'عميل', null);
        $books->goods('customer', $id, 'زيت', 1000, 7000, 0, $this->key());
        $this->as($trader)->post('/trader/cancel/'.DB::table('trader_movements')->value('id'))->assertSessionHas('success');
        $statement = $books->statement($id);
        $this->assertSame([0, 1, 0], [$statement['balance'], count($statement['rows']), (new TraderBooks($trader->id))->profit()['total']['net']]);
        $this->as($trader)->get('/trader/person/'.$id)->assertSee('اتلغت');
    }

    public function test_goods_sold_before_their_purchase_is_written_get_their_cost_later(): void
    {
        $books = new TraderBooks($this->trader()->id);
        $customer = $books->saveParty('customer', 'ع', null); $supplier = $books->saveParty('supplier', 'ت', null);
        $books->goods('customer', $customer, 'أرز', 10000, 1500, 0, $this->key());
        $this->assertSame([15000, ['أرز']], [$books->profit()['total']['net'], $books->profit()['oversold']]);
        $books->goods('supplier', $supplier, 'أرز', 4000, 1000, 0, $this->key());
        $books->goods('supplier', $supplier, 'أرز', 8000, 1200, 0, $this->key());
        // Four at 10 and six at 12 were sold; two at 12 are left.
        $profit = $books->profit();
        $this->assertSame([15000 - 4000 - 7200, [], 2400], [$profit['total']['net'], $profit['oversold'], $profit['stock_value']]);
        // The average price of what is in stock.
        $books->goods('supplier', $supplier, 'أرز', 2000, 1400, 0, $this->key());
        $books->goods('customer', $customer, 'أرز', 4000, 2000, 0, $this->key());
        $this->assertSame([3800 + 8000 - 5200, []], [$books->profit()['total']['net'], $books->profit()['stock']]);
    }

    public function test_a_previous_balance_is_shared_among_the_partners_from_its_day(): void
    {
        $trader = $this->trader(); $books = fn () => new TraderBooks($trader->id);
        $books()->savePartner('أحمد', null, 5000, '2026-12-10');
        $customer = $books()->saveParty('customer', 'ع', null); $supplier = $books()->saveParty('supplier', 'ت', null);
        $books()->opening($customer, 'owes', 100000, $this->key());
        $this->assertSame([100000, 50000], [$books()->profit()['total']['net'], $books()->partners()[0]->share]);
        $books()->opening($supplier, 'has', 30000, $this->key());
        $this->assertSame([70000, 70000, 35000], [$books()->profit()['total']['net'], $books()->profit()['total']['opening'], $books()->partners()[0]->share]);
        // Cancelled, it leaves the profit as well.
        $books()->void((int) DB::table('trader_movements')->where('kind', 'open_owes')->value('id'));
        $this->assertSame([-30000, -15000], [$books()->profit()['total']['net'], $books()->partners()[0]->share]);
    }

    public function test_a_partners_new_percentage_counts_from_its_day_only(): void
    {
        $trader = $this->trader(); $books = fn () => new TraderBooks($trader->id);
        $customer = $books()->saveParty('customer', 'ع', null); $supplier = $books()->saveParty('supplier', 'ت', null);
        $this->on('2026-12-01');
        $books()->goods('supplier', $supplier, 'أرز', 1000000, 1000, 0, $this->key());
        $books()->savePartner('أحمد', null, 5000, '2026-12-01');
        $books()->savePartner('سارة', null, 5000, '2026-12-01');
        [$ahmed, $sara] = $books()->partners();
        $books()->goods('customer', $customer, 'أرز', 100000, 2000, 0, $this->key()); // 1000 profit
        $this->on('2026-12-20');
        $books()->expense('إيجار', 20000, $this->key()); // before the change is written, on its day
        $edit = fn ($partner, $share, $from) => $this->as($trader)->post('/trader/partners/'.$partner->id, ['name' => $partner->name, 'share' => $share, 'from' => $from]);
        $edit($sara, '60', '2026-12-20')->assertSessionHasErrors('share');
        $edit($ahmed, '٣٠', '2026-12-20')->assertSessionHasNoErrors();
        $edit($sara, '70', '2026-12-19')->assertSessionHasErrors('share'); // Ahmed still had 50% that day
        $edit($sara, '70', '2026-12-20')->assertSessionHasNoErrors();
        $edit($sara, '70', '2027-01-01')->assertSessionHasErrors('from');
        $this->assertSame([50000 - 6000, 50000 - 14000], array_map(fn ($p) => $p->share, $books()->partners()));
        // A third partner takes nothing of what was before him, and a loss is shared like a profit.
        $edit($ahmed, '20', '2026-12-25')->assertSessionHasErrors('from');
        $this->on('2026-12-25');
        $edit($ahmed, '20', '2026-12-25')->assertSessionHasNoErrors();
        $this->as($trader)->post('/trader/partners', ['name' => 'محمود', 'share' => '10', 'from' => '2026-12-20'])->assertSessionHasErrors('share');
        $this->as($trader)->post('/trader/partners', ['name' => 'محمود', 'share' => '10', 'from' => '2026-12-25'])->assertSessionHasNoErrors();
        $this->on('2027-01-02');
        $books()->expense('خسارة', 100000, $this->key());
        $this->assertSame([44000 - 20000, 36000 - 70000, -10000], array_map(fn ($p) => $p->share, $books()->partners()));
        $this->as($trader)->post('/trader/withdraw', ['partner' => $ahmed->id, 'amount' => '100', 'request_id' => $this->key()])->assertSessionHasNoErrors();
        $partner = $books()->partner($ahmed->id);
        $this->assertSame([14000, ['2027-01' => -20000, '2026-12' => 44000], 2000], [$partner->balance, $partner->months, $partner->share_bp]);
        $this->as($trader)->get('/trader/partners/'.$ahmed->id)->assertOk()->assertSee('من يوم 20/12/2026')->assertSee('30%');
        $this->as($trader)->get('/trader/partners')->assertOk()->assertSee('النسب متوزعة كلها 100%');
    }

    public function test_one_trader_never_reaches_another_nor_the_dashboard(): void
    {
        [$one, $two] = [$this->trader(), $this->trader('1112345678')];
        $books = new TraderBooks($two->id);
        $id = $books->saveParty('customer', 'سر التاجر التاني', null); $books->expense('سر', 100, $this->key());
        $books->savePartner('شريك', null, 5000, '2026-12-10');
        $movement = DB::table('trader_movements')->value('id'); $partner = DB::table('trader_partners')->value('id');
        $this->as($one)->get('/trader/people/customers')->assertOk()->assertDontSee('سر التاجر التاني');
        $this->as($one)->get('/trader/person/'.$id)->assertNotFound();
        $this->as($one)->get('/trader/partners/'.$partner)->assertNotFound();
        $this->as($one)->post('/trader/cancel/'.$movement)->assertNotFound();
        $this->as($one)->post('/trader/person/'.$id, ['name' => 'x', 'request_id' => $this->key()])->assertNotFound();
        $this->as($one)->post('/trader/partners/'.$partner, ['name' => 'x', 'share' => '10', 'from' => '2026-12-10'])->assertNotFound();
        $this->as($one)->post('/trader/withdraw', ['partner' => $partner, 'amount' => '1', 'request_id' => $this->key()])->assertNotFound();
        $this->as($one)->post('/trader/money/customers', ['person' => $id, 'amount' => '1', 'request_id' => $this->key()])->assertNotFound();
        $this->assertNull(DB::table('trader_movements')->value('voided_at'));
        foreach (['/admin/dashboard', '/admin/traders', '/admin/traders/'.$two->id.'/books'] as $page) $this->as($one)->get($page)->assertRedirect(url('admin/login'));
        Auth::guard('trader')->logout();
        $this->get('/trader')->assertRedirect(url('admin/login'));
    }

    public function test_the_owner_adds_looks_stops_and_changes_the_password(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\IsAdmin::class);
        $new = ['name' => 'مؤسسة الأمل', 'mobile' => '٠١٠١٢٣٤٥٦٧٨', 'password' => 'first-pass'];
        $this->owner(2)->post('/admin/traders', $new)->assertNotFound();
        $this->owner()->post('/admin/traders', ['mobile' => '01000000002'] + $new)->assertSessionHasErrors('mobile'); // a dashboard account's
        $this->owner()->post('/admin/traders', $new)->assertSessionHas('success');
        $this->owner()->post('/admin/traders', $new)->assertSessionHasErrors('mobile');
        $trader = TraderAccount::firstOrFail();
        $this->owner()->withHeaders(['X-Dashboard-SPA' => '1'])->get('/admin/traders')->assertOk()->assertSee('مؤسسة الأمل')->assertSee('01012345678')->assertSee(route('traders.books.home', $trader->id));
        $books = new TraderBooks($trader->id); $id = $books->saveParty('customer', 'عميل الأمل', null);
        $books->goods('customer', $id, 'زيت', 1000, 7000, 0, $this->key()); $books->savePartner('شريك الأمل', null, 5000, '2026-12-10');
        $partner = DB::table('trader_partners')->value('id');
        foreach (['', '/people/customers', '/people/suppliers', '/person/'.$id, '/expenses', '/profit', '/partners', '/partners/'.$partner] as $page) {
            $html = $this->owner()->get('/admin/traders/'.$trader->id.'/books'.$page)->assertOk()->assertSee('مؤسسة الأمل')->getContent();
            $this->assertStringNotContainsString('<form', $html, $page);
            $this->assertDoesNotMatchRegularExpression('~href="'.preg_quote(url('trader'), '~').'(?![a-z-])~', $html, $page);
            $this->owner(2)->get('/admin/traders/'.$trader->id.'/books'.$page)->assertNotFound();
        }
        // The password changed, or the account stopped: the trader is out at his next press.
        $this->as($trader)->get('/trader')->assertOk();
        $this->owner()->post('/admin/traders/'.$trader->id.'/password', ['password' => 'second-pass'])->assertSessionHas('success');
        $this->actingAs($trader->fresh(), 'trader')->get('/trader')->assertRedirect(url('admin/login'));
        $this->owner()->post('/admin/traders/'.$trader->id.'/active', ['active' => 0])->assertSessionHas('success');
        $this->as($trader->fresh())->get('/trader')->assertRedirect(url('admin/login'));
        config(['client.code' => 'another']);
        $this->owner()->get('/admin/traders')->assertNotFound();
        $this->as($trader)->get('/trader')->assertNotFound();
    }

    /** A folder named like a page would answer in its place on the server. */
    public function test_no_public_folder_hides_the_traders_pages(): void
    {
        $this->assertDirectoryDoesNotExist(base_path('public/trader'));
        $this->assertFileExists(base_path('public/trader-files/trader.css'));
    }

    public function test_the_shared_sign_in_page_opens_the_traders_books(): void
    {
        $trader = $this->trader();
        $sign = fn (string $login, string $password) => $this->from('/admin/login')->post('/admin/signin', ['email' => $login, 'password' => $password]);
        $sign('01012345678', 'wrong-pass')->assertSessionHas('error');
        $this->assertFalse(Auth::guard('trader')->check());
        $trader->update(['active' => false]);
        $sign('01012345678', 'trader-pass')->assertSessionHas('error', 'الحساب ده متوقف. كلّم إدارة GO ERP.');
        $trader->update(['active' => true]);
        $sign('+201012345678', 'trader-pass')->assertRedirect(url('trader'));
        $this->assertTrue(Auth::guard('trader')->check());
        $this->assertFalse(Auth::guard('admin')->check());
        $this->get('/trader')->assertOk()->assertSee($trader->name);
        $this->get('/admin/login')->assertRedirect(url('trader'));
        $this->post('/trader/password', ['current' => 'nope', 'password' => 'new-pass-1', 'password_confirmation' => 'new-pass-1'])->assertSessionHasErrors('current');
        $this->post('/trader/password', ['current' => 'trader-pass', 'password' => 'new-pass-1', 'password_confirmation' => 'new-pass-1'])->assertSessionHas('success');
        $this->get('/trader')->assertOk();
        $this->post('/trader/logout')->assertRedirect(url('admin/login'));
        $this->get('/trader')->assertRedirect(url('admin/login'));
    }
}
