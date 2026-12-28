<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Clients\ChannelsFailure;
use App\Services\Clients\ClientChannels;
use App\Services\Clients\RestaurantSetup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** «ربط الواتساب والسوشيال»: another restaurant's owner connects the restaurant's own accounts. */
class ClientChannelsController extends Controller
{
    private ClientChannels $channels;

    public function __construct(ClientChannels $channels)
    {
        $this->channels = $channels;
        $this->middleware(function ($request, $next) {
            abort_unless(RestaurantSetup::for(Auth::guard('admin')->user()), 404);
            return $next($request);
        });
    }

    public function index()
    {
        return response()->view('admin.clients.channels', ['channels' => $this->channels->status()])->header('Cache-Control', 'private, no-store, max-age=0');
    }

    /** What was typed never goes to the session or back to the page: validation is done by hand, without old input. */
    public function connect(Request $request)
    {
        $value = fn (string $name) => is_string($request->input($name)) ? trim($request->input($name)) : '';
        return $this->run(fn () => $this->channels->connect($value('app_id'), $value('app_secret'), $value('access_token'), $value('waba_id')),
            'البيانات سليمة. اختار دلوقتي الرقم والصفحات اللي هتشتغل.');
    }

    public function activate(Request $request)
    {
        $phone = $request->input('phone');
        $pages = array_values(array_filter((array) $request->input('pages', []), 'is_string'));
        return $this->run(fn () => $this->channels->activate(is_string($phone) && $phone !== '' ? $phone : null, $pages),
            'الربط اشتغل. ابعت رسالة من موبايل تاني وهتلاقيها في صفحة الرسايل.');
    }

    public function disconnect()
    {
        return $this->run(fn () => $this->channels->disconnect(), 'الربط اتشال من هنا، والرسايل القديمة موجودة.');
    }

    private function run(\Closure $work, string $done)
    {
        try { $work(); }
        catch (ChannelsFailure $error) { return redirect()->route('channels.index')->with('error', $error->getMessage()); }
        return redirect()->route('channels.index')->with('success', $done);
    }
}
