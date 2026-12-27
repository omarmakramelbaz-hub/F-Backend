<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Clients\ClientRegistry;
use App\Services\Dashboard\DashboardAccountRole;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** The main owner's page of the restaurants that use GO ERP: their yearly subscription, and stopping or resuming it. */
class ErpClientsController extends Controller
{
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
        return response()->view('admin.erp_clients.index', ['clients' => $this->clients->all()])
            ->header('Cache-Control', 'private, no-store, max-age=0');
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
        $this->clients->update($client, $this->details($request, $client), $this->actor());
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

    private function details(Request $request, ?int $client = null): array
    {
        $request->merge(['domain' => strtolower(trim((string) $request->input('domain')))]);
        return $request->validate([
            'name' => 'required|string|max:120',
            // A public host name only: never an address with a port, a path, or a number of an inner machine.
            'domain' => ['required', 'max:190', 'regex:/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,24}\z/',
                Rule::unique('erp_clients', 'domain')->ignore($client)],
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
