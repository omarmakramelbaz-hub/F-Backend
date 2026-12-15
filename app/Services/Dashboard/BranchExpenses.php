<?php
namespace App\Services\Dashboard;

use App\Services\GoServices\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BranchExpenses
{
    public const CATEGORIES=['purchases','electricity','water','gas','packaging','maintenance','transport','fuel','rent','salaries','other'];
    public const METHODS=['cash'];
    private TakeawayAccess $access;
    private ?ExpenseStockPurchases $stockService=null;
    public function __construct(TakeawayAccess $access){$this->access=$access;}
    private function stockPurchases(): ExpenseStockPurchases {return $this->stockService??=app(ExpenseStockPurchases::class);}
    public function permissions($actor): array
    {
        $actor=$this->access->actor($actor);$write=$this->access->permissions($actor)['can_checkout'];
        return ['can_manage_categories'=>app(ExpenseCategories::class)->canCreate($actor),'can_create'=>$write,'can_approve'=>$write&&(($actor->account_type==='admin'&&empty($actor->owner_resturant_id))||$actor->account_type==='resturant_owner')];
    }
    public function ready(): void {abort_unless(Schema::hasTable('branch_expenses')&&Schema::hasTable('branch_expense_commands')&&$this->access->ready(),503,'صفحة المصروفات تحتاج تحديث قاعدة البيانات.');}
    public function pendingCount($actor): int
    {
        abort_unless($this->permissions($actor)['can_approve'],403);
        if(!Schema::hasTable('branch_expenses')||!$this->access->ready())return 0;
        return DB::table('branch_expenses')->whereIn('branch',array_column($this->access->branches($actor),'value'))->where('status','pending')->count();
    }
    public function filters(array $values): array
    {
        $v=Validator::make($values,['branch'=>['required','regex:/^(all|(?:f|gs):[1-9][0-9]{0,18})$/D'],'from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d|after_or_equal:from','category'=>'nullable|string|max:60','categories'=>'nullable|string|max:2000','status'=>'nullable|in:pending,approved,rejected,voided','actor_id'=>'nullable|integer|min:1','search'=>'nullable|string|max:100','page'=>'nullable|integer|min:1'])->validate();
        $v['from']=$v['from']??substr(OperatingDay::date(),0,7).'-01';$v['to']=$v['to']??OperatingDay::date();
        // One item, or several chosen together (comma separated).
        $keys=!empty($v['category'])?[$v['category']]:array_values(array_unique(array_filter(array_map('trim',explode(',',(string)($v['categories']??''))),'strlen')));
        abort_if(count($keys)>30||array_filter($keys,fn($key)=>mb_strlen($key)>60),422,'اختر حتى 30 بند مصروف.');
        $v['category_keys']=$keys;
        abort_if($v['to']<$v['from'],422,'راجع الفترة المطلوبة.');return $v;
    }
    private function scope(array $v,$actor): array
    {
        $this->ready();$actor=$this->access->actor($actor);
        if($v['branch']==='all') {
            abort_unless($actor->account_type==='admin'&&empty($actor->owner_resturant_id),403);
            $branches=$this->access->branches($actor);
        }else $branches=[$this->access->branch($v['branch'],$actor)];
        return [DB::table('branch_expenses')->whereIn('branch',array_column($branches,'value')),$branches];
    }
    private function filtered($query,array $v,array $categoryScopes=[])
    {
        $query->whereBetween('occurred_on',[$v['from'],$v['to']]);
        if(!empty($v['category_keys']))$query->where(function($group)use($categoryScopes){
            foreach($categoryScopes as $branch=>$keys)$group->orWhere(function($scope)use($branch,$keys){$scope->where('branch',$branch)->whereIn('category',$keys);});
        });
        foreach(['status','actor_id'] as $key)if(!empty($v[$key]))$query->where($key,$v[$key]);
        if(!empty($v['search'])){$search=trim($v['search']);$query->where(function($q)use($search){$q->where('description','like','%'.$search.'%')->orWhere('supplier','like','%'.$search.'%');if(preg_match('/(?:EXP-)?([0-9]+)$/i',$search,$m))$q->orWhere('id',(int)$m[1]);});}
        return $query;
    }
    public function listing(array $values,$actor,bool $export=false): array
    {
        $actor=$this->access->actor($actor);
        if(!array_key_exists('branch',$values)&&$actor->account_type==='admin'&&empty($actor->owner_resturant_id))$values['branch']='all';
        $v=$this->filters($values);[$base,$branches]=$this->scope($v,$actor);
        $permissions=$this->permissions($actor);$categoryService=app(ExpenseCategories::class);$branchCategories=[];$categoryCatalog=[];
        foreach($this->access->branches($actor) as $available)$branchCategories[$available['value']]=$categoryService->choices($permissions['can_manage_categories'],$available['value']);
        $choices=['categories'=>[],'active_categories'=>[],'stock_categories'=>[],'category_items'=>[],'category_scope'=>$v['branch']];$categoryScopes=[];
        foreach($branches as $selected){
            $scope=$selected['value'];$categoryCatalog+=$categoryService->catalog($scope);
            foreach(['categories','active_categories','stock_categories'] as $field)$choices[$field]+=$branchCategories[$scope][$field];
            foreach($v['category_keys'] as $key)if(isset($branchCategories[$scope]['categories'][$key]))$categoryScopes[$scope]=array_values(array_unique(array_merge($categoryScopes[$scope]??[],$categoryService->filterKeys($key,$scope))));
        }
        if($v['branch']!=='all')$choices=$branchCategories[$v['branch']];
        foreach($v['category_keys'] as $key)if(!isset($choices['categories'][$key]))throw ValidationException::withMessages(['category'=>__('expenses.category_invalid')]);
        $query=$this->filtered(clone $base,$v,$categoryScopes);
        $total=(clone $query)->count();abort_if($export&&$total>10000,422,'ضيّق الفترة لتصدير حتى ١٠ آلاف مصروف.');$perPage=$export?max(1,$total):max(30,min(500,(int)(clone $query)->where('occurred_on',OperatingDay::date())->count()));/* the day's expenses all on the first page */$last=max(1,(int)ceil($total/$perPage));$page=min((int)($v['page']??1),$last);
        $rows=(clone $query)->orderByDesc('occurred_on')->orderByDesc('id')->offset($export?0:($page-1)*$perPage)->limit($perPage)->get();
        $approved=(clone $base)->where('status','approved');$today=OperatingDay::date();$month=substr(OperatingDay::date(),0,7).'-01';
        $approvedPeriod=(clone $query)->where('status','approved');$sum=(int)(clone $approvedPeriod)->sum('amount_cents');$days=(int)\Carbon\Carbon::parse($v['from'])->diffInDays(\Carbon\Carbon::parse($v['to']),true)+1;
        $categoryTotals=[];
        foreach((clone $approvedPeriod)->select('category')->selectRaw('SUM(amount_cents) AS amount')->groupBy('category')->get() as $group){
            $key=$categoryCatalog[$group->category]['canonical_key']??$group->category;
            $categoryTotals[$key]=($categoryTotals[$key]??0)+(int)$group->amount;
        }
        arsort($categoryTotals);
        $selection=null;
        if(!empty($v['category_keys'])){
            $selection=['total'=>Money::decimal($sum),'count'=>(clone $approvedPeriod)->count(),'pending'=>Money::decimal((int)(clone $query)->where('status','pending')->sum('amount_cents')),'items'=>[]];
            foreach($categoryTotals as $key=>$cents)$selection['items'][]=['key'=>(string)$key,'amount'=>Money::decimal($cents)];
        }
        $topCategory=array_key_first($categoryTotals);$topAmount=$topCategory===null?0:$categoryTotals[$topCategory];
        $names=DB::table('users')->whereIn('id',$rows->pluck('actor_id')->merge($rows->pluck('reviewer_id'))->filter()->unique())->pluck('name','id');
        $namesByBranch=array_column($branches,'name','value');
        $this->stockPurchases()->prime($rows->pluck('id')->all());
        $items=$rows->map(fn($row)=>$this->present($row,$actor,$names[$row->actor_id]??'', $names[$row->reviewer_id]??'', $namesByBranch[$row->branch]??'',$permissions['can_approve'],$branchCategories[$row->branch]['categories']??[]))->all();
        $actors=DB::table('users')->whereIn('id',(clone $base)->select('actor_id'))->orderBy('name')->get(['id','name']);
        return ['success'=>true,'operating_day'=>OperatingDay::metadata(),'items'=>$items,'filters'=>$v,'branches'=>$branches,'permissions'=>$permissions,'actors'=>$actors,'branch_categories'=>$branchCategories,'category_scope'=>$v['branch'],
            'pagination'=>['page'=>$page,'last_page'=>$last,'total'=>$total],
            'summary'=>['today'=>Money::decimal((int)(clone $approved)->where('occurred_on',$today)->sum('amount_cents')),'month'=>Money::decimal((int)(clone $approved)->whereBetween('occurred_on',[$month,$today])->sum('amount_cents')),'period'=>Money::decimal($sum),'average'=>Money::decimal((int)round($sum/$days)),'count'=>(clone $approvedPeriod)->count(),'pending'=>(clone $base)->where('status','pending')->count(),'top_category'=>$topCategory,'top_amount'=>Money::decimal($topAmount),'selection'=>$selection]]+$choices;
    }
    public function show(int $id,$actor): array
    {
        $this->ready();$row=DB::table('branch_expenses')->where('id',$id)->first();abort_unless($row,404);$branch=$this->access->branch($row->branch,$actor);
        $names=DB::table('users')->whereIn('id',array_filter([$row->actor_id,$row->reviewer_id]))->pluck('name','id');
        $item=$this->present($row,$actor,$names[$row->actor_id]??'',$names[$row->reviewer_id]??'',$branch['name'],$this->permissions($actor)['can_approve'],app(ExpenseCategories::class)->options(true,$row->branch));
        $item['history']=DB::table('branch_expense_commands')->where('expense_id',$id)->orderBy('id')->get(['kind','actor_id','revision','snapshot','created_at'])->map(function($r){$r->snapshot=json_decode($r->snapshot,true);unset($r->snapshot['attachment_path'],$r->snapshot['attachment_hash'],$r->snapshot['attachment_mime']);return $r;})->all();
        return ['success'=>true,'expense'=>$item];
    }
    public function attachment(int $id,$actor): array
    {
        $this->show($id,$actor);$row=DB::table('branch_expenses')->where('id',$id)->first();abort_unless($row->attachment_path&&Storage::disk('local')->exists($row->attachment_path),404);
        return ['path'=>$row->attachment_path,'name'=>$row->attachment_name,'mime'=>$row->attachment_mime];
    }
    private function commandRules(): array {return ['branch'=>['required','regex:/^(f|gs):[1-9][0-9]{0,18}$/D'],'idempotency_key'=>'required|uuid','expected_revision'=>'nullable|integer|min:1'];}
    public function save(array $values,$actor,?UploadedFile $file=null): array
    {
        $v=Validator::make($values,$this->commandRules()+['employee_id'=>'nullable|integer|min:1','expense_id'=>'nullable|integer|min:1','occurred_on'=>'required|date_format:Y-m-d|before_or_equal:today','category'=>'required|string|max:60','description'=>'nullable|string|max:500','amount'=>'required|string|max:14','payment_method'=>['required',Rule::in(self::METHODS)],'payment_reference'=>'nullable|string|max:150','supplier'=>'nullable|string|max:150','cost_center'=>'nullable|string|max:150','notes'=>'nullable|string|max:1000','quantity_kg'=>'nullable','approve'=>'nullable|boolean'])->validate();
        abort_if($v['occurred_on']>OperatingDay::date(),422,'لا يمكن تسجيل مصروف ليوم تشغيل مستقبلي.');
        abort_if(!empty($v['expense_id']),403,'تعديل المصروفات المسجلة غير متاح.');
        foreach(['description','payment_reference','supplier','cost_center','notes'] as $field)$v[$field]=trim($v[$field]??'');
        try{$amount=Money::minor($v['amount']);}catch(\InvalidArgumentException $e){throw ValidationException::withMessages(['amount'=>'القيمة غير صالحة.']);}
        if($amount<=0||$amount>100000000)throw ValidationException::withMessages(['amount'=>'القيمة أكبر من صفر وبحد أقصى مليون جنيه.']);
        $this->ready();$actor=$this->access->actor($actor);$this->access->branch($v['branch'],$actor);$permissions=$this->permissions($actor);abort_unless($permissions['can_create'],403);abort_if(($v['approve']??false)&&!$permissions['can_approve'],403);
        $categoryService=app(ExpenseCategories::class);$scopedCatalog=$categoryService->catalog($v['branch']);
        if(!isset($scopedCatalog[$v['category']]))throw ValidationException::withMessages(['category'=>__('expenses.category_invalid')]);
        // An employee's advance from the drawer (an item named «سلف…»): who took it, recorded on the expense (its cost
        // centre) and, once approved, on the employee as an advance taken from his salary.
        if(self::isAdvance($scopedCatalog[$v['category']]['name']??'')){
            // An employee's own advance item («سلفة - name») names him; a general one asks who took it.
            if($named=app(BranchPayroll::class)->advanceItemEmployee($v['branch'],$scopedCatalog[$v['category']]['name']))$v['employee_id']=$named;
            if(empty($v['employee_id']))throw ValidationException::withMessages(['employee_id'=>'اختر الموظف اللي أخد السلفة.']);
            $taker=collect(app(BranchPayroll::class)->advanceEmployees($v['branch']))->firstWhere('id',(int)$v['employee_id']);
            if(!$taker)throw ValidationException::withMessages(['employee_id'=>'الموظف مش من موظفين الفرع الحاليين.']);
            $v['cost_center']='employee:'.$taker['id'];if(trim($v['supplier']??'')==='')$v['supplier']=$taker['name'];
        }else unset($v['employee_id']);
        $oldCommand=DB::table('branch_expense_commands')->where('branch',$v['branch'])->where('actor_id',$actor->id)->where('request_key',$v['idempotency_key'])->first(['snapshot']);
        $legacyReplay=$oldCommand&&empty((json_decode($oldCommand->snapshot,true)??[])['stock_category']);
        if($legacyReplay)unset($v['quantity_kg']);
        else{
            $stock=$this->stockPurchases();$stockCategory=$categoryService->stockCategories($scopedCatalog)[$v['category']]??null;
            // A single-material purchase must use its linked choice. Mixed
            // invoices cannot tell us how much of each material was received.
            if(str_starts_with($v['branch'],'f:')&&!$stockCategory&&in_array($v['category'],['purchases','other'],true)&&($material=$stock->categoryProduct($v['description'])))throw ValidationException::withMessages(['category'=>'اختر بند مشتريات '.ExpenseStockPurchases::CATEGORIES[$material].' وأدخل الكمية '.($stock->unit($material)==='piece'?'بالعدد':'بالكيلو').' لإضافتها إلى البضاعة.']);
            $v=$stock->normalizeQuantity($v,$stockCategory);
            if($stockCategory)$v['stock_category']=$stockCategory;
            else unset($v['quantity_kg'],$v['stock_category']); // Preserve existing non-stock fingerprints.
        }
        $path=null;$keepUpload=false;$attachment=[];
        // A journal/reconciliation transaction can fail after this nested service returns.
        // Immutable private bytes must survive that rollback so the same UUID can retry.
        $enclosed=DB::transactionLevel()>0;
        if($file){Validator::make(['attachment'=>$file],['attachment'=>'required|file|mimes:jpg,jpeg,png,pdf|max:5120'])->validate();$attachment=['attachment_hash'=>hash_file('sha256',$file->getRealPath()),'attachment_name'=>mb_substr(preg_replace('/[\x00-\x1F\x7F\\\\\/]/u','_', $file->getClientOriginalName()),0,200),'attachment_mime'=>$file->getMimeType()];}
        $v['amount']=Money::decimal($amount);$hash=PosServiceTicket::fingerprint(['save',$v,$attachment]);
        try{
            if($file){$path=$enclosed?app(DesktopDashboardExpenseAttachments::class)->store($file,$v,(int)$actor->id):$file->store('branch-expenses','local');abort_unless($path,503,'تعذّر حفظ المرفق.');$attachment['attachment_path']=$path;}
            $result=DB::transaction(function()use($v,$actor,$amount,$hash,$attachment,$permissions){
                if(Schema::hasTable('branch_expense_category_settings'))DB::table('users')->where('id',1)->sharedLock()->first();
                $this->access->branch($v['branch'],$actor,true);if($old=$this->replay($v,$actor,$hash))return $old;
                $row=!empty($v['expense_id'])?DB::table('branch_expenses')->where('branch',$v['branch'])->where('id',$v['expense_id'])->lockForUpdate()->first():null;
                if(!empty($v['expense_id'])){abort_unless($row,404);abort_unless($row->status==='pending',409,'يمكن تعديل المصروف المعلّق فقط.');abort_unless((int)$row->actor_id===(int)$actor->id||$permissions['can_approve'],403);abort_unless((int)($v['expected_revision']??0)===(int)$row->revision,409,'المصروف تغير؛ حدّث الصفحة.');}
                if(!isset(app(ExpenseCategories::class)->options(false,$v['branch'])[$v['category']])&&(!$row||$row->category!==$v['category']))throw ValidationException::withMessages(['category'=>__('expenses.category_deleted')]);
                $data=array_intersect_key($v,array_flip(['branch','occurred_on','category','description','payment_method','payment_reference','supplier','cost_center','notes']));$data+=['amount_cents'=>$amount,'revision'=>$row?(int)$row->revision+1:1,'updated_at'=>now('UTC')];$data=array_merge($data,$attachment);
                if($row){$id=(int)$row->id;DB::table('branch_expenses')->where('id',$id)->update($data);}else $id=DB::table('branch_expenses')->insertGetId($data+['actor_id'=>$actor->id,'status'=>'pending','created_at'=>now('UTC')]);
                $this->stockPurchases()->receive($id,$v,$actor);
                if($v['approve']??false){$fresh=DB::table('branch_expenses')->where('id',$id)->first();$this->postCash($fresh,$actor,-1);$this->advance($fresh,$actor);DB::table('branch_expenses')->where('id',$id)->update(['status'=>'approved','reviewer_id'=>$actor->id,'reviewed_at'=>now('UTC')]);}
                $this->record($v,$actor,$id,$hash,$row?'edit':'create');return $this->show($id,$actor)+['replayed'=>false];
            },3);
            $keepUpload=$path&&!$result['replayed'];return $result;
        }finally{
            // Keep only uploads actually referenced by a committed expense. Old
            // replaced files remain private for the immutable audit snapshots.
            if($path&&!$keepUpload&&!$enclosed)Storage::disk('local')->delete($path);
        }
    }
    public function review(int $id,array $values,$actor): array
    {
        $v=Validator::make($values,$this->commandRules()+['action'=>'required|in:approve,reject,void','reason'=>'nullable|string|max:500'])->validate();$v['reason']=trim($v['reason']??'');
        if($v['action']!=='approve'&&$v['reason']==='')throw ValidationException::withMessages(['reason'=>'اكتب سبب الرفض أو الإلغاء.']);
        $this->ready();$actor=$this->access->actor($actor);abort_unless($this->permissions($actor)['can_approve'],403);$hash=PosServiceTicket::fingerprint([$id,$v]);
        return DB::transaction(function()use($id,$v,$actor,$hash){
            $this->access->branch($v['branch'],$actor,true);if($old=$this->replay($v,$actor,$hash))return $old;
            $row=DB::table('branch_expenses')->where('branch',$v['branch'])->where('id',$id)->lockForUpdate()->first();abort_unless($row,404);
            abort_unless((int)($v['expected_revision']??0)===(int)$row->revision&&$row->status===($v['action']==='void'?'approved':'pending'),409,'حالة المصروف تغيرت؛ حدّث الصفحة.');
            if($v['action']==='approve')abort_unless($row->payment_method==='cash',422,'لا يمكن اعتماد مصروف خارج خزنة الدرج.');
            if($v['action']==='approve'){$this->postCash($row,$actor,-1);$this->advance($row,$actor);}
            elseif($v['action']==='void'){$this->postCash($row,$actor,1);if(preg_match('/^employee:[1-9][0-9]*$/D',(string)($row->cost_center??'')))app(BranchPayroll::class)->voidAdvanceFromExpense($row,(int)$actor->id,$v['reason']);}
            if($v['action']!=='approve')$this->stockPurchases()->reverse($row,$actor);
            DB::table('branch_expenses')->where('id',$id)->update(['status'=>['approve'=>'approved','reject'=>'rejected','void'=>'voided'][$v['action']],'revision'=>(int)$row->revision+1,'reviewer_id'=>$actor->id,'reviewed_at'=>now('UTC'),'review_reason'=>$v['reason'],'updated_at'=>now('UTC')]);
            $this->record($v,$actor,$id,$hash,$v['action']);
            // A void of an expense counted in the latest closed shift corrects that shift, not the next one.
            if($v['action']==='void')app(ShiftAmendment::class)->expenseVoided((int)DB::table('branch_expense_commands')->where('branch',$v['branch'])->where('actor_id',$actor->id)->where('request_key',$v['idempotency_key'])->value('id'),(int)$actor->id);
            return $this->show($id,$actor)+['replayed'=>false];
        },3);
    }
    /** An expense item for employees' advances: its name speaks of an advance («سلفة», «سلف موظفين»…). */
    public static function isAdvance(string $name): bool
    {
        return (bool)preg_match('/سلف/u',$name);
    }
    /** An approved advance expense becomes the employee's advance (see BranchPayroll::advanceFromExpense). */
    private function advance(object $expense,$actor): void
    {
        if(!preg_match('/^employee:([1-9][0-9]*)$/D',(string)($expense->cost_center??''),$m))return;
        $name=app(ExpenseCategories::class)->catalog($expense->branch)[$expense->category]['name']??'';
        if(self::isAdvance($name))app(BranchPayroll::class)->advanceFromExpense($expense,(int)$m[1],(int)$actor->id);
    }
    private function postCash(object $expense,$actor,int $sign): void
    {
        if($expense->payment_method!=='cash')return;$when=now('UTC');
        DB::table('takeaway_tills')->insertOrIgnore(['branch'=>$expense->branch,'balance_cents'=>0,'tax_bps'=>0,'revision'=>1,'created_at'=>$when,'updated_at'=>$when]);
        $till=DB::table('takeaway_tills')->where('branch',$expense->branch)->lockForUpdate()->first();$delta=$sign*(int)$expense->amount_cents;$balance=(int)$till->balance_cents+$delta;
        // Approval records money already spent by the branch, including an
        // overdraft while the recorded drawer cash is awaiting reconciliation.
        abort_unless($balance>=-100000000000&&$balance<=100000000000,409,'رصيد خزنة الفرع خارج الحد المسموح.');
        $requestKey=\Illuminate\Support\Str::uuid()->toString();$kind=$sign<0?'expense':'expense_refund';
        DB::table('takeaway_tills')->where('id',$till->id)->update(['balance_cents'=>$balance,'revision'=>(int)$till->revision+1,'updated_at'=>$when]);
        DB::table('takeaway_till_entries')->insert(['till_id'=>$till->id,'branch'=>$expense->branch,'actor_id'=>$actor->id,'request_key'=>$requestKey,'request_hash'=>PosServiceTicket::fingerprint([$kind,$expense->id]),'kind'=>$kind,'amount_cents'=>$delta,'balance_cents'=>$balance,'business_date'=>OperatingDay::date($when),'note'=>mb_substr(($sign<0?'مصروف ':'عكس مصروف ').'EXP-'.$expense->id.' · '.$expense->description,0,500),'metadata'=>json_encode(['expense_id'=>(int)$expense->id,'occurred_on'=>$expense->occurred_on]),'created_at'=>$when,'updated_at'=>$when]);
    }
    private function replay(array $v,$actor,string $hash): ?array
    {
        $old=DB::table('branch_expense_commands')->where('branch',$v['branch'])->where('actor_id',$actor->id)->where('request_key',$v['idempotency_key'])->first();
        if(!$old)return null;abort_unless(hash_equals($old->request_hash,$hash),409,'رقم العملية مستخدم لبيانات مختلفة.');return $this->show((int)$old->expense_id,$actor)+['replayed'=>true];
    }
    private function record(array $v,$actor,int $id,string $hash,string $kind): void
    {
        $row=DB::table('branch_expenses')->where('id',$id)->first();
        DB::table('branch_expense_commands')->insert(['branch'=>$v['branch'],'actor_id'=>$actor->id,'request_key'=>$v['idempotency_key'],'request_hash'=>$hash,'expense_id'=>$id,'kind'=>$kind,'revision'=>$row->revision,'snapshot'=>json_encode((array)$row+$this->stockPurchases()->present($row),JSON_UNESCAPED_UNICODE),'created_at'=>now('UTC'),'updated_at'=>now('UTC')]);
    }
    private function present(object $row,$actor,string $name,string $reviewer,string $branchName,bool $canApprove,array $categories): array
    {
        $result=(array)$row;unset($result['attachment_path'],$result['attachment_hash'],$result['attachment_mime']);$result['id']=(int)$row->id;$result['revision']=(int)$row->revision;$result['actor_id']=(int)$row->actor_id;
        $result['number']='EXP-'.str_pad((string)$row->id,6,'0',STR_PAD_LEFT);$result['amount']=Money::decimal((int)$row->amount_cents);$result['actor_name']=$name;$result['reviewer_name']=$reviewer;$result['branch_name']=$branchName;
        $result['category_base_name']=$categories[$row->category]??$row->category;
        // When it was recorded, in Cairo time, beside its date.
        $result['recorded_time']=!empty($row->created_at)?\Carbon\Carbon::parse($row->created_at,'UTC')->setTimezone('Africa/Cairo')->format('g:i').' '.(\Carbon\Carbon::parse($row->created_at,'UTC')->setTimezone('Africa/Cairo')->format('A')==='AM'?'ص':'م'):null;
        $branchLabel=trim($branchName)?:$row->branch;
        if(str_starts_with($row->branch,'f:')&&!preg_match('/^فرع(?:\s|$)/u',$branchLabel))$branchLabel='فرع '.$branchLabel;
        $result['category_name']=$result['category_base_name'].' — '.$branchLabel;
        $result['can_edit']=false;
        $result['attachment_url']=$row->attachment_path?route('branch-expenses.attachment',['id'=>$row->id]):null;
        $result['print_url']=null;return $result+$this->stockPurchases()->present($row);
    }
}
