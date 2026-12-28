<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Clients\ClientChannels;
use App\Services\Clients\RestaurantSetup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** «جهّز مطعمك»: the page a new restaurant's owner starts with. */
class RestaurantSetupController extends Controller
{
    private RestaurantSetup $setup;

    public function __construct(RestaurantSetup $setup)
    {
        $this->setup = $setup;
        $this->middleware(function ($request, $next) {
            abort_unless(RestaurantSetup::for(Auth::guard('admin')->user()), 404);
            return $next($request);
        });
    }

    public function index(ClientChannels $channels)
    {
        return response()->view('admin.clients.setup', ['branches' => $this->setup->branches(), 'counts' => $this->setup->counts(),
            'site' => app(\App\Services\Clients\ClientSite::class)->open(), 'connected' => $channels->connected(), 'devices' => app(\App\Services\Dashboard\DashboardDeviceGate::class)->pendingCount()])->header('Cache-Control', 'private, no-store, max-age=0');
    }

    public function branch(Request $request)
    {
        $digits = strtr((string) $request->input('mobile'), array_combine(preg_split('//u', '٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY), range(0, 9)));
        $request->merge(['mobile' => preg_replace('/\A(?:\+?20|0)(?=1)/', '', preg_replace('/[\s-]+/', '', $digits))]);
        $values = $request->validate(['name' => 'required|string|min:3|max:100', 'mobile' => ['required', 'regex:/\A1[0125][0-9]{8}\z/'],
            'password' => 'required|string|min:8|max:20', 'address' => 'nullable|string|max:255'],
            ['name.*' => 'اكتب اسم الفرع (3 حروف على الأقل).', 'mobile.*' => 'رقم الموبايل لازم يكون 11 رقم ويبدأ بـ 01.',
                'password.*' => 'كلمة السر من 8 إلى 20 حرف.', 'address.*' => 'العنوان طويل.']);
        try {
            $this->setup->addBranch($values['name'], $values['mobile'], $values['password'], $values['address'] ?? null, Auth::guard('admin')->user());
        } catch (HttpException $error) {
            return redirect()->route('setup.index')->withInput($request->except('password'))->with('error', $error->getMessage());
        }
        return redirect()->route('setup.index')->with('success', 'فرع '.$values['name'].' اتضاف. الكاشير يدخل برقم الموبايل وكلمة السر اللي كتبتهم، وإنت توافق على جهازه أول مرة.');
    }
}
