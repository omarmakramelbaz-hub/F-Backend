<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\TraderAccount;
use App\Services\Dashboard\DashboardAccountRole;
use App\Services\Dashboard\DashboardLoginIdentity;
use App\Support\Client;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** The main owner's page of the traders' accounts: adding one, stopping it, a new password, and looking at its books. */
class TraderAccountsController extends Controller
{
    private const PASSWORD = 'required|string|min:8|max:72';

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(self::shown(Auth::guard('admin')->user()), 404);
            abort_unless(Schema::hasTable('trader_accounts'), 503, 'صفحة حسابات التجار تحتاج تحديث قاعدة البيانات.');
            return $next($request);
        });
    }

    public static function shown($user): bool
    {
        return Client::isHome() && config('desktop_dashboard.local') !== true && $user && DashboardAccountRole::isOwner($user);
    }

    public function index()
    {
        $last = DB::table('trader_movements')->groupBy('account_id')->pluck(DB::raw('MAX(created_at)'), 'account_id');
        return response()->view('admin.traders.index', ['traders' => TraderAccount::orderBy('name')->get(), 'last' => $last])
            ->header('Cache-Control', 'private, no-store, max-age=0');
    }

    public function store(Request $request)
    {
        $data = $this->details($request, null) + $request->validate(['password' => self::PASSWORD], ['password.*' => 'كلمة السر 8 حروف على الأقل.']);
        TraderAccount::create(['name' => $data['name'], 'mobile' => $data['mobile'], 'password' => Hash::make($data['password']), 'active' => true]);
        return $this->back('حساب التاجر جاهز. يدخل من صفحة الدخول برقم الموبايل وكلمة السر.');
    }

    public function update(Request $request, int $trader)
    {
        $account = TraderAccount::findOrFail($trader);
        $account->update($this->details($request, $account));
        return $this->back('البيانات اتحفظت.');
    }

    public function active(Request $request, int $trader)
    {
        $active = $request->validate(['active' => 'required|boolean'])['active'];
        TraderAccount::findOrFail($trader)->update(['active' => (bool) $active]);
        return $this->back($active ? 'الحساب رجع يشتغل.' : 'الحساب اتوقف، وبياناته محفوظة.');
    }

    public function password(Request $request, int $trader)
    {
        $data = $request->validate(['password' => self::PASSWORD], ['password.*' => 'كلمة السر 8 حروف على الأقل.']);
        TraderAccount::findOrFail($trader)->forceFill(['password' => Hash::make($data['password']), 'remember_token' => Str::random(60)])->save();
        return $this->back('كلمة السر اتغيرت، والأجهزة اللي كانت داخلة هتطلب الجديدة.');
    }

    /** One mobile opens one account: the sign-in page is the same for everyone. */
    private function details(Request $request, ?TraderAccount $account): array
    {
        $data = $request->validate(['name' => 'required|string|max:120', 'mobile' => 'required|string|max:30'], ['name.*' => 'اكتب اسم التاجر.', 'mobile.*' => 'اكتب موبايل التاجر.']);
        $mobile = DashboardLoginIdentity::mobile($data['mobile']);
        if ($mobile === null) throw ValidationException::withMessages(['mobile' => 'رقم الموبايل مش صحيح. اكتبه 11 رقم، زي 01012345678.']);
        $variants = DashboardLoginIdentity::mobileVariants($mobile);
        if ($mobile !== ($account->mobile ?? null) && (TraderAccount::where('mobile', $mobile)->exists()
            || DB::table('users')->whereIn('mobile', $variants)->whereIn('account_type', DashboardLoginIdentity::ACCOUNT_TYPES)->exists()
            || (Schema::hasColumn('erp_clients', 'hosted') && DB::table('erp_clients')->where('hosted', true)->whereIn('owner_phone', $variants)->exists())))
            throw ValidationException::withMessages(['mobile' => 'رقم الموبايل ده بيدخل بيه حساب تاني. اكتب رقم التاجر نفسه.']);
        return ['name' => trim($data['name']), 'mobile' => $mobile];
    }

    private function back(string $message) { return redirect()->route('traders.index')->with('success', $message); }
}
