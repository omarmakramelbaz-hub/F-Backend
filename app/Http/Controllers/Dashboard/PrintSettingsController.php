<?php
namespace App\Http\Controllers\Dashboard;
use App\Http\Controllers\Controller;
use App\Services\Dashboard\TakeawayAccess;

class PrintSettingsController extends Controller
{
    public function __construct(){ $this->middleware(function($request,$next){abort_unless(app(TakeawayAccess::class)->canAccess(auth('admin')->user()),403);return $next($request);}); }
    public function index(){return view('admin.print_settings.index');}
    /** A sample of the real receipt, so what is seen on the test paper is what the invoices print. */
    public function test()
    {
        $actor=auth('admin')->user();$access=app(TakeawayAccess::class);$value=$access->receiverBranch($actor);
        $branch=$value?$access->branch($value,$actor):['value'=>'','name'=>\App\Support\Client::name('ar')];
        return view('admin.printing.receipt',['preview'=>false,'kitchenCopy'=>false,'receipt'=>['print_marker'=>'print-test','number'=>'TEST-0001','created_at'=>now('UTC'),
            'channel'=>'takeaway','channel_label'=>__('printing.test'),'branch'=>$branch,'cashier'=>['name'=>$actor->name],'context'=>[],'order_state'=>__('printing.test_centre'),
            'items'=>[['name'=>__('printing.test_item'),'quantity'=>'1.000','quantity_mode'=>'piece','unit_price'=>'100.00','total'=>'100.00']],
            'subtotal'=>'100.00','discount'=>'0.00','tax'=>'0.00','service'=>'0.00','delivery'=>'0.00','total'=>'100.00','payment_method'=>'cash','payment_label'=>__('takeaway.cash'),
            'show_cash_tender'=>false,'notes'=>__('printing.test_paper')]]);
    }
    /** The cashier's direct-print file of another restaurant: it opens that restaurant's own address. */
    public function launcher()
    {
        abort_if(\App\Support\Client::isHome(),404);
        $site=rtrim((string)config('app.url'),'/');
        abort_unless(preg_match('~\Ahttps?://[a-z0-9.-]+(?::[0-9]+)?\z~i',$site)===1,503);
        $file=strtr((string)file_get_contents(public_path('dashboard/start-branch-pos-printing.cmd')),['https://faskhansta.com'=>$site,
            'FASAKHANSTA_LAUNCHER_SOURCE'=>'GO_ERP_LAUNCHER_SOURCE','FasakhanstaCashierDirectV3'=>'GoErpCashierDirect','FasakhanstaPOS'=>'GoErpPOS','Fasakhansta'=>'GO ERP']);
        return response($file)->header('Content-Type','application/octet-stream')->header('Content-Disposition','attachment; filename="go-erp-pos-printing.cmd"')
            ->header('Cache-Control','private, no-store')->header('X-Content-Type-Options','nosniff');
    }
}
