<?php

namespace App\Services\Dashboard;

use App\Models\User;
use App\Support\RequestFacts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** POS authorization uses persisted relationships, never the dashboard's selected-user session. */
class TakeawayAccess
{
    private array $columns = [];

    public function actor($actor): User
    {
        abort_unless($actor && $actor->id, 403);
        if($scope=$this->workspaceScope($actor)){
            $fresh=$scope->actor();$facts=$scope->permissionFacts();
            if($fresh->account_type==='admin'&&empty($fresh->owner_resturant_id))
                abort_unless($facts['super_admin']||in_array('order-list',$facts['names'],true),403);
            return $fresh;
        }
        if($current=app(DesktopDashboardCoreAuthority::class)->currentControllerFacts($actor))return $current['actor'];
        // Read once per page read (RequestFacts): every part of one answer checks the same persisted account.
        $fresh = RequestFacts::remember('takeaway.actor:'.$actor->id, fn () => User::withoutGlobalScopes()->find($actor->id));
        abort_unless($fresh && in_array($fresh->account_type, ['admin', 'vendor', 'resturant_owner', 'delegate'], true), 403);
        if ($fresh->account_type === 'admin' && empty($fresh->owner_resturant_id)) {
            abort_unless($this->superAdmin($fresh) || $this->permission($fresh, 'order-list'), 403);
        }
        return $fresh;
    }

