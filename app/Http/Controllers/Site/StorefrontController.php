<?php
namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Services\Clients\ClientSite;
use App\Services\Site\WebStorefront;
use App\Support\Client;
use Illuminate\Http\Request;

class StorefrontController extends Controller
{
    public function index(WebStorefront $store)
    {
        app()->setLocale('ar');
        if (!Client::isHome()) return response()->view('site.client-home',['info'=>$store->publicInfo(),'site'=>app(ClientSite::class)])->header('Cache-Control','private, no-store');
        return response()->view('site.home',['storefrontBranches'=>[],'storefrontInfo'=>$store->publicInfo()])->header('Cache-Control','private, no-store');
    }
    /** Another restaurant's copy only: on Fasakhansta's site the files of these names answer first. */
    public function robots()
    {
        abort_if(Client::isHome(),404);
        return response("User-agent: *\nDisallow: /admin\nDisallow: /m/\n")->header('Content-Type','text/plain; charset=UTF-8');
    }
    /** The same ordering script, in the words of a restaurant that has branches only. */
    public function script()
    {
        abort_if(Client::isHome(),404);
        // Restaurants may share one domain, so each keeps its visitors' cart and saved addresses under its own name.
        return response(str_replace("'fasakhansta.web.","'".Client::code().'.web.',ClientSite::words((string)file_get_contents(public_path('storefront/storefront.js')))))
            ->header('Content-Type','text/javascript; charset=UTF-8')->header('Cache-Control','public, max-age=3600');
    }
    public function privacy(WebStorefront $store)
    {
        abort_if(Client::isHome(),404);
        return response()->view('site.client-privacy',['info'=>$store->publicInfo()]);
    }
    public function branches(Request $request, WebStorefront $store)
    {
        app()->setLocale('ar');
        return response()->json($store->discover($request))->header('Cache-Control','private, no-store');
    }
    public function catalog(Request $request, WebStorefront $store)
    {
        app()->setLocale('ar');
        $v=$request->validate(['branch_id'=>'required|integer|min:1']);
        return response()->json($store->catalog((int)$v['branch_id'],$request))->header('Cache-Control','no-store');
    }
    public function suggestions(Request $request, WebStorefront $store)
    {
        $v=$request->validate(['query'=>'required|string|min:3|max:240']);
        return response()->json($store->suggestions($v['query']))->header('Cache-Control','no-store');
    }
    public function quote(Request $request, WebStorefront $store) {return response()->json($store->quote($request))->header('Cache-Control','no-store');}
    public function checkout(Request $request, WebStorefront $store) {return response()->json($store->checkout($request))->header('Cache-Control','no-store');}
}
