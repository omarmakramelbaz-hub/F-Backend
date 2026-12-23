<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\TakeawayAccess;
use App\Services\Dashboard\TakeawayCatalog;
use App\Services\Dashboard\TakeawayService;
use App\Services\Dashboard\TakeawayVoid;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TakeawayController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(app(TakeawayAccess::class)->canAccess(auth('admin')->user()), 403);
            return $next($request);
        });
    }

    public function index(Request $request, TakeawayAccess $access, TakeawayService $service)
    {
        $values = $request->validate(['branch'=>['nullable','string','regex:/^(?:all|(f|gs):[1-9][0-9]{0,18})$/D']]);
        $actor = $access->actor(auth('admin')->user());
        $branches = $access->branches($actor);
        abort_unless(count($branches), 403);
        $canViewAll = $actor->account_type === 'admin' && empty($actor->owner_resturant_id);
        $selected = $values['branch'] ?? ($canViewAll ? '' : $branches[0]['value']);
        if ($selected === 'all') $selected = '';
        if ($selected !== '') $access->branch($selected, $actor);
        else abort_unless($canViewAll, 403);
        $permissions = $access->permissions($actor);
        $permissions['can_operate'] = $permissions['can_checkout'];
        $urls = [];
        foreach (['catalog','quote','checkout','receipts','till','movements','settings'] as $name) $urls[$name] = route('takeaway.'.$name);
        $urls['daily'] = $urls['receipts']; $urls['register'] = $urls['till'];
        $pos = array_merge($service->summary($selected, $actor), [
            'branches'=>$branches, 'selected_branch'=>$selected, 'cashier'=>['id'=>(int) $actor->id, 'name'=>(string) $actor->name],
            'urls'=>$urls, 'permissions'=>$permissions, 'can_view_all_branches'=>$canViewAll,
        ]);
        return view('admin.takeaway.index', compact('pos'));
    }

    public function catalog(Request $request, TakeawayCatalog $catalog, TakeawayService $service)
    {
        $values = $request->validate($this->branchRules() + ['search'=>'nullable|string|max:100', 'category_id'=>'nullable|integer|min:1',
            'page'=>'nullable|integer|min:1', 'per_page'=>'nullable|integer|min:1|max:100', 'catalog_only'=>'sometimes|boolean']);
        $actor = auth('admin')->user();
        return response()->json(array_merge($catalog->listing($values, $actor), !empty($values['catalog_only'])
            ? $service->catalogSummary($values['branch'], $actor) : $service->summary($values['branch'], $actor)));
    }

    public function quote(Request $request, TakeawayService $service)
    {
        return response()->json($service->quote($request->all(), auth('admin')->user()));
    }

    public function checkout(Request $request, TakeawayService $service)
    {
        return response()->json($service->checkout($request->all(), auth('admin')->user(), [], true));
    }

    public function receipts(Request $request, TakeawayService $service)
    {
        $values = $request->validate(['branch'=>['nullable','string','regex:/^(?:all|(f|gs):[1-9][0-9]{0,18})$/D']] + ['date'=>'nullable|date_format:Y-m-d', 'idempotency_key'=>'nullable|uuid',
            'page'=>'nullable|integer|min:1', 'per_page'=>'nullable|integer|min:1|max:500', 'type'=>'nullable|in:takeaway,dine,phone,app,whatsapp,website']);
        return response()->json($service->receipts($values, auth('admin')->user()));
    }

    public function details(int $id, TakeawayService $service, TakeawayVoid $void)
    {
        $actor = auth('admin')->user();
        $receipt = $service->receipt($id, $actor);
        $voidAction = null;
        if ($void->canVoid($actor)) {
            $blocker = $void->blocker(DB::table('takeaway_orders')->where('id', $id)->first());
            $voidAction = ['url'=>route('takeaway.void', ['id'=>$id]), 'blocker'=>$blocker];
        }
        return view('admin.takeaway.receipt', ['receipt'=>$receipt, 'preview'=>true, 'voidAction'=>$voidAction]);
    }

    /** The owner cancels an invoice recorded by mistake. */
    public function void(Request $request, int $id, TakeawayVoid $void)
    {
        $result = $void->void($id, $request->input('reason'), auth('admin')->user());
        if ($request->expectsJson()) return response()->json($result);
        return response()->view('admin.takeaway.voided', ['result'=>$result]);
    }

    public function print(Request $request, int $id, TakeawayService $service)
    {
        $grant = $request->query('initial_print');
        abort_unless($grant === null || is_string($grant), 403);
        return response()->view('admin.takeaway.receipt', ['receipt'=>$service->printReceipt($id, auth('admin')->user(), $grant)])
            ->header('Cache-Control', 'private, no-store, max-age=0')->header('Referrer-Policy', 'no-referrer');
    }

    public function till(Request $request, TakeawayService $service)
    {
        $values = $request->validate($this->branchRules() + ['date'=>'nullable|date_format:Y-m-d']);
        return response()->json($service->register($values['branch'], auth('admin')->user(), $values['date'] ?? null));
    }

    public function movement(Request $request, TakeawayService $service)
    {
        return response()->json($service->changeRegister($request->all(), auth('admin')->user(), false));
    }

    public function settings(Request $request, TakeawayService $service)
    {
        return response()->json($service->changeRegister($request->all(), auth('admin')->user(), true));
    }

    private function branchRules(): array { return ['branch'=>['required','string','regex:/^(f|gs):[1-9][0-9]{0,18}$/D']]; }
}
