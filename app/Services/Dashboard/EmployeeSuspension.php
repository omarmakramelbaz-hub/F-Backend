<?php
namespace App\Services\Dashboard;

use Carbon\Carbon;
use Illuminate\Support\Facades\{DB,Schema};

/** Periods an employee is stopped from work (إيقاف): no salary and no attendance until he returns. */
class EmployeeSuspension
{
    public static function ready(): bool {return Schema::hasTable('branch_employee_suspensions');}

    /** The stop that covers this day, if any. */
    public static function on(int $employeeId,string $day): ?object
    {
        if(!self::ready())return null;
        return DB::table('branch_employee_suspensions')->where('employee_id',$employeeId)->where('starts_on','<=',$day)
            ->where(fn($q)=>$q->whereNull('ends_on')->orWhere('ends_on','>=',$day))->orderByDesc('starts_on')->first();
    }

    /** Stops covering this day, by employee id. */
    public static function covering(array $employeeIds,string $day): array
    {
        if(!self::ready()||!$employeeIds)return [];
        $out=[];
        foreach(DB::table('branch_employee_suspensions')->whereIn('employee_id',$employeeIds)->where('starts_on','<=',$day)
            ->where(fn($q)=>$q->whereNull('ends_on')->orWhere('ends_on','>=',$day))->orderBy('starts_on')->get() as $row)$out[(int)$row->employee_id]=$row;
        return $out;
    }

    /** The stop each employee is in on this day or has coming after it (not yet over), by employee id. */
    public static function current(array $employeeIds,string $day): array
    {
        if(!self::ready()||!$employeeIds)return [];
        $out=[];
        foreach(DB::table('branch_employee_suspensions')->whereIn('employee_id',$employeeIds)
            ->where(fn($q)=>$q->whereNull('ends_on')->orWhere('ends_on','>=',$day))->orderByDesc('starts_on')->get() as $row)$out[(int)$row->employee_id]=$row;
        return $out;
    }

    /** Stopped days between $from and $to, both included. */
    public static function days(int $employeeId,string $from,string $to): int
    {
        if(!self::ready()||$to<$from)return 0;
        $total=0;
        foreach(self::periods($employeeId,$from,$to) as [$start,$end])$total+=(int)Carbon::parse($start)->diffInDays(Carbon::parse($end),true)+1;
        return $total;
    }

    /** Stopped dates between $from and $to, as a set of Y-m-d keys. */
    public static function dates(int $employeeId,string $from,string $to): array
    {
        $out=[];
        if(!self::ready()||$to<$from)return $out;
        foreach(self::periods($employeeId,$from,$to) as [$start,$end])
            for($d=Carbon::parse($start);$d->toDateString()<=$end;$d->addDay())$out[$d->toDateString()]=true;
        return $out;
    }

    /** @return array<int,array{0:string,1:string}> each stop clipped to [$from,$to]; stops never overlap. */
    private static function periods(int $employeeId,string $from,string $to): array
    {
        $out=[];
        foreach(DB::table('branch_employee_suspensions')->where('employee_id',$employeeId)->where('starts_on','<=',$to)
            ->where(fn($q)=>$q->whereNull('ends_on')->orWhere('ends_on','>=',$from))->orderBy('starts_on')->get() as $row){
            $start=max($from,substr($row->starts_on,0,10));$end=min($to,$row->ends_on?substr($row->ends_on,0,10):$to);
            if($end>=$start)$out[]=[$start,$end];
        }
        return $out;
    }

    public static function present(?object $row): ?array
    {
        return $row?['id'=>(int)$row->id,'starts_on'=>substr($row->starts_on,0,10),'ends_on'=>$row->ends_on?substr($row->ends_on,0,10):null,
            'reason'=>$row->reason,'revision'=>(int)$row->revision]:null;
    }
}
