<?php

namespace App\Http\Controllers;

use App\Http\Middleware\TraderGate;
use App\Models\TraderAccount;
use App\Services\Dashboard\DashboardAccountRole;
use App\Services\Trader\TraderBooks;
use App\Services\Trader\TraderText;
use App\Support\Client;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** A trader's books. The trader writes in his own; the main owner opens the same pages to look, and can change nothing. */
class TraderController extends Controller
{
    private const KINDS = ['customers' => TraderBooks::CUSTOMER, 'suppliers' => TraderBooks::SUPPLIER];

    private TraderAccount $account;
    private bool $viewer = false;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->viewer = $request->routeIs('traders.*');
            if ($this->viewer) {
                abort_unless(Client::isHome() && DashboardAccountRole::isOwner(Auth::guard('admin')->user()), 404);
                $this->account = TraderAccount::findOrFail((int) $request->route('trader'));
            } else $this->account = Auth::guard('trader')->user();
            app()->setLocale('ar');
            return $next($request);
        });
    }

    private function books(): TraderBooks { return new TraderBooks((int) $this->account->id); }

    private function id(Request $request): int { return (int) $request->route('id'); }

    private function kind(Request $request): string { return self::KINDS[$request->route('kind')]; }

    private function page(string $name, array $data = [])
    {
        $prefix = $this->viewer ? 'traders.books.' : 'trader.';
        $fixed = $this->viewer ? ['trader' => $this->account->id] : [];
        return response()->view('trader.'.$name, $data + ['account' => $this->account, 'viewer' => $this->viewer,
            'to' => fn (string $page, array $values = []) => route($prefix.$page, $fixed + $values)] + TraderText::helpers())->header('Cache-Control', 'private, no-store, max-age=0');
    }

    public function home() { return $this->page('home', $this->books()->overview()); }

    public function people(Request $request)
    {
        $kind = $this->kind($request);
        return $this->page('people', ['kind' => $kind, 'slug' => $request->route('kind'), 'people' => $this->books()->parties($kind), 'products' => $this->viewer ? [] : $this->books()->products()]);
    }

    public function person(Request $request)
    {
        $books = $this->books();
        $person = $books->party($this->id($request));
        return $this->page('person', ['person' => $person, 'kind' => $person->kind, 'slug' => array_search($person->kind, self::KINDS, true), 'people' => [$person],
            'products' => $this->viewer ? [] : $books->products(), 'opened' => $books->hasOpening((int) $person->id)] + $books->statement((int) $person->id));
    }

    public function expenses(Request $request)
    {
        $value = (string) $request->query('month');
        $month = preg_match('/\A20\d{2}-(?:0[1-9]|1[0-2])\z/', $value) ? Carbon::createFromFormat('!Y-m', $value) : now()->startOfMonth();
        return $this->page('expenses', ['month' => $month] + $this->books()->expenses($month));
    }

    public function profit() { return $this->page('profit', ['profit' => $this->books()->profit()]); }

    public function partners() { return $this->page('partners', ['partners' => $this->books()->partners()]); }

    public function partner(Request $request)
    {
        $books = $this->books();
        $partner = $books->partner($this->id($request));
        return $this->page('partner', ['partner' => $partner, 'withdrawals' => $books->withdrawals((int) $partner->id)]);
    }

    public function account() { return $this->page('account'); }

    // What the trader writes. None of these addresses exists for the owner who looks.

    public function savePerson(Request $request)
    {
        $books = $this->books();
        $id = $request->route('id') === null ? null : $this->id($request);
        $kind = $id === null ? $this->kind($request) : $books->party($id)->kind;
        $data = $this->personFields($request, ['opening_side' => 'nullable|in:owes,has']);
        $opening = trim((string) $request->input('opening')) === '' ? 0 : $this->amount($request, 'opening', 'اكتب الرصيد السابق أرقام بس.', 0);
        if ($opening > 0 && empty($data['opening_side'])) throw ValidationException::withMessages(['opening' => 'اختار الرصيد السابق عليه ولا ليه.']);
        DB::transaction(function () use ($books, $kind, $data, $id, $opening, $request) {
            $person = $books->saveParty($kind, $data['name'], $data['phone'] ?? null, $id);
            if ($opening > 0) $books->opening($person, $data['opening_side'], $opening, $this->once($request));
        });
        return $this->done($id === null ? ($kind === TraderBooks::CUSTOMER ? 'العميل اتضاف.' : 'التاجر اتضاف.') : 'البيانات اتحفظت.');
    }

    public function goods(Request $request)
    {
        $data = $request->validate(['person' => 'required|integer', 'product' => 'required|string|max:120'],
            ['person.*' => 'اختار الاسم من القايمة.', 'product.*' => 'اكتب اسم المنتج.']);
        $this->books()->goods($this->kind($request), (int) $data['person'], $data['product'], $this->amount($request, 'quantity', 'اكتب الكمية أرقام بس.', 1, 3),
            $this->amount($request, 'price', 'اكتب السعر أرقام بس.'), trim((string) $request->input('discount')) === '' ? 0 : $this->amount($request, 'discount', 'اكتب الخصم أرقام بس.', 0), $this->once($request));
        return $this->done('البضاعة اتسجلت.');
    }

    public function money(Request $request)
    {
        $data = $request->validate(['person' => 'required|integer', 'note' => 'nullable|string|max:190'], ['person.*' => 'اختار الاسم من القايمة.', 'note.*' => 'الملاحظة طويلة.']);
        $this->books()->money($this->kind($request), (int) $data['person'], $this->amount($request, 'amount'), $data['note'] ?? null, $this->once($request));
        return $this->done('الدفعة اتسجلت.');
    }

    public function saveExpense(Request $request)
    {
        $data = $request->validate(['note' => 'required|string|max:190'], ['note.*' => 'اكتب بيان المصروف.']);
        $this->books()->expense($data['note'], $this->amount($request, 'amount'), $this->once($request));
        return redirect()->route('trader.expenses')->with('success', 'المصروف اتسجل.');
    }

    public function savePartner(Request $request)
    {
        $data = $this->personFields($request, ['from' => 'required|date_format:Y-m-d|after:2020-01-01|before_or_equal:today'], ['from.*' => 'اختار يوم بداية النسبة، لحد النهارده.']);
        $id = $request->route('id') === null ? null : $this->id($request);
        $share = $this->amount($request, 'share', 'اكتب النسبة أرقام، من 0 لحد 100.', $id === null ? 1 : 0);
        if ($share > 10000) throw ValidationException::withMessages(['share' => 'النسبة ما تعديش 100%.']);
        $this->books()->savePartner($data['name'], $data['phone'] ?? null, $share, $data['from'], $id);
        return $this->done($id === null ? 'الشريك اتضاف.' : 'بيانات الشريك اتحفظت.');
    }

    public function withdraw(Request $request)
    {
        $data = $request->validate(['partner' => 'required|integer'], ['partner.*' => 'اختار الشريك من القايمة.']);
        $this->books()->withdraw((int) $data['partner'], $this->amount($request, 'amount'), $this->once($request));
        return $this->done('السحب اتسجل.');
    }

    public function cancel(Request $request)
    {
        $this->books()->void($this->id($request));
        return $this->done('العملية اتلغت، والأرصدة اتحسبت من غيرها.');
    }

    public function password(Request $request)
    {
        $data = $request->validate(['current' => 'required|string', 'password' => 'required|string|min:8|max:72|confirmed'],
            ['current.*' => 'اكتب كلمة السر الحالية.', 'password.confirmed' => 'كلمة السر الجديدة مش زي التأكيد.', 'password.*' => 'كلمة السر 8 حروف على الأقل.']);
        if (!Hash::check($data['current'], $this->account->password)) throw ValidationException::withMessages(['current' => 'كلمة السر الحالية غلط.']);
        $this->account->forceFill(['password' => Hash::make($data['password']), 'remember_token' => Str::random(60)])->save();
        $request->session()->put(TraderGate::KEY, TraderGate::key($this->account));
        return $this->done('كلمة السر اتغيرت.');
    }

    public function logout(Request $request)
    {
        Auth::guard('trader')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect('admin/login');
    }

    private function personFields(Request $request, array $more = [], array $messages = []): array
    {
        return $request->validate(['name' => 'required|string|max:120', 'phone' => ['nullable', 'string', 'max:30', 'regex:/\A[+0-9٠-٩ ()\-]{5,30}\z/u']] + $more,
            $messages + ['name.*' => 'اكتب الاسم.', 'phone.*' => 'رقم الهاتف أرقام بس.']);
    }

    /** Money in piasters, a percentage in hundredths, or a quantity in thousandths: whole numbers, never fractions. */
    private function amount(Request $request, string $field, string $message = 'اكتب المبلغ أرقام بس، أكبر من صفر.', int $least = 1, int $decimals = 2): int
    {
        $value = TraderBooks::scaled($request->input($field), $decimals);
        if ($value === null || $value < $least) throw ValidationException::withMessages([$field => $message]);
        return $value;
    }

    private function once(Request $request): string
    {
        return $request->validate(['request_id' => 'required|uuid'], ['request_id.*' => 'حدّث الصفحة وجرّب تاني.'])['request_id'];
    }

    private function done(string $message) { return redirect()->back()->with('success', $message); }
}
