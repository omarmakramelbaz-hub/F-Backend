<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Clients\ClientRegistry;
use App\Services\Clients\HostedRestaurants;
use App\Services\Dashboard\DashboardAccountRole;
use App\Services\Dashboard\DashboardLoginIdentity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** The main owner's page of the restaurants that use GO ERP: their yearly subscription, and stopping or resuming it. */
class ErpClientsController extends Controller
{
    private const PASSWORD = 'required|string|min:8|max:72';
    private const PASSWORD_TEXT = ['password.*' => 'كلمة السر 8 حروف على الأقل.'];

    private ClientRegistry $clients;

    public function __construct(ClientRegistry $clients)
    {
        $this->clients = $clients;
        $this->middleware(function ($request, $next) {
            abort_unless(ClientRegistry::enabled(), 404);
            abort_unless(DashboardAccountRole::isOwner(Auth::guard('admin')->user()), 403);
            abort_unless($this->clients->ready(), 503, 'صفحة العملاء تحتاج تحديث قاعدة البيانات.');
            return $next($request);
        });
    }

    public function index()
    {
        return response()->view('admin.erp_clients.index', ['clients' => $this->clients->all(), 'canHost' => HostedRestaurants::ready()])
            ->header('Cache-Control', 'private, no-store, max-age=0');
    }

    /** A new restaurant with a dashboard of its own on this site, and its owner's account. */
    public function open(Request $request)
    {
        abort_unless(HostedRestaurants::ready(), 503, 'إضافة الأونر تحتاج تحديث قاعدة البيانات.');
        $request->merge(['owner_email' => strtolower(trim((string) $request->input('owner_email')))]);
        $owner = $request->validate(['owner_name' => 'required|string|max:120', 'password' => self::PASSWORD,
            'owner_email' => ['required', 'email', 'max:190', Rule::unique('erp_clients', 'owner_email'),
                // The same page signs both in, so one email must mean one dashboard.
                Rule::unique('users', 'email')->where(fn ($query) => $query->whereIn('account_type', DashboardLoginIdentity::ACCOUNT_TYPES))]],
            self::PASSWORD_TEXT + ['owner_name.*' => 'اكتب اسم الأونر.', 'owner_email.unique' => 'الإيميل ده بيدخل بيه حساب تاني. اكتب إيميل الأونر نفسه.',
                'owner_email.*' => 'اكتب إيميل صحيح للأونر.']);
        $ready = $this->clients->open($this->details($request, null, true), $owner['owner_email'], $owner['password'], $this->actor());
        return $this->prepared($ready);
    }

    /** One that stopped half way starts again from nothing. */
    public function prepare(Request $request, int $client)
    {
        $data = $request->validate(['password' => self::PASSWORD], self::PASSWORD_TEXT);
        return $this->prepared($this->clients->prepare($client, $data['password']));
    }

    public function password(Request $request, int $client)
    {
        $data = $request->validate(['password' => self::PASSWORD], self::PASSWORD_TEXT);
        $this->clients->resetOwner($client, $data['password'], $this->actor());
        return $this->back('كلمة سر الأونر اتغيرت. ابعتهاله، وهو يقدر يغيرها من حسابه.');
    }

    /** The logo on the restaurant's receipts; without a picture the GO one is back. */
    public function logo(Request $request, int $client)
    {
        $request->validate(['logo' => ['nullable', 'required_without:remove', 'file', 'max:4096', 'mimetypes:image/png,image/jpeg,image/webp']],
            ['logo.*' => 'اختار صورة اللوجو PNG أو JPG، لحد 4 ميجا.']);
        $file = $request->boolean('remove') ? null : $request->file('logo');
        $this->clients->logo($client, $file ? (string) $file->get() : null, $this->actor());
        return $this->back($file ? 'اللوجو اتحفظ، وهيظهر على فواتير المطعم.' : 'فواتير المطعم رجعت بلوجو GO.');
    }

