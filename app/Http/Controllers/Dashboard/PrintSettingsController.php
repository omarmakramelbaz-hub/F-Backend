<?php
namespace App\Http\Controllers\Dashboard;
use App\Http\Controllers\Controller;
use App\Services\Dashboard\TakeawayAccess;

class PrintSettingsController extends Controller
{
    public function __construct(){ $this->middleware(function($request,$next){abort_unless(app(TakeawayAccess::class)->canAccess(auth('admin')->user()),403);return $next($request);}); }
    public function index(){return view('admin.print_settings.index');}
    public function test(){return view('admin.print_settings.test');}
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
