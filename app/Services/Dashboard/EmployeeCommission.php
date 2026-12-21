<?php
namespace App\Services\Dashboard;

use App\Services\GoServices\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Employees who serve customers on sale invoices (barbers) and their commission: a share of the month's sales of
 * the invoices they are named on. Sales are the invoice after its discount, before tax, service and delivery.
 */
class EmployeeCommission
{
    public static function ready(): bool {return Schema::hasTable('branch_employee_commissions');}

    /** The terms in force for a month: the latest row from that month or before, or null when none apply. */
    public static function terms(int $employeeId,string $month): ?array
    {
        if(!self::ready())return null;
        $row=DB::table('branch_employee_commissions')->where('employee_id',$employeeId)->where('effective_month','<=',$month)->orderByDesc('effective_month')->first();
        if(!$row||(!$row->serves_invoices&&!(int)$row->rate_bps))return null;
        return ['serves_invoices'=>(bool)$row->serves_invoices,'rate_bps'=>(int)$row->rate_bps,'rate'=>Money::decimal((int)$row->rate_bps),'effective_month'=>$row->effective_month];
    }

    /** "12.5" (percent) to basis points; null for anything that is not 0–100 with at most two decimals. */
    public static function rateBps($percent): ?int
    {
        $percent=trim((string)$percent);if($percent==='')return 0;
        if(!preg_match('/^\d{1,3}(?:\.\d{1,2})?$/D',$percent))return null;
        $bps=Money::minor($percent);return $bps<=10000?$bps:null;
    }

    /** Saves the terms from a month on. Unchanged terms add nothing; a closed month or one before it cannot change. */
    public static function save(int $employeeId,string $branch,string $month,bool $serves,int $rateBps,int $actorId): void
    {
        $prior=DB::table('branch_employee_commissions')->where('employee_id',$employeeId)->where('effective_month','<=',$month)->orderByDesc('effective_month')->first();
        if($prior?((bool)$prior->serves_invoices===$serves&&(int)$prior->rate_bps===$rateBps):(!$serves&&!$rateBps))return;
        abort_if(DB::table('branch_payrolls')->where('employee_id',$employeeId)->where('month','>=',$month)->exists(),409,'لا يمكن تغيير نسبة العمولة لشهر مُقفل أو شهر قبله. اختر شهر سريان لاحقًا.');
        $revision=(int)DB::table('branch_employee_commissions')->where('employee_id',$employeeId)->max('revision')+1;
        DB::table('branch_employee_commissions')->updateOrInsert(['employee_id'=>$employeeId,'effective_month'=>$month],
            ['branch'=>$branch,'serves_invoices'=>$serves,'rate_bps'=>$rateBps,'revision'=>$revision,'actor_id'=>$actorId,'created_at'=>now('UTC'),'updated_at'=>now('UTC')]);
    }

    /** Employees of the branch working on that day who can be named on its sale invoices. */
    public static function servers(string $branch,string $day): array
    {
        if(!self::ready())return [];
        $month=substr($day,0,7);
        $ids=DB::table('branch_employee_commissions')->where('branch',$branch)->where('effective_month','<=',$month)->distinct()->pluck('employee_id')->all();
        if(!$ids)return [];
        $employees=DB::table('branch_employees')->where('branch',$branch)->whereIn('id',$ids)->where('active',true)->where('hired_on','<=',$day)
            ->where(fn($q)=>$q->whereNull('left_on')->orWhere('left_on','>=',$day))->orderBy('name')->get(['id','name']);
        $servers=[];
        $stopped=EmployeeSuspension::covering($employees->pluck('id')->map(fn($id)=>(int)$id)->all(),$day);
        foreach($employees as $employee)if(!isset($stopped[(int)$employee->id])&&(self::terms((int)$employee->id,$month)['serves_invoices']??false))$servers[]=['id'=>(int)$employee->id,'name'=>(string)$employee->name];
        return $servers;
    }

    /** The serving employee for a new sale: required when the branch has any, and one of them. */
    public static function forSale(string $branch,string $day,$employeeId,bool $required): ?array
    {
        $servers=self::servers($branch,$day);
        if($employeeId===null||$employeeId===''){
            abort_if($required&&$servers,422,'اختر الحلاق الذي خدم العميل قبل إنهاء الفاتورة.');
            return null;
        }
        foreach($servers as $server)if($server['id']===(int)$employeeId)return $server;
        abort(422,'الحلاق المختار ليس من موظفي الفرع المتاحين اليوم.');
    }

    /** The month's sales (after discount, before tax) of the branch invoices naming this employee, in piasters. */
    public static function sales(object $employee,string $month): int
    {
        $start=Carbon::createFromFormat('!Y-m',$month,'Africa/Cairo')->startOfMonth()->toDateString();$end=Carbon::parse($start)->endOfMonth()->toDateString();
        $id=(int)$employee->id;$total=0;
        DB::table('takeaway_orders')->where('branch',$employee->branch)->whereBetween('business_date',[$start,$end])
            ->where('context_snapshot','like','%"barber_id":'.$id.',%')->select(['id','subtotal_cents','discount_cents','context_snapshot'])
            ->orderBy('id')->chunk(500,function($orders)use($id,&$total){
                foreach($orders as $order){
                    $context=json_decode((string)$order->context_snapshot,true);
                    if((int)($context['barber_id']??0)===$id)$total+=max(0,(int)$order->subtotal_cents-(int)$order->discount_cents);
                }
            });
        return $total;
    }

    /** The commission part of a month's statement, or null for an employee without commission terms. */
    public static function period(object $employee,string $month): ?array
    {
        $terms=self::terms((int)$employee->id,$month);if(!$terms)return null;
        $sales=self::sales($employee,$month);$commission=intdiv($sales*$terms['rate_bps']+5000,10000);
        return ['commission_rate'=>$terms['rate'],'commission_sales'=>Money::decimal($sales),'commission_sales_cents'=>$sales,
            'commission'=>Money::decimal($commission),'commission_cents'=>$commission];
    }
}
