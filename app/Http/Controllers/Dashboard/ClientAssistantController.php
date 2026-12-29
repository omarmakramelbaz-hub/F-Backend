<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Clients\ChannelsFailure;
use App\Services\Clients\ClientAssistant;
use App\Services\Clients\RestaurantSetup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** «الذكاء الاصطناعي»: another restaurant's owner enters the restaurant's own key. */
class ClientAssistantController extends Controller
{
    private ClientAssistant $assistant;

    public function __construct(ClientAssistant $assistant)
    {
        $this->assistant = $assistant;
        $this->middleware(function ($request, $next) {
            abort_unless(RestaurantSetup::for(Auth::guard('admin')->user()), 404);
            return $next($request);
        });
    }

    public function index()
    {
        return response()->view('admin.clients.assistant', ['connected' => $this->assistant->connected()])->header('Cache-Control', 'private, no-store, max-age=0');
    }

    /** The key never goes to the session or back to the page. */
    public function connect(Request $request)
    {
        try { $this->assistant->connect(is_string($request->input('key')) ? trim($request->input('key')) : ''); }
        catch (ChannelsFailure $error) { return redirect()->route('client-assistant.index')->with('error', $error->getMessage()); }
        return redirect()->route('client-assistant.index')->with('success', 'المفتاح سليم واتحفظ. افتح أي محادثة واضغط «تحليل وإرسال الأوردر للفرع».');
    }

    public function disconnect()
    {
        $this->assistant->disconnect();
        return redirect()->route('client-assistant.index')->with('success', 'المفتاح اتشال من هنا.');
    }
}