    public function canAccess($actor): bool
    {
        try { return count($this->branches($actor)) > 0; }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) { return false; }
    }

    public function branches($actor): array
    {
        if (! is_object($actor) || empty($actor->id)) return $this->pinFirst($this->readBranches($actor));
        return RequestFacts::remember('takeaway.branches:'.$actor->id, fn () => $this->pinFirst($this->readBranches($actor)));
    }

    // Branches named in config('takeaway.pinned_branches') lead the list, in that order; the rest keep theirs.
    private function pinFirst(array $branches): array
    {
        $rank = array_flip(array_values(array_filter((array) config('takeaway.pinned_branches', []), 'is_string')));
        if (! $rank) return $branches;
        $pinned = fn ($branch) => isset($rank[$branch['value'] ?? '']);
        $first = array_values(array_filter($branches, $pinned));
        usort($first, fn ($a, $b) => $rank[$a['value']] <=> $rank[$b['value']]);
        return array_merge($first, array_values(array_filter($branches, fn ($branch) => ! $pinned($branch))));
    }

    private function readBranches($actor): array
    {
        $actor = $this->actor($actor);
        $workspace=$this->workspaceScope($actor);
        if(($current=app(DesktopDashboardCoreAuthority::class)->currentControllerFacts($actor))&&is_array($current['branches']))
            return $workspace?array_values(array_filter($current['branches'],fn($branch)=>in_array($branch['value'],$workspace->branchGrants(),true))):$current['branches'];
        $result = [];
        if ($this->has('resturants', 'user_id') && $actor->account_type !== 'delegate') {
            $query = DB::table('resturants');
            if ($actor->account_type === 'admin') {
                if (!empty($actor->owner_resturant_id)) $query->where('id', $actor->owner_resturant_id);
            } elseif ($actor->account_type === 'resturant_owner') {
                $parent = (int) ($actor->owner_resturant_id ?? 0);
                $query->where(function ($q) use ($parent) {
                    $q->where('id', $parent);
                    if ($this->has('resturants', 'parent_id')) $q->orWhere('parent_id', $parent);
                });
                if ($parent < 1) $query->whereRaw('1 = 0');
            } else $query->where('user_id', $actor->id);
            foreach ($query->orderBy('id')->get() as $row) $result[] = $this->present('f', $row);
        }
        // GO's catalog and till belong to users.id, not an unrelated profile id.
        if ($this->goReady() && empty($actor->owner_resturant_id) && $actor->account_type !== 'resturant_owner') {
            $query = DB::table('go_stores')->join('users', 'users.id', '=', 'go_stores.user_id')
                ->where('users.app_scope', 'go_partner')->where('users.status', 'accepted')
                ->select('go_stores.*', 'users.account_type');
            $query->addSelect($this->has('users', 'pending_vendor_id') ? 'users.pending_vendor_id' : DB::raw('NULL AS pending_vendor_id'));
            if ($actor->account_type !== 'admin') $query->where('users.id', $actor->id);
            foreach ($query->orderBy('go_stores.user_id')->get() as $row) {
                if ($this->storeOwner($row)) $result[] = $this->present('gs', $row);
            }
        }
        if(config('desktop_dashboard.local')===true&&app(DesktopDashboardCreatedScopes::class)->active()){
            $base=app(DesktopDashboardDevices::class)->baseBranches((object)['id'=>(string)config('desktop_dashboard.device_id')]);
            $result=array_values(array_filter($result,fn($branch)=>in_array($branch['value'],$base,true)));
        }
        if($workspace)$result=array_values(array_filter($result,fn($branch)=>in_array($branch['value'],$workspace->branchGrants(),true)));
        return $result;
    }

    public function branch(string $value, $actor, bool $lock = false): array
    {
        // A locked read is always made again: it belongs to a change being written.
        if ($lock || ! is_object($actor) || empty($actor->id)) return $this->readBranch($value, $actor, $lock);
        return RequestFacts::remember('takeaway.branch:'.$actor->id.':'.$value, fn () => $this->readBranch($value, $actor, false));
    }

    private function readBranch(string $value, $actor, bool $lock): array
    {
        abort_unless(preg_match('/^(f|gs):([1-9][0-9]{0,18})$/D', $value, $match), 404);
        if($workspace=$this->workspaceScope($actor))abort_unless(in_array($value,$workspace->branchGrants(),true),403,'الفرع خارج صلاحيات حساب مساحة العمل.');
        if(config('desktop_dashboard.local')===true&&app(DesktopDashboardCreatedScopes::class)->active())
            abort_unless(in_array($value,app(DesktopDashboardDevices::class)->baseBranches((object)['id'=>(string)config('desktop_dashboard.device_id')]),true),403,'الفرع غير مفعّل للعمليات المالية على هذا الجهاز.');
        $actor = $this->actor($actor);
        $kind = $match[1]; $id = (int) $match[2];
        if ($kind === 'f') {
            abort_unless($this->has('resturants', 'user_id') && $actor->account_type !== 'delegate', 404);
            $query = DB::table('resturants')->where('id', $id);
            if ($lock) $query->lockForUpdate();
            $row = $query->first();
            abort_unless($row, 404);
            $allowed = $this->coversRestaurant($actor, $row);
            // Shubra prepares and collects its stores' orders: an account that covers Shubra works a store's orders too.
            if (!$allowed && FasakhanstaStoreFulfillment::isStoreBranch('f:'.$id)) {
                $shubra = DB::table('resturants')->where('id', FasakhanstaStoreFulfillment::RESTAURANT_ID)->first();
                $allowed = $shubra && $this->coversRestaurant($actor, $shubra);
            }
            abort_unless($allowed, 404);
            return $this->present($kind, $row);
        }
        abort_unless($this->goReady() && empty($actor->owner_resturant_id)
            && $actor->account_type !== 'resturant_owner', 404);
        if ($actor->account_type !== 'admin') abort_unless((int) $actor->id === $id, 404);
        $owner = DB::table('users')->where('id', $id);
        $query = DB::table('go_stores')->where('user_id', $id);
        if ($lock) { $owner->lockForUpdate(); $query->lockForUpdate(); }
        $owner = $owner->first(); $row = $query->first();
        abort_unless($owner && $row && ($owner->app_scope ?? '') === 'go_partner'
            && ($owner->status ?? '') === 'accepted' && $this->storeOwner($owner), 404);
        return $this->present($kind, $row);
    }

    /** Whether the account's own relationship covers this restaurant (its admin, its owner, or its vendor). */
    private function coversRestaurant(User $actor, object $row): bool
    {
        $id = (int) $row->id;
        if ($actor->account_type === 'admin') return empty($actor->owner_resturant_id) || (int) $actor->owner_resturant_id === $id;
        if ($actor->account_type === 'resturant_owner') {
            $parent = (int) ($actor->owner_resturant_id ?? 0);
            return $parent > 0 && ($id === $parent || (int) ($row->parent_id ?? 0) === $parent);
        }
        return (int) $row->user_id === (int) $actor->id;
    }

    public function permissions($actor): array
    {
        $actor = $this->actor($actor);
        if($scope=$this->workspaceScope($actor)){
            $facts=$scope->permissionFacts();$has=fn(string $name)=>$facts['super_admin']||in_array($name,$facts['names'],true);
            $manage=$actor->account_type==='admin'&&($has('order-edit')||$has('order-create'));
            $write=$actor->account_type!=='admin'||!empty($actor->owner_resturant_id)||$manage||$has('order-list');
            return ['can_checkout'=>$write,'can_manage_tables'=>$write,
                'can_manage'=>$actor->account_type==='resturant_owner'||$manage,'can_reprint'=>$this->reprintRole($actor)];
        }
        if($current=app(DesktopDashboardCoreAuthority::class)->currentControllerFacts($actor))return $current['permissions']+['can_reprint'=>$this->reprintRole($actor)];
        $adminManage = $actor->account_type === 'admin' && ($this->superAdmin($actor)
            || $this->permission($actor, 'order-edit') || $this->permission($actor, 'order-create'));
        $adminWrite = $adminManage || ($actor->account_type === 'admin' && $this->permission($actor, 'order-list'));
        // The call-center can operate orders; cash/settings grants remain independent.
        $write = $actor->account_type !== 'admin' || !empty($actor->owner_resturant_id) || $adminWrite;
        return ['can_checkout'=>$write, 'can_manage_tables'=>$write, 'can_manage'=>$actor->account_type === 'resturant_owner' || $adminManage,
            'can_reprint'=>$this->reprintRole($actor)];
    }

    public function canReprintReceipts($actor): bool { return $this->reprintRole($this->actor($actor)); }

    private function reprintRole(User $actor): bool
    {
        return $actor->account_type === 'resturant_owner'
            || ($actor->account_type === 'admin' && empty($actor->owner_resturant_id));
    }

    public function ready(): bool
    {
        return Schema::hasTable('takeaway_tills') && Schema::hasTable('takeaway_orders')
            && Schema::hasTable('takeaway_order_items') && Schema::hasTable('takeaway_till_entries');
    }

    public function has(string $table, string $column): bool
    {
        if (!array_key_exists($table, $this->columns)) $this->columns[$table] = Schema::hasTable($table) ? Schema::getColumnListing($table) : [];
        return in_array($column, $this->columns[$table], true);
    }

    private function storeOwner(object $owner): bool
    {
        if (($owner->account_type ?? '') === 'vendor') return true;
        return ($owner->account_type ?? '') === 'delegate' && !empty($owner->pending_vendor_id)
            && $this->has('pending_vendors', 'profession_key')
            && DB::table('pending_vendors')->where('id', $owner->pending_vendor_id)->where('profession_key', 'store_owner')->exists();
    }

    private function goReady(): bool
    {
        return $this->has('go_stores', 'user_id') && $this->has('users', 'account_type')
            && $this->has('users', 'app_scope') && $this->has('users', 'status');
    }

    private function present(string $kind, object $row): array
    {
        $id = $kind === 'f' ? (int) $row->id : (int) $row->user_id;
        return ['value'=>$kind.':'.$id, 'id'=>$id, 'kind'=>$kind, 'name'=>(string) ($row->name ?? ''),
            'label'=>(string) ($row->name ?? ''), 'address'=>(string) ($row->address ?? ''), 'phone'=>(string) ($row->phone ?? '')];
    }

    private function superAdmin(User $actor): bool
    {
        if($scope=$this->workspaceScope($actor))return $scope->permissionFacts()['super_admin'];
        if ((int) $actor->id === 1) return true;
        return RequestFacts::remember('takeaway.super_admin:'.$actor->id, function () use ($actor) {
            if (!Schema::hasTable('roles') || !Schema::hasTable('model_has_roles')) return false;
            return $actor->roles()->where('guard_name', 'admin')->where('name', 'Super Admin')->exists();
        });
    }

    public function receiverBranch($actor): ?string
    {
        $actor = $this->actor($actor);
        if ($actor->account_type === 'admin' && empty($actor->owner_resturant_id)) return null;
        $branches = $this->branches($actor);
        return count($branches) === 1 && $this->permissions($actor)['can_checkout'] ? $branches[0]['value'] : null;
    }

    private function permission(User $actor, string $name): bool
    {
        if($scope=$this->workspaceScope($actor)){
            $facts=$scope->permissionFacts();return $facts['super_admin']||in_array($name,$facts['names'],true);
        }
        return RequestFacts::remember('takeaway.permission:'.$actor->id.':'.$name, function () use ($actor, $name) {
            // A partially restored database may have no permission catalog yet.
            if (!Schema::hasTable('permissions') || !DB::table('permissions')->where('guard_name', 'admin')->where('name', $name)->exists()) return false;
            return $actor->can($name);
        });
    }
    private function workspaceScope($actor): ?DesktopDashboardWorkspaceScope
    {
        $scope=DesktopDashboardWorkspaceExecutionContext::current();if($scope===null)return null;
        abort_unless($actor&&(int)($actor->id??0)===(int)$scope->actor_id,403,'هوية حساب مساحة العمل لا تطابق العملية.');
        return $scope->revalidated();
    }
}