    private function prepared(bool $ready)
    {
        return $ready ? $this->back('المطعم جاهز. الأونر يقدر يدخل دلوقتي من نفس صفحة الدخول بتاعتك بالإيميل وكلمة السر اللي كتبتهم.')
            : redirect()->route('erp-clients.index')->with('error', 'المطعم اتسجل بس تجهيزه ما كملش. اضغط «كمّل التجهيز» عند اسمه.');
    }

    public function store(Request $request)
    {
        $request->merge(['code' => strtolower(trim((string) $request->input('code')))]);
        $code = $request->validate(['code' => ['required', 'regex:/\A[a-z][a-z0-9-]{1,38}[a-z0-9]\z/', Rule::unique('erp_clients', 'code')]],
            ['code.regex' => 'الكود بحروف إنجليزي صغيرة وأرقام وشرطة بس.', 'code.unique' => 'الكود ده متسجل لعميل تاني.']);
        $secret = $this->clients->create($code + $this->details($request), $this->actor());
        return $this->back('العميل اتضاف. انسخ كود الربط دلوقتي، مش هيظهر تاني.')->with('erp_link_code', $secret);
    }

    public function update(Request $request, int $client)
    {
        $hosted = HostedRestaurants::ready() && \Illuminate\Support\Facades\DB::table('erp_clients')->where('id', $client)->value('hosted');
        $this->clients->update($client, $this->details($request, $client, (bool) $hosted), $this->actor());
        return $this->sent($this->clients->deliver($client), 'البيانات اتحفظت');
    }

    public function suspend(int $client)
    {
        return $this->sent($this->clients->suspend($client, $this->actor()), 'العميل اتوقف');
    }

    public function resume(int $client)
    {
        return $this->sent($this->clients->resume($client, $this->actor()), 'العميل رجع يشتغل');
    }

    public function renew(Request $request, int $client)
    {
        $data = $request->validate(['paid_until' => 'required|date_format:Y-m-d']);
        return $this->sent($this->clients->renew($client, $data['paid_until'], $this->actor()), 'الاشتراك اتجدد سنة');
    }

    public function relink(int $client)
    {
        return $this->back('كود ربط جديد. انسخه دلوقتي، مش هيظهر تاني.')
            ->with('erp_link_code', $this->clients->relink($client, $this->actor()));
    }

    public function deliver(int $client)
    {
        return $this->sent($this->clients->deliver($client), 'الاشتراك اتبعت');
    }

    private function details(Request $request, ?int $client = null, bool $hosted = false): array
    {
        $request->merge(['domain' => strtolower(trim((string) $request->input('domain')))]);
        return $request->validate(['name' => 'required|string|max:120'] + ($hosted ? [] : [
            // A public host name only: never an address with a port, a path, or a number of an inner machine.
            'domain' => ['required', 'max:190', 'regex:/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,24}\z/',
                Rule::unique('erp_clients', 'domain')->ignore($client)],
        ]) + [
            'owner_name' => 'nullable|string|max:120',
            'owner_phone' => 'nullable|string|max:30',
            'yearly_fee' => 'required|integer|min:0|max:10000000',
            'paid_until' => 'required|date_format:Y-m-d',
            'grace_days' => 'required|integer|min:0|max:90',
        ], ['domain.regex' => 'اكتب العنوان من غير https وبدون شرطة، زي sharkawy.example.com.',
            'domain.unique' => 'العنوان ده متسجل لعميل تاني.']);
    }

    private function actor(): int
    {
        return (int) Auth::guard('admin')->id();
    }

    private function sent(bool $arrived, string $message)
    {
        return $arrived ? $this->back($message.'، ووصل لنسخة العميل.')
            : redirect()->route('erp-clients.index')->with('error', $message.' هنا، بس لسه ما وصلش لنسخة العميل. هنحاول تاني كل 5 دقايق.');
    }

    private function back(string $message)
    {
        return redirect()->route('erp-clients.index')->with('success', $message);
    }
}
