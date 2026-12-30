<?php
namespace App\Services\Dashboard;

use Carbon\Carbon;
use App\Services\GoServices\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Employee accounting is a period ledger; it does not transfer money or alter the POS cash drawer. */
class BranchPayroll
{
    private BranchOperations $ops;
    public function __construct(BranchOperations $ops){$this->ops=$ops;}
    private function employee(int $id,string $branch,bool $lock=false): object
    {
        $q=DB::table('branch_employees')->where('branch',$branch)->where('id',$id);if($lock)$q->lockForUpdate();$row=$q->first();abort_unless($row,404);return $row;
    }
    private function openMonth(int $id,string $month): void {abort_if(DB::table('branch_payrolls')->where('employee_id',$id)->where('month',$month)->exists(),409,'تم إقفال هذا الشهر. لا يمكن تغيير حركاته.');}
    private function walletNumber($value): string
    {
        $value=strtr(trim((string)$value),array_combine(preg_split('//u','٠١٢٣٤٥٦٧٨٩',-1,PREG_SPLIT_NO_EMPTY),range(0,9)));
        $value=preg_replace('/[\s()-]/u','',$value); $value=preg_replace('/^(?:\+20|0020)(1[0125][0-9]{8})$/','0$1',$value);
        abort_unless($value===''||preg_match('/^01[0125][0-9]{8}$/D',$value),422,'أدخل رقم محفظة مصري صحيحًا من 11 رقمًا.');
        return $value;
    }
    public function wallet(array $values,$actor): array
    {
        // Branch wallet phone entry keeps the shared branch-scoped writer.
        $v=Validator::make($values,$this->ops->rules()+['employee_id'=>'required|integer|min:1','wallet_phone'=>'nullable|string|max:30'])->validate();
        $number=$this->walletNumber($v['wallet_phone']??'');
        return $this->ops->write('employee.wallet',$v,$actor,function($branch,$actor)use($v,$number){
            $employee=$this->employee($v['employee_id'],$branch['value'],true); $this->ops->revision($employee,$v);
            DB::table('branch_employees')->where('id',$employee->id)->update(['wallet_phone'=>$number?:null,'revision'=>(int)$employee->revision+1,'actor_id'=>$actor->id,'updated_at'=>now('UTC')]);
            return ['employee'=>(array)$this->employee($employee->id,$branch['value'])];
        });
    }
    public function dailyNotes(array $values,$actor): array
    {
        $v=Validator::make($values,$this->ops->rules()+['employee_id'=>'required|integer|min:1','day'=>'required|date_format:Y-m-d|before_or_equal:today','notes'=>'nullable|string|max:1000'])->validate();
        abort_if($v['day']>OperatingDay::date(),422,'لا يمكن التسجيل ليوم تشغيل مستقبلي.');
        return $this->ops->write('employee.notes',$v,$actor,function($branch,$actor)use($v){
            $employee=$this->employee($v['employee_id'],$branch['value'],true); $this->employmentDay($employee,$v['day']); $this->openMonth($employee->id,substr($v['day'],0,7));
            $old=DB::table('branch_employee_days')->where('employee_id',$employee->id)->where('day',$v['day'])->first(); if($old)$this->ops->revision($old,$v);
            $data=['notes'=>trim($v['notes']??''),'revision'=>$old?(int)$old->revision+1:1,'actor_id'=>$actor->id,'updated_at'=>now('UTC')];
            if($old)DB::table('branch_employee_days')->where('id',$old->id)->update($data);
            else DB::table('branch_employee_days')->insert($data+['branch'=>$branch['value'],'employee_id'=>$employee->id,'day'=>$v['day'],'status'=>'unrecorded','created_at'=>now('UTC')]);
            return ['attendance'=>(array)DB::table('branch_employee_days')->where('employee_id',$employee->id)->where('day',$v['day'])->first()];
        });
    }
    // Central owner/admin employee profiles; branch daily work stays available.
    public function canManageEmployees($actor): bool
    {
        $fresh=$this->ops->access->actor($actor);
        return $fresh->account_type==='admin'&&empty($fresh->owner_resturant_id);
    }
    public function employeeSave(array $values,$actor): array
    {
        abort_unless($this->canManageEmployees($actor),403,'إضافة الموظفين وتعديل بياناتهم متاحان للأونر والأدمن فقط.');
        $v=Validator::make($values,$this->ops->rules()+['employee_id'=>'nullable|integer|min:1','name'=>'required|string|max:100','phone'=>'nullable|string|max:30','wallet_phone'=>'nullable|string|max:30','job_title'=>'required|string|max:100','shift'=>'nullable|string|max:100','hired_on'=>'required|date_format:Y-m-d','left_on'=>'nullable|date_format:Y-m-d|after_or_equal:hired_on','stopped_from'=>'nullable|date_format:Y-m-d','notes'=>'nullable|string|max:1000','active'=>'required|boolean','salary'=>'required|string|max:14','effective_month'=>'required|date_format:Y-m',
            'schedule_type'=>'sometimes|required|in:branch,part_time',
            'attendance_start'=>'required_if:schedule_type,part_time|nullable|date_format:H:i',
            'attendance_end'=>'required_if:schedule_type,part_time|nullable|date_format:H:i',
            'attendance_shift'=>'required_if:schedule_type,part_time|nullable|in:morning,evening',
            'regulation_accepted'=>'sometimes|boolean',
            'regulation_version'=>'sometimes|string|max:20','regulation_hash'=>['sometimes','string','regex:/^[a-f0-9]{64}$/D'],
            'serves_invoices'=>'sometimes|boolean','commission_rate'=>'sometimes|nullable|string|max:6'])->validate();
        // A barber (serves customers on sale invoices) may earn a share of the month's sales of his invoices.
        $commissionTerms=null;
        if(array_key_exists('serves_invoices',$v)||array_key_exists('commission_rate',$v)){
            abort_unless(EmployeeCommission::ready(),503,'يجب تثبيت تحديث عمولة الموظفين أولًا.');
            $rateBps=EmployeeCommission::rateBps($v['commission_rate']??'');
            if($rateBps===null)throw ValidationException::withMessages(['commission_rate'=>'نسبة العمولة رقم من 0 إلى 100 بحد أقصى رقمين عشريين.']);
            $commissionTerms=['serves'=>filter_var($v['serves_invoices']??false,FILTER_VALIDATE_BOOLEAN),'rate_bps'=>$rateBps];
        }
        if(array_key_exists('regulation_accepted',$v)){
            abort_unless(EmployeeIdentity::ready(),503,'يجب تثبيت تحديث بطاقة الموظف أولًا.');
            $v['regulation_accepted']=filter_var($v['regulation_accepted'],FILTER_VALIDATE_BOOLEAN);
            // A queued device command may outlive the regulation it displayed. Never
            // substitute the server's newer text for what the employee actually read.
            if($v['regulation_accepted'])abort_unless(($v['regulation_version']??null)===EmployeeRegulation::VERSION
                &&hash_equals(EmployeeRegulation::sha256(),$v['regulation_hash']??''),422,'نسخة لائحة العمل تغيرت؛ افتح اللائحة الحالية واقرأها قبل تسجيل الموافقة.');
        }
        $scheduleKeys=['schedule_type','attendance_start','attendance_end','attendance_shift'];
        if(array_intersect_key($v,array_flip($scheduleKeys))){
            abort_unless(isset($v['schedule_type']),422,'اختر نوع الدوام عند تعديل مواعيد الموظف.');
            abort_unless(Schema::hasColumns('branch_employees',$scheduleKeys),503,'يجب تثبيت تحديث الدوام الجزئي أولًا.');
            abort_unless(Schema::hasTable('branch_employee_pay_hours'),503,'يجب تثبيت تحديث احتساب ساعات العمل أولًا.');
            if($v['schedule_type']==='part_time'){
                abort_if($v['attendance_start']===$v['attendance_end'],422,'وقت الانصراف يجب أن يختلف عن وقت الحضور.');
                if(empty(trim($v['shift']??'')))$v['shift']='دوام جزئي';
            }else foreach(['attendance_start','attendance_end','attendance_shift'] as $key)$v[$key]=null;
        }
        if(array_key_exists('wallet_phone',$v))$v['wallet_phone']=$this->walletNumber($v['wallet_phone']);
        $v['left_on']=!empty($v['left_on'])?$v['left_on']:null;
        // «متوقف» without a leaving date is a stop (إيقاف) from a day on; without that day his salary would keep counting.
        $stopFrom=null;
        if(!filter_var($v['active'],FILTER_VALIDATE_BOOLEAN)&&!$v['left_on']&&EmployeeSuspension::ready()){
            $stopFrom=$v['stopped_from']??null;
            if(!$stopFrom)throw ValidationException::withMessages(['stopped_from'=>'اكتب يوم بداية الإيقاف، علشان المرتب يقف من يومه.']);
            $v['active']=true;
        }
        $amount=$this->ops->money($v['salary']);foreach(['name','phone','job_title','shift','notes'] as $key)$v[$key]=trim($v[$key]??'');abort_if($v['name']===''||$v['job_title']==='',422,'أدخل اسم الموظف ووظيفته.');
        return $this->ops->write('employee.save',$v,$actor,function($branch,$actor)use($v,$amount,$commissionTerms,$stopFrom){
            abort_unless($this->canManageEmployees($actor),403,'إضافة الموظفين وتعديل بياناتهم متاحان للأونر والأدمن فقط.');
            $row=!empty($v['employee_id'])?$this->employee($v['employee_id'],$v['branch'],true):null;if($row)$this->ops->revision($row,$v);
            $data=array_intersect_key($v,array_flip(['branch','name','phone','wallet_phone','job_title','shift','hired_on','left_on','notes','active','schedule_type','attendance_start','attendance_end','attendance_shift']));$data+=['left_on'=>null,'revision'=>$row?(int)$row->revision+1:1,'actor_id'=>$actor->id,'updated_at'=>now('UTC')];
            // Acceptance keeps its first date for the same regulation version; unticking clears it.
            if(array_key_exists('regulation_accepted',$v)){
                if(!$v['regulation_accepted'])$data+=['regulation_version'=>null,'regulation_accepted_at'=>null,'regulation_accepted_by'=>null];
                elseif(!$row||!EmployeeRegulation::status($row)['current'])
                    $data+=['regulation_version'=>EmployeeRegulation::VERSION,'regulation_accepted_at'=>now('UTC'),'regulation_accepted_by'=>$actor->id];
            }
            if($row){$id=$row->id;DB::table('branch_employees')->where('id',$id)->update($data);}else{$id=DB::table('branch_employees')->insertGetId($data+['created_at'=>now('UTC')]);$this->advanceItem($v['branch'],(int)$id,(string)$data['name']);}
            if(Schema::hasTable('branch_employee_pay_hours')&&(!$row||array_key_exists('schedule_type',$v))){
                $minutes=EmployeePayHours::scheduledMinutes((object)array_merge((array)($row??(object)[]),$data));
                $priorHours=DB::table('branch_employee_pay_hours')->where('employee_id',$id)->where('effective_month','<=',$v['effective_month'])->orderByDesc('effective_month')->first();
                $priorMinutes=$priorHours&&$priorHours->scheduled_minutes!==null?(int)$priorHours->scheduled_minutes:null;
                if(!$row||$priorMinutes!==$minutes){
                    abort_if(DB::table('branch_payrolls')->where('employee_id',$id)->where('month','>=',$v['effective_month'])->exists(),409,'لا يمكن تغيير ساعات شهر مُقفل أو شهر قبله. اختر شهر سريان لاحقًا.');
                    $hoursRevision=(int)DB::table('branch_employee_pay_hours')->where('employee_id',$id)->max('revision')+1;
                    DB::table('branch_employee_pay_hours')->updateOrInsert(['employee_id'=>$id,'effective_month'=>$v['effective_month']],['branch'=>$v['branch'],'scheduled_minutes'=>$minutes,'revision'=>$hoursRevision,'actor_id'=>$actor->id,'created_at'=>now('UTC'),'updated_at'=>now('UTC')]);
                }
            }
            $previous=DB::table('branch_employee_salaries')->where('employee_id',$id)->where('effective_month','<=',$v['effective_month'])->orderByDesc('effective_month')->first();
            if(!$previous||(int)$previous->amount_cents!==$amount){
                abort_if(DB::table('branch_payrolls')->where('employee_id',$id)->where('month','>=',$v['effective_month'])->exists(),409,'لا يمكن تغيير راتب شهر مُقفل أو شهر قبله. اختر تاريخ سريان لاحقًا.');
                DB::table('branch_employee_salaries')->updateOrInsert(['employee_id'=>$id,'effective_month'=>$v['effective_month']],['branch'=>$v['branch'],'amount_cents'=>$amount,'actor_id'=>$actor->id,'created_at'=>now('UTC'),'updated_at'=>now('UTC')]);
            }
            if($commissionTerms)EmployeeCommission::save((int)$id,$v['branch'],$v['effective_month'],$commissionTerms['serves'],$commissionTerms['rate_bps'],(int)$actor->id);
            if($stopFrom)$this->startStop($this->employee($id,$v['branch'],true),$stopFrom,null,$actor);
            return ['employee'=>(array)$this->employee($id,$v['branch'])];
        });
    }
    /**
     * Ends an employee's service (إنهاء الخدمة) on his last working day; nothing is deleted. He stays on the list with
     * his name, card, attendance, movements and salaries, the attendance cell says «انتهت الخدمة» after that day, and
     * his salary accrues through it. Editing him and clearing «تاريخ ترك العمل» brings him back.
     */
    public function employeeRemove(array $values,$actor): array
    {
        abort_unless($this->canManageEmployees($actor),403,'إنهاء خدمة الموظفين متاح للأونر والأدمن فقط.');
        $v=Validator::make($values,$this->ops->rules()+['employee_id'=>'required|integer|min:1','left_on'=>'nullable|date_format:Y-m-d'])->validate();
        $today=OperatingDay::date();$v['left_on']=$v['left_on']??$today;
        abort_if($v['left_on']>$today,422,'آخر يوم شغل لا يكون بعد النهارده.');
        return $this->ops->write('employee.remove',$v,$actor,function($branch,$actor)use($v){
            $employee=$this->employee($v['employee_id'],$branch['value'],true);$last=$v['left_on'];
            abort_if(!$employee->active&&$employee->left_on,422,'خدمة '.$employee->name.' منتهية من يوم '.substr($employee->left_on,0,10).'.');
            abort_if($last<substr($employee->hired_on,0,10),422,'آخر يوم شغل قبل تاريخ تعيين الموظف.');
            $after=Schema::hasTable('branch_employee_days')?DB::table('branch_employee_days')->where('employee_id',$employee->id)->where('day','>',$last)->max('day'):null;
            abort_if($after,422,'للموظف حضور أو غياب مسجل يوم '.substr((string)$after,0,10).'؛ اختار آخر يوم شغل من بعده.');
            // A closed month keeps its salary: the service may end on its last day, not inside it or before it.
            $fullMonth=$last===Carbon::parse($last)->endOfMonth()->toDateString();
            abort_if(DB::table('branch_payrolls')->where('employee_id',$employee->id)->where('month',$fullMonth?'>':'>=',substr($last,0,7))->exists(),409,'شهر آخر يوم شغل أو شهر بعده مُقفل؛ افتح الشهر الأول.');
            if(EmployeeSuspension::ready()){
                DB::table('branch_employee_suspensions')->where('employee_id',$employee->id)->where('starts_on','>',$last)->delete();
                DB::table('branch_employee_suspensions')->where('employee_id',$employee->id)->where(fn($q)=>$q->whereNull('ends_on')->orWhere('ends_on','>',$last))
                    ->update(['ends_on'=>$last,'ended_by'=>$actor->id,'revision'=>DB::raw('revision+1'),'updated_at'=>now('UTC')]);
            }
            DB::table('branch_employees')->where('id',$employee->id)->update(['active'=>false,'left_on'=>$last,'revision'=>(int)$employee->revision+1,'updated_at'=>now('UTC')]);
            return ['ended'=>true,'removed'=>false,'message'=>'تم إنهاء خدمة '.$employee->name.' من بعد يوم '.$last.'. اسمه وبياناته وحساباته محفوظة.'];
        });
    }
    /** Stops an employee from work (إيقاف) from a day on: no salary and no attendance until he returns. */
    public function suspend(array $values,$actor): array
    {
        abort_unless($this->canManageEmployees($actor),403,'إيقاف الموظفين متاح للأونر والأدمن فقط.');
        abort_unless(EmployeeSuspension::ready(),503,'يجب تثبيت تحديث إيقاف الموظفين أولًا.');
        $v=Validator::make($values,$this->ops->rules()+['employee_id'=>'required|integer|min:1','starts_on'=>'nullable|date_format:Y-m-d','reason'=>'nullable|string|max:255'])->validate();
        $v['starts_on']=$v['starts_on']??OperatingDay::date();$v['reason']=trim($v['reason']??'')?:null;
        return $this->ops->write('employee.suspend',$v,$actor,function($branch,$actor)use($v){
            $employee=$this->employee($v['employee_id'],$branch['value'],true);$start=$v['starts_on'];
            $this->startStop($employee,$start,$v['reason'],$actor);
            return ['suspended'=>true,'message'=>'تم إيقاف '.$employee->name.' من يوم '.$start.'. مرتبه متوقف لحد ما يرجع للعمل.'];
        });
    }
    /** Records the stop. One marked «متوقف» the old way, with no day, gets his day here and counts as stopped from it. */
    private function startStop(object $employee,string $start,?string $reason,$actor): void
    {
        abort_if($employee->left_on&&(!$employee->active||substr($employee->left_on,0,10)<$start),422,'خدمة الموظف منتهية؛ لا يمكن إيقافه.');
        abort_if($start<substr($employee->hired_on,0,10),422,'يوم الإيقاف قبل تاريخ تعيين الموظف.');
        abort_if(DB::table('branch_employee_suspensions')->where('employee_id',$employee->id)->where(fn($q)=>$q->whereNull('ends_on')->orWhere('ends_on','>=',$start))->exists(),422,'الموظف موقوف بالفعل.');
        $this->openMonth($employee->id,substr($start,0,7));
        $after=DB::table('branch_employee_days')->where('employee_id',$employee->id)->where('day','>=',$start)->max('day');
        abort_if($after,422,'للموظف حضور أو غياب مسجل يوم '.substr((string)$after,0,10).'؛ اختار يوم الإيقاف من بعده.');
        DB::table('branch_employee_suspensions')->insert(['branch'=>$employee->branch,'employee_id'=>$employee->id,'starts_on'=>$start,'ends_on'=>null,'reason'=>$reason,
            'revision'=>1,'actor_id'=>$actor->id,'created_at'=>now('UTC'),'updated_at'=>now('UTC')]);
        DB::table('branch_employees')->where('id',$employee->id)->update(['active'=>true,'revision'=>(int)$employee->revision+1,'updated_at'=>now('UTC')]);
    }
    /** Brings a stopped employee back (إرجاع للعمل) from a day on; his salary counts again from that day. */
    public function reinstate(array $values,$actor): array
    {
        abort_unless($this->canManageEmployees($actor),403,'إرجاع الموظفين للعمل متاح للأونر والأدمن فقط.');
        abort_unless(EmployeeSuspension::ready(),503,'يجب تثبيت تحديث إيقاف الموظفين أولًا.');
        $v=Validator::make($values,$this->ops->rules()+['employee_id'=>'required|integer|min:1','returns_on'=>'nullable|date_format:Y-m-d'])->validate();
        $v['returns_on']=$v['returns_on']??OperatingDay::date();
        return $this->ops->write('employee.reinstate',$v,$actor,function($branch,$actor)use($v){
            $employee=$this->employee($v['employee_id'],$branch['value'],true);$back=$v['returns_on'];
            $stop=DB::table('branch_employee_suspensions')->where('employee_id',$employee->id)->whereNull('ends_on')->lockForUpdate()->first();
            abort_unless($stop,422,'الموظف مش موقوف.');$start=substr($stop->starts_on,0,10);
            abort_if($back<$start,422,'يوم الرجوع قبل يوم الإيقاف ('.$start.').');
            $this->openMonth($employee->id,substr($back,0,7));
            if($back===$start)DB::table('branch_employee_suspensions')->where('id',$stop->id)->delete();
            else DB::table('branch_employee_suspensions')->where('id',$stop->id)->update(['ends_on'=>Carbon::parse($back)->subDay()->toDateString(),'ended_by'=>$actor->id,'revision'=>(int)$stop->revision+1,'updated_at'=>now('UTC')]);
            DB::table('branch_employees')->where('id',$employee->id)->update(['revision'=>(int)$employee->revision+1,'updated_at'=>now('UTC')]);
            return ['reinstated'=>true,'message'=>'رجع '.$employee->name.' للعمل من يوم '.$back.'.'];
        });
    }
    public function canManageAttendance($actor): bool {return $this->canVoidEntries($actor);}
    public function canAddBonus($actor): bool {return $this->canVoidEntries($actor);}
    private function attendanceReady(): void {abort_unless(Schema::hasTable('branch_attendance_rules'),503,'يجب تثبيت تحديث الحضور أولًا.');}
    private function ruleData(object $r): array
    {
        return ['starts_at'=>substr($r->starts_at,0,5),'ends_at'=>substr($r->ends_at,0,5),
            'late_half_hour'=>Money::decimal((int)$r->late_half_hour_cents),'early_half_hour'=>Money::decimal((int)$r->early_half_hour_cents),
            'absence'=>Money::decimal((int)$r->absence_cents),'revision'=>(int)$r->revision];
    }
    public function saveAttendanceRules(array $values,$actor): array
    {
        if(($values['setting']??null)==='work_hours')return $this->saveWorkHours($values,$actor);
        abort_unless($this->canManageAttendance($actor),403,'إعداد مواعيد الحضور والخصومات متاح للأونر فقط.');$this->attendanceReady();
        $rules=$this->ops->rules()+['absence'=>'required|string|max:14'];
        foreach(['morning','evening'] as $shift){
            $rules[$shift.'_start']='required|date_format:H:i';$rules[$shift.'_end']='required|date_format:H:i';
            $rules[$shift.'_late']='required|string|max:14';$rules[$shift.'_early']='required|string|max:14';
        }
        $v=Validator::make($values,$rules)->validate();$amounts=['absence'=>$this->ops->money($v['absence'])];
        foreach(['morning','evening'] as $shift){
            abort_if($v[$shift.'_start']===$v[$shift.'_end'],422,'وقت الانصراف يجب أن يختلف عن وقت الحضور.');
            foreach(['late','early'] as $kind)$amounts[$shift.'_'.$kind]=$this->ops->money($v[$shift.'_'.$kind]);
        }
        return $this->ops->write('employee.attendance_rules',$v,$actor,function($branch,$actor)use($v,$amounts){
            $old=DB::table('branch_attendance_rules')->where('branch',$v['branch'])->where('shift','morning')->first();
            if($old)$this->ops->revision($old,$v);
            $revision=$old?(int)$old->revision+1:1;
            foreach(['morning','evening'] as $shift){
                $q=DB::table('branch_attendance_rules')->where('branch',$v['branch'])->where('shift',$shift);
                $data=['starts_at'=>$v[$shift.'_start'],'ends_at'=>$v[$shift.'_end'],
                    'late_half_hour_cents'=>$amounts[$shift.'_late'],'early_half_hour_cents'=>$amounts[$shift.'_early'],
                    'absence_cents'=>$amounts['absence'],'revision'=>$revision,'actor_id'=>$actor->id,'updated_at'=>now('UTC')];
                if($q->exists())$q->update($data);else $q->insert($data+['branch'=>$v['branch'],'shift'=>$shift,'created_at'=>now('UTC')]);
            }
            return ['revision'=>$revision];
        });
    }
    public function saveWorkHours(array $values,$actor): array
    {
        abort_unless($this->canManageAttendance($actor),403,'إعداد ساعات العمل اليومية متاح للأونر فقط.');
        abort_unless(Schema::hasTable('branch_work_hours')&&Schema::hasTable('branch_employee_pay_hours'),503,'يجب تثبيت تحديث احتساب ساعات العمل أولًا.');
        $v=Validator::make($values,$this->ops->rules()+['setting'=>'required|in:work_hours','effective_month'=>'required|date_format:Y-m','work_hours'=>'required|string|max:8'])->validate();
        $minutes=EmployeePayHours::parseWorkHours($v['work_hours']);
        return $this->ops->write('employee.work_hours',$v,$actor,function($branch,$actor)use($v,$minutes){
            $old=DB::table('branch_work_hours')->where('branch',$v['branch'])->where('effective_month','<=',$v['effective_month'])->orderByDesc('effective_month')->first();
            if($old)$this->ops->revision($old,$v);else abort_if(!empty($v['expected_revision']),409,'إعداد ساعات العمل تغير؛ راجعه مجددًا.');
            abort_if(DB::table('branch_payrolls')->where('branch',$v['branch'])->where('month','>=',$v['effective_month'])->exists(),409,'لا يمكن تغيير ساعات شهر به رواتب مُقفلة أو شهر قبله. اختر شهر سريان لاحقًا.');
            $revision=(int)DB::table('branch_work_hours')->where('branch',$v['branch'])->max('revision')+1;
            DB::table('branch_work_hours')->updateOrInsert(['branch'=>$v['branch'],'effective_month'=>$v['effective_month']],['full_time_minutes'=>$minutes,'revision'=>$revision,'actor_id'=>$actor->id,'created_at'=>now('UTC'),'updated_at'=>now('UTC')]);
            return ['work_hours'=>EmployeePayHours::branch($v['branch'],$v['effective_month'])];
        });
    }
    private function synchronizeDeductions(object $employee,string $day,array $wanted,$actor): void
    {
        foreach(['late','early','absence','leave'] as $kind){
            $source='attendance.'.$kind;$q=DB::table('branch_employee_entries')->where('employee_id',$employee->id)->where('day',$day)->where('source_key',$source);
            $old=$q->first();$deduction=$wanted[$kind]??null;
            if(!$deduction||$deduction['amount']<=0){
                if($old&&!$old->voided_at)$q->update(['voided_at'=>now('UTC'),'voided_by'=>$actor->id,'void_reason'=>'تغيرت حالة الحضور؛ لم يعد هذا الخصم مستحقًا.','revision'=>(int)$old->revision+1,'updated_at'=>now('UTC')]);
                continue;
            }
            // An explicit Owner cancellation remains cancelled when a punch is repeated.
            if($old&&$old->voided_at&&$old->void_reason!=='تغيرت حالة الحضور؛ لم يعد هذا الخصم مستحقًا.')continue;
            if($old&&!$old->voided_at&&(int)$old->amount_cents===$deduction['amount']&&$old->notes===$deduction['notes'])continue;
            $data=['amount_cents'=>$deduction['amount'],'reason'=>$deduction['reason'],'notes'=>$deduction['notes'],
                'voided_at'=>null,'voided_by'=>null,'void_reason'=>null,'revision'=>$old?(int)$old->revision+1:1,'actor_id'=>$actor->id,'updated_at'=>now('UTC')];
            if($old)$q->update($data);else $q->insert($data+['branch'=>$employee->branch,'employee_id'=>$employee->id,'day'=>$day,'kind'=>'deduction','source_key'=>$source,'created_at'=>now('UTC')]);
        }
    }
    /**
     * $punchedAt is set only for a punch, leave or absence an enrolled GO ERP desktop device recorded, possibly while
     * offline: its time replaces the server clock, the page revision is not needed, and an automatic absence recorded only
     * because the device's record had not reached the server before the deadline is replaced. The dashboard itself always
     * uses server time.
     */
    public function attendance(array $values,$actor,?Carbon $punchedAt=null): array
    {
        $this->attendanceReady();
        $v=Validator::make($values,$this->ops->rules()+['employee_id'=>'required|integer|min:1','day'=>'required|date_format:Y-m-d',
            'status'=>'required|in:morning,evening,part_time,preapproved_leave,unauthorized_absence','action'=>'required|in:check_in,check_out,set_status',
            'check_in'=>'prohibited','check_out'=>'prohibited','checked_in_at'=>'prohibited','checked_out_at'=>'prohibited','notes'=>'nullable|string|max:1000'])->validate();
        abort_if($v['day']>OperatingDay::date(),422,'لا يمكن تسجيل الحضور ليوم مستقبلي.');
        return $this->ops->write('employee.attendance',$v,$actor,function($branch,$actor)use($v,$punchedAt){
            $employee=$this->employee($v['employee_id'],$v['branch'],true);$this->employmentDay($employee,$v['day']);
            if($stop=EmployeeSuspension::on((int)$employee->id,$v['day']))abort(422,'الموظف موقوف عن العمل من يوم '.substr($stop->starts_on,0,10).'؛ ارجعه للعمل الأول.');
           $this->openMonth($employee->id,substr($v['day'],0,7));
            $old=DB::table('branch_employee_days')->where('employee_id',$employee->id)->where('day',$v['day'])->first();if($old&&!$punchedAt)$this->ops->revision($old,$v);
            $status=$v['status'];$present=in_array($status,['morning','evening','part_time'],true);$clock=$punchedAt?$punchedAt->copy()->setTimezone('Africa/Cairo'):now('Africa/Cairo');
            if($punchedAt&&$old&&$old->status==='unauthorized_absence'&&($present?$v['action']==='check_in':$v['action']==='set_status')){
                $recorded=json_decode($old->attendance_rule_snapshot??'',true)?:[];
                // The absence was recorded automatically because this punch (or leave or absence) had not reached the server before the deadline.
                if(!empty($recorded['automatically_recorded'])&&!empty($recorded['automatic_absence_deadline'])
                    &&$clock->lessThan(Carbon::parse($recorded['automatic_absence_deadline'],'UTC')))
                    $old=(object)array_merge((array)$old,['status'=>'unrecorded','attendance_rule_snapshot'=>null,
                        'check_in'=>null,'check_out'=>null,'checked_in_at'=>null,'checked_out_at'=>null]);
            }
            if($old&&$old->status!=='unrecorded'){
                abort_unless($old->status===$status,409,'تم تثبيت حالة الحضور لهذا اليوم؛ لا يمكن تغييرها بعد التسجيل.');
                // A retry returns the original punch/status without changing its time, ledger or notes.
                if(($v['action']==='check_in'&&$present&&$old->checked_in_at)
                    ||($v['action']==='check_out'&&$present&&$old->checked_out_at)
                    ||($v['action']==='set_status'&&!$present))return ['attendance'=>(array)$old];
            }
            $snapshot=$old&&$old->status===$status?json_decode($old->attendance_rule_snapshot??'',true):null;
            if(!$snapshot){
                $partTime=($employee->schedule_type??'branch')==='part_time';
                if($present)abort_unless(($status==='part_time')===$partTime,422,$partTime?'اختر حضور دوام جزئي لهذا الموظف.':'هذا الموظف يتبع مواعيد الفرع؛ اختر حضور صباحًا أو مساءً.');
                if($partTime)abort_unless($employee->attendance_start&&$employee->attendance_end&&in_array($employee->attendance_shift,['morning','evening'],true),422,'أكمل مواعيد الدوام الجزئي في بيانات الموظف.');
                $shift=$partTime?$employee->attendance_shift:($present?$status:(in_array($employee->shift,['evening','مسائي','مساء'],true)?'evening':'morning'));
                $rule=DB::table('branch_attendance_rules')->where('branch',$v['branch'])->where('shift',$shift)->first();
                abort_unless($rule||$status==='preapproved_leave',422,'يجب أن يحدد الأونر مواعيد وخصومات هذا الفرع أولًا.');
                $snapshot=$rule?EmployeeAttendanceRules::forEmployee($rule,$employee,$v['day']):[];
            }
            $in=null;$out=null;
            if($present){
                abort_unless(in_array($v['action'],['check_in','check_out'],true),422,'اختر تسجيل الحضور أو الانصراف.');
                $wasPresent=$old&&in_array($old->status,['morning','evening','part_time'],true);
                $in=$wasPresent?$old->checked_in_at:null;$out=$wasPresent?$old->checked_out_at:null;
                if($v['action']==='check_in'){
                    abort_unless($v['day']===OperatingDay::date($clock),422,'تسجيل الحضور يتم ليوم التشغيل الحالي من 6 صباحًا إلى 6 صباحًا بتوقيت مصر.');
                    $in=$in?:$clock->copy()->utc()->toDateTimeString();
                }else{
                    abort_unless($wasPresent&&$old->status===$status&&$in,422,'سجّل حضور الموظف أولًا.');
                    $endDay=OperatingDay::date(Carbon::parse($snapshot['scheduled_end'],'UTC'));
                    abort_unless(in_array(OperatingDay::date($clock),[$v['day'],$endDay],true),422,'تسجيل الانصراف متاح خلال يوم الوردية فقط.');
                    $out=$out?:$clock->copy()->utc()->toDateTimeString();
                    abort_if($out<$in,422,'وقت الانصراف يسبق الحضور.');
                }
            }else abort_unless($v['action']==='set_status',422,'اختر حالة الإجازة أو الغياب.');
            $salary=DB::table('branch_employee_salaries')->where('employee_id',$employee->id)->where('effective_month','<=',substr($v['day'],0,7))->orderByDesc('effective_month')->first();
            abort_if($status==='preapproved_leave'&&!$salary,422,'سجّل راتب الموظف لحساب قيمة يوم الإجازة.');
            if($status==='preapproved_leave'&&!isset($snapshot['leave_salary_cents'])){
                $snapshot['leave_salary_cents']=(int)$salary->amount_cents;$snapshot['leave_month_days']=Carbon::parse($v['day'],'Africa/Cairo')->daysInMonth;
            }
            $wanted=EmployeeAttendanceRules::deductions($status,$snapshot,$in,$out,$snapshot['leave_salary_cents']??0,$snapshot['leave_month_days']??30);
            $data=['branch'=>$v['branch'],'status'=>$status,'checked_in_at'=>$in,'checked_out_at'=>$out,
                'check_in'=>$in?Carbon::parse($in,'UTC')->setTimezone('Africa/Cairo')->format('H:i:s'):null,
                'check_out'=>$out?Carbon::parse($out,'UTC')->setTimezone('Africa/Cairo')->format('H:i:s'):null,
                'attendance_rule_snapshot'=>json_encode($snapshot,JSON_UNESCAPED_UNICODE),
                'notes'=>array_key_exists('notes',$v)?trim($v['notes']):($old->notes??''),
                'revision'=>$old?(int)$old->revision+1:1,'actor_id'=>$actor->id,'updated_at'=>now('UTC')];
            if($old)DB::table('branch_employee_days')->where('id',$old->id)->update($data);
            else DB::table('branch_employee_days')->insert($data+['employee_id'=>$employee->id,'day'=>$v['day'],'created_at'=>now('UTC')]);
            $this->synchronizeDeductions($employee,$v['day'],$wanted,$actor);
            return ['attendance'=>(array)DB::table('branch_employee_days')->where('employee_id',$employee->id)->where('day',$v['day'])->first()];
        });
    }
    private function employmentDay(object $employee,string $day): void {abort_if($day<$employee->hired_on||($employee->left_on&&$day>$employee->left_on),422,'التاريخ خارج فترة عمل الموظف.');}
    public function entry(array $values,$actor): array
    {
        // Owner-only bonus creation, including idempotent retries.
        if(($values['kind']??null)==='bonus')abort_unless($this->canVoidEntries($actor),403,'إضافة المكافآت متاحة للأونر فقط.');
        $v=Validator::make($values,$this->ops->rules()+['employee_id'=>'required|integer|min:1','day'=>'required|date_format:Y-m-d|before_or_equal:today','kind'=>'required|in:bonus,deduction,advance','amount'=>'required|string|max:14','reason'=>'required|string|max:500','notes'=>'nullable|string|max:1000'])->validate();$amount=$this->ops->money($v['amount'],false);abort_if(trim($v['reason'])==='',422,'اكتب سبب الحركة.');
        abort_if($v['day']>OperatingDay::date(),422,'لا يمكن التسجيل ليوم تشغيل مستقبلي.');
        abort_unless($v['kind']!=='bonus'||$this->canAddBonus($actor),403,'إضافة المكافآت متاحة للأونر فقط.');
        return $this->ops->write('employee.entry',$v,$actor,function($branch,$actor)use($v,$amount){
            if($v['kind']==='bonus')abort_unless($this->canVoidEntries($actor),403,'إضافة المكافآت متاحة للأونر فقط.');
            $employee=$this->employee($v['employee_id'],$v['branch'],true);$this->employmentDay($employee,$v['day']);$this->openMonth($employee->id,substr($v['day'],0,7));
            $id=DB::table('branch_employee_entries')->insertGetId(['branch'=>$v['branch'],'employee_id'=>$employee->id,'day'=>$v['day'],'kind'=>$v['kind'],'amount_cents'=>$amount,'reason'=>trim($v['reason']),'notes'=>trim($v['notes']??''),'actor_id'=>$actor->id,'revision'=>1,'created_at'=>now('UTC'),'updated_at'=>now('UTC')]);
            return ['entry'=>(array)DB::table('branch_employee_entries')->where('id',$id)->first()];
        });
    }
    /**
     * A new employee gets his own advance item in the branch's expenses («سلفة - name»): an expense of it is his advance
     * from the drawer. Never stops adding the employee (an item by that name may already exist, or expenses be off).
     */
    private function advanceItem(string $branch,int $employeeId,string $name): void
    {
        try{
            $owner=\App\Models\User::withoutGlobalScopes()->find(1);if(!$owner||!Schema::hasTable('branch_expense_categories'))return;
            $key=md5('employee-advance-item|'.$employeeId);$uuid=substr($key,0,8).'-'.substr($key,8,4).'-4'.substr($key,13,3).'-8'.substr($key,17,3).'-'.substr($key,20,12);
            DB::transaction(fn()=>app(ExpenseCategories::class)->save(['action'=>'create','branch'=>$branch,'name'=>mb_substr(self::advanceItemName($name),0,80),'idempotency_key'=>$uuid],$owner));
        }catch(\Throwable $error){report($error);}
    }
    public static function advanceItemName(string $employee): string {return 'سلفة - '.trim($employee);}
    /** The employee an advance item names («سلفة - name»), when exactly one current employee of the branch has that name. */
    public function advanceItemEmployee(string $branch,string $item): ?int
    {
        if(!preg_match('/^\s*سلف[ةه]?\s*[-–—:]\s*(.+?)\s*$/u',$item,$m))return null;
        $named=array_values(array_filter($this->advanceEmployees($branch),fn($e)=>trim($e['name'])===$m[1]));
        return count($named)===1?$named[0]['id']:null;
    }
    /** The branch's employees an advance can be paid to today (the expenses page's list). */
    public function advanceEmployees(string $branch): array
    {
        $today=OperatingDay::date();
        return DB::table('branch_employees')->where('branch',$branch)->where('hired_on','<=',$today)
            ->where(fn($q)=>$q->whereNull('left_on')->orWhere('left_on','>=',$today))->where('active',true)->orderBy('name')
            ->get(['id','name','job_title'])->map(fn($r)=>['id'=>(int)$r->id,'name'=>(string)$r->name,'job_title'=>(string)($r->job_title??'')])->all();
    }
    /**
     * An advance paid from the drawer (an approved expense of an advance item) is the employee's advance: it is taken
     * from his salary like one recorded on the employees page. Inside the expense's transaction; once per expense.
     */
    public function advanceFromExpense(object $expense,int $employeeId,int $actorId): int
    {
        $marker='expense:'.$expense->id;
        $old=DB::table('branch_employee_entries')->where('branch',$expense->branch)->where('kind','advance')->where('notes',$marker)->whereNull('voided_at')->first();
        if($old)return (int)$old->id;
        $employee=$this->employee($employeeId,$expense->branch,true);$this->employmentDay($employee,$expense->occurred_on);$this->openMonth($employee->id,substr($expense->occurred_on,0,7));
        return DB::table('branch_employee_entries')->insertGetId(['branch'=>$expense->branch,'employee_id'=>$employee->id,'day'=>$expense->occurred_on,'kind'=>'advance',
            'amount_cents'=>(int)$expense->amount_cents,'reason'=>'سلفة من خزنة الدرج EXP-'.str_pad((string)$expense->id,6,'0',STR_PAD_LEFT),'notes'=>$marker,
            'actor_id'=>$actorId,'created_at'=>now('UTC'),'updated_at'=>now('UTC')]);
    }
    /** The expense was cancelled after its approval: its advance is cancelled too (kept, marked void, with the reason). */
    public function voidAdvanceFromExpense(object $expense,int $actorId,string $reason): void
    {
        if(!Schema::hasTable('branch_employee_entries'))return;
        $entry=DB::table('branch_employee_entries')->where('branch',$expense->branch)->where('kind','advance')->where('notes','expense:'.$expense->id)->whereNull('voided_at')->lockForUpdate()->first();
        if(!$entry)return;
        $this->openMonth($entry->employee_id,substr($entry->day,0,7));
        DB::table('branch_employee_entries')->where('id',$entry->id)->update(['voided_at'=>now('UTC'),'voided_by'=>$actorId,'void_reason'=>mb_substr('إلغاء المصروف: '.$reason,0,500),
            'revision'=>(int)$entry->revision+1,'updated_at'=>now('UTC')]);
    }
    private function canVoidEntries($actor): bool
    {
        $owner=$this->ops->access->actor($actor);
        // The installation's primary owner is persisted user 1; copied admin roles do not grant this action.
        return (int)$owner->id===1&&$owner->account_type==='admin'&&empty($owner->owner_resturant_id);
    }
    public function voidEntry(array $values,$actor): array
    {
        abort_unless($this->canVoidEntries($actor),403,\App\Support\Client::text('إلغاء الحركة متاح لحساب الأونر فسخانينجا فقط.'));
        $v=Validator::make($values,$this->ops->rules()+['entry_id'=>'required|integer|min:1','reason'=>'required|string|max:500'])->validate();abort_if(trim($v['reason'])==='',422,'اكتب سبب إلغاء الحركة.');
        return $this->ops->write('employee.void',$v,$actor,function($branch,$actor)use($v){
            $row=DB::table('branch_employee_entries')->where('branch',$v['branch'])->where('id',$v['entry_id'])->lockForUpdate()->first();abort_unless($row,404);$this->ops->revision($row,$v);abort_if($row->voided_at,409);$this->openMonth($row->employee_id,substr($row->day,0,7));
            DB::table('branch_employee_entries')->where('id',$row->id)->update(['voided_at'=>now('UTC'),'voided_by'=>$actor->id,'void_reason'=>trim($v['reason']),'revision'=>(int)$row->revision+1,'updated_at'=>now('UTC')]);return ['entry_id'=>(int)$row->id];
        });
    }
    public function statement(array $values,$actor): array
    {
        $v=Validator::make($values,['branch'=>'required|string|max:30','employee_id'=>'required|integer|min:1','month'=>'required|date_format:Y-m'])->validate();$this->ops->branches($v['branch'],$actor);$employee=$this->employee($v['employee_id'],$v['branch']);
        return ['success'=>true,'statement'=>$this->period($employee,$v['month'])+['can_void_entries'=>$this->canVoidEntries($actor)]];
    }
    public function entries(array $values,$actor): array
    {
        $v=Validator::make($values,['branch'=>'required|string|max:30','employee_id'=>'required|integer|min:1','day'=>'required|date_format:Y-m-d','kind'=>'required|in:bonus,deduction,advance'])->validate();
        $this->ops->branches($v['branch'],$actor);$employee=$this->employee($v['employee_id'],$v['branch']);
        $rows=DB::table('branch_employee_entries')->where('branch',$v['branch'])->where('employee_id',$employee->id)->where('day',$v['day'])->where('kind',$v['kind'])->whereNull('voided_at')->orderBy('created_at')->orderBy('id')->get();
        return ['success'=>true,'employee'=>(array)$employee,'day'=>$v['day'],'kind'=>$v['kind'],'count'=>$rows->count(),'total'=>Money::decimal((int)$rows->sum('amount_cents')),'items'=>$rows->map(function($row){return ['id'=>(int)$row->id,'time'=>Carbon::parse($row->created_at,'UTC')->setTimezone('Africa/Cairo')->format('H:i'),'amount'=>Money::decimal((int)$row->amount_cents),'reason'=>$row->reason,'notes'=>$row->notes];})->all()];
    }
    private function period(object $employee,string $month): array
    {
        $closed=DB::table('branch_payrolls')->where('employee_id',$employee->id)->where('month',$month)->first();
        if($closed)return json_decode($closed->snapshot,true)+['payroll_id'=>(int)$closed->id,'status'=>$closed->status,'revision'=>(int)$closed->revision,'paid_at'=>$closed->paid_at,'payment_method'=>$closed->payment_method,'payment_reference'=>$closed->payment_reference];
        $start=Carbon::createFromFormat('!Y-m',$month,'Africa/Cairo')->startOfMonth();$end=$start->copy()->endOfMonth();$days=$start->daysInMonth;
        $ledgerTo=min($end->toDateString(),OperatingDay::date());
        $from=max($start->toDateString(),$employee->hired_on);$to=min($ledgerTo,$employee->left_on??$ledgerTo);
        $worked=$to<$from?0:(int)Carbon::parse($from)->diffInDays(Carbon::parse($to),true)+1;
        // Days stopped from work (إيقاف) earn no salary.
        $suspended=$worked?EmployeeSuspension::days((int)$employee->id,$from,$to):0;$worked-=$suspended;
        $salary=DB::table('branch_employee_salaries')->where('employee_id',$employee->id)->where('effective_month','<=',$month)->orderByDesc('effective_month')->first();
        $base=$salary?(int)$salary->amount_cents:0;$earned=intdiv($base*$worked+intdiv($days,2),$days);
        $entries=DB::table('branch_employee_entries')->where('employee_id',$employee->id)->whereBetween('day',[$start->toDateString(),$ledgerTo])->orderBy('day')->orderBy('id')->get();$totals=['bonus'=>0,'deduction'=>0,'advance'=>0];
        foreach($entries as $entry)if(!$entry->voided_at)$totals[$entry->kind]+=(int)$entry->amount_cents;
        $attendance=DB::table('branch_employee_days')->where('employee_id',$employee->id)->whereBetween('day',[$start->toDateString(),$ledgerTo])->orderBy('day')->get()->map(fn($r)=>(array)$r)->all();
        $leaveDays=[];foreach($entries as $entry)if(!$entry->voided_at&&$entry->kind==='deduction'&&$entry->source_key==='attendance.leave'&&$entry->day>=$from&&$entry->day<=$to)$leaveDays[$entry->day]=true;
        $workHours=EmployeePayHours::branch($employee->branch,$month);
        $hours=EmployeePayHours::calculate($base,$worked,$days,$workHours['full_time_minutes'],EmployeePayHours::employee($employee,$month),count($leaveDays));
        $commission=EmployeeCommission::period($employee,$month);
        $net=$earned+$totals['bonus']-$totals['deduction']-$totals['advance']-$hours['hours_deduction_cents']+($commission['commission_cents']??0);
        $data=['employee'=>(array)$employee,'month'=>$month,'salary'=>Money::decimal($base),'salary_configured'=>(bool)$salary,'eligible_days'=>$worked,'suspended_days'=>$suspended,'month_days'=>$days,'earned_salary'=>Money::decimal($earned),'bonus'=>Money::decimal($totals['bonus']),'deduction'=>Money::decimal($totals['deduction']),'advance'=>Money::decimal($totals['advance']),'net'=>Money::decimal($net),'net_cents'=>$net,'attendance'=>$attendance,'entries'=>$entries->map(function($r){$a=(array)$r;$a['amount']=Money::decimal((int)$r->amount_cents);return $a;})->all()];
        $data+=$hours;
        if($commission)$data+=$commission;
        $data+=['as_of'=>$ledgerTo,'accrued_from'=>$worked?$from:null,'accrued_through'=>$worked?$to:null];
        $data['preview_hash']=PosServiceTicket::fingerprint($data);return $data+['status'=>'draft','revision'=>0,'payroll_id'=>null];
    }
    /** Capture the exact reviewed period, without database-local audit identifiers. */
    public function desktopReview(array $values,$actor): array
    {
        $statement=$this->statement($values,$actor)['statement'];
        abort_unless($statement['status']==='draft'&&$statement['salary_configured']
            &&is_string($values['preview_hash']??null)&&hash_equals($statement['preview_hash'],$values['preview_hash']),409,'كشف المستحقات تغير؛ راجعه قبل الإقفال.');
        return $this->desktopFacts($statement);
    }
    private function desktopFacts(array $statement): array
    {
        $employee=$statement['employee'];unset($employee['id'],$employee['actor_id'],$employee['created_at'],$employee['updated_at']);
        $attendance=array_map(function($row){unset($row['id'],$row['employee_id'],$row['actor_id'],$row['created_at'],$row['updated_at']);return $row;},$statement['attendance']);
        $entries=array_map(function($row){unset($row['employee_id'],$row['actor_id'],$row['created_at'],$row['updated_at']);return $row;},$statement['entries']);
        return ['employee_id'=>(int)$statement['employee']['id'],'employee'=>$employee,
            'period'=>array_intersect_key($statement,array_flip(['month','salary','salary_configured','eligible_days','month_days','earned_salary','bonus','deduction','advance','net','net_cents','full_time_minutes','scheduled_minutes','effective_monthly_salary','hours_deduction','hours_deduction_cents','commission_rate','commission_sales','commission'])),
            'attendance'=>$attendance,'entries'=>$entries];
    }
    /** Match mapped facts before issuing the original server's preview fingerprint. */
    public function reconcileDesktop(array $values,array $review,$actor): array
    {
        return DB::transaction(function()use($values,$review,$actor){
            Validator::make($values,['branch'=>'required|string|max:30','employee_id'=>'required|integer|min:1','month'=>'required|date_format:Y-m'])->validate();
            $this->ops->branches($values['branch'],$actor);
            $employee=$this->employee($values['employee_id'],$values['branch'],true);
            $statement=$this->period($employee,$values['month']);
            abort_unless($statement['status']==='draft'&&$statement['salary_configured']
                &&hash_equals(PosServiceTicket::fingerprint($review),PosServiceTicket::fingerprint($this->desktopFacts($statement))),409,'كشف المرتب تغير على السيرفر؛ الإقفال المحلي محفوظ للمراجعة.');
            $values['preview_hash']=$statement['preview_hash'];
            return $this->close($values,$actor);
        });
    }
    public function close(array $values,$actor): array
    {
        $v=Validator::make($values,$this->ops->rules()+['employee_id'=>'required|integer|min:1','month'=>'required|date_format:Y-m','preview_hash'=>'required|string|size:64'])->validate();
        return $this->ops->write('payroll.close',$v,$actor,function($branch,$actor)use($v){
            $employee=$this->employee($v['employee_id'],$v['branch'],true);$this->openMonth($employee->id,$v['month']);$statement=$this->period($employee,$v['month']);
            abort_unless($statement['salary_configured']&&hash_equals($statement['preview_hash'],$v['preview_hash']),409,'كشف المستحقات تغير أو الراتب غير مضبوط. راجع الكشف مجددًا.');
            abort_if($v['month']>substr(OperatingDay::date(),0,7),422,'لا يمكن إقفال شهر مستقبلي.');
            unset($statement['status'],$statement['revision'],$statement['payroll_id']);
            DB::table('branch_payrolls')->insert(['branch'=>$v['branch'],'employee_id'=>$employee->id,'month'=>$v['month'],'net_cents'=>$statement['net_cents'],'snapshot'=>json_encode($statement,JSON_UNESCAPED_UNICODE),'status'=>'closed','revision'=>1,'actor_id'=>$actor->id,'created_at'=>now('UTC'),'updated_at'=>now('UTC')]);
            return ['statement'=>$this->period($employee,$v['month'])];
        });
    }
    public function pay(array $values,$actor): array
    {
        $v=Validator::make($values,$this->ops->rules()+['payroll_id'=>'required|integer|min:1','payment_method'=>'required|in:cash,bank,mobile_wallet','payment_reference'=>'nullable|string|max:150','payment_confirmed'=>'required|accepted'])->validate();
        return $this->ops->write('payroll.pay',$v,$actor,function($branch,$actor)use($v){
            $row=DB::table('branch_payrolls')->where('branch',$v['branch'])->where('id',$v['payroll_id'])->lockForUpdate()->first();abort_unless($row,404);$this->ops->revision($row,$v);abort_unless($row->status==='closed'&&(int)$row->net_cents>=0,409,'الكشف سُدد بالفعل أو عليه رصيد سالب يحتاج تسوية.');
            DB::table('branch_payrolls')->where('id',$row->id)->update(['status'=>'paid','revision'=>(int)$row->revision+1,'paid_at'=>now('UTC'),'paid_by'=>$actor->id,'payment_method'=>$v['payment_method'],'payment_reference'=>trim($v['payment_reference']??''),'updated_at'=>now('UTC')]);
            return ['statement'=>$this->period($this->employee($row->employee_id,$v['branch']),$row->month)];
        });
    }
    /**
     * Owner only: a closed statement that was not paid goes back to open, so its month can be corrected and closed
     * again. The closed snapshot, who closed it and the reason are kept in the command log of this reopening.
     */
    public function reopen(array $values,$actor): array
    {
        abort_unless($this->canVoidEntries($actor),403,'إلغاء إقفال الشهر متاح لحساب الأونر فقط.');
        $v=Validator::make($values,$this->ops->rules()+['payroll_id'=>'required|integer|min:1','reason'=>'required|string|max:500'])->validate();abort_if(trim($v['reason'])==='',422,'اكتب سبب إلغاء الإقفال.');
        return $this->ops->write('payroll.reopen',$v,$actor,function($branch,$actor)use($v){
            abort_unless($this->canVoidEntries($actor),403,'إلغاء إقفال الشهر متاح لحساب الأونر فقط.');
            $row=DB::table('branch_payrolls')->where('branch',$v['branch'])->where('id',$v['payroll_id'])->lockForUpdate()->first();abort_unless($row,404);$this->ops->revision($row,$v);
            abort_unless($row->status==='closed',409,'تم صرف هذا الكشف؛ لا يمكن إلغاء إقفاله.');
            DB::table('branch_payrolls')->where('id',$row->id)->delete();
            return ['reopened'=>['payroll_id'=>(int)$row->id,'employee_id'=>(int)$row->employee_id,'month'=>$row->month,'net_cents'=>(int)$row->net_cents,
                'closed_at'=>$row->created_at,'closed_by'=>(int)$row->actor_id,'reason'=>trim($v['reason']),'snapshot'=>json_decode($row->snapshot,true)],
                'statement'=>$this->period($this->employee($row->employee_id,$v['branch']),$row->month)];
        });
    }
    public function listing(array $values,$actor,bool $export=false): array
    {
        $actor=$this->ops->access->actor($actor);
        if(!array_key_exists('branch',$values)&&$actor->account_type==='admin'&&empty($actor->owner_resturant_id))$values['branch']='all';
        $v=Validator::make($values,['branch'=>'required|string|max:30','day'=>'nullable|date_format:Y-m-d','month'=>'nullable|date_format:Y-m','search'=>'nullable|string|max:100','job_title'=>'nullable|string|max:100','shift'=>'nullable|string|max:100','page'=>'nullable|integer|min:1','show_left'=>'nullable|boolean','view'=>'nullable|in:day,month'])->validate();$v['day']=$v['day']??OperatingDay::date();$v['month']=$v['month']??substr($v['day'],0,7);$v['view']=$v['view']??'day';
        $branches=$this->ops->branches($v['branch'],$actor);$q=DB::table('branch_employees')->whereIn('branch',array_column($branches,'value'));
        $options=[];foreach(['job_title','shift'] as $key)$options[$key]=(clone $q)->whereNotNull($key)->where($key,'<>','')->distinct()->orderBy($key)->pluck($key)->all();
        if(!empty($v['search']))$q->where('name','like','%'.trim($v['search']).'%');foreach(['job_title','shift'] as $key)if(!empty($v[$key]))$q->where($key,$v[$key]);
        // The month's salary sheet (and its export) lists only employees hired by the end of that month.
        if($export||$v['view']==='month')$q->where('hired_on','<=',Carbon::createFromFormat('!Y-m',$v['month'],'Africa/Cairo')->endOfMonth()->toDateString());
        // An employee whose service ended stays listed through the month it ended in («انتهت الخدمة» in his attendance cell) and
        // in months where he has movements; after that only when asked for. The daily list covers its day and the dues month.
        $leftHidden=0;
        if(empty($v['show_left'])){
            $months=$export||$v['view']==='month'?[$v['month']]:[$v['month'],substr($v['day'],0,7)];
            $from=min($months).'-01';$to=Carbon::parse(max($months).'-01')->endOfMonth()->toDateString();
            $listed=function($q)use($from,$to){$q->where('active',true)->orWhereNull('left_on')->orWhere('left_on','>=',$from)
                ->orWhereExists(fn($d)=>$d->selectRaw('1')->from('branch_employee_days')->whereColumn('branch_employee_days.employee_id','branch_employees.id')->whereBetween('day',[$from,$to]))
                ->orWhereExists(fn($e)=>$e->selectRaw('1')->from('branch_employee_entries')->whereColumn('branch_employee_entries.employee_id','branch_employees.id')->whereBetween('day',[$from,$to])->whereNull('voided_at'));};
            $leftHidden=(clone $q)->count()-(clone $q)->where($listed)->count();$q->where($listed);
        }
        $count=(clone $q)->count();abort_if($export&&$count>1000,422,'اختر فرعًا أو وظيفة لتصدير حتى ألف موظف.');$last=max(1,(int)ceil($count/30));$page=min($last,(int)($v['page']??1));
        $employees=(clone $q)->orderByDesc('active')->orderBy('name')->offset($export?0:($page-1)*30)->limit($export?1000:30)->get();
        // Filtered monthly net totals use the same period calculation as every displayed row.
        $netTotalCents=0;$netPageStatements=[];$netPageIds=array_fill_keys($employees->pluck('id')->all(),true);
        $monthCents=array_fill_keys(['salary','earned_salary','hours_deduction','bonus','deduction','advance','commission_sales','commission'],0);$monthStatus=['draft'=>0,'closed'=>0,'paid'=>0];$hasCommission=false;
        // Employee count and base salaries count only those actually working on the day shown (in the month sheet, its last
        // day so far): not ended, not hired later, not stopped (إيقاف). Earned pay, movements and net still include everyone listed.
        $working=0;$ref=$v['view']==='month'||$export?min(Carbon::createFromFormat('!Y-m',$v['month'],'Africa/Cairo')->endOfMonth()->toDateString(),OperatingDay::date()):$v['day'];
        (clone $q)->chunkById(100,function($netEmployees)use(&$working,$ref,&$netTotalCents,&$netPageStatements,&$monthCents,&$monthStatus,&$hasCommission,$netPageIds,$v){
            $stopped=EmployeeSuspension::covering($netEmployees->pluck('id')->map(fn($id)=>(int)$id)->all(),$ref);
            foreach($netEmployees as $netEmployee){
                $netStatement=$this->period($netEmployee,$v['month']);
                if(isset($netStatement['commission']))$hasCommission=true;
                $netTotalCents+=(int)$netStatement['net_cents'];
                // Closed months add up from their snapshots; older snapshots may lack the hours deduction.
                $isWorking=substr($netEmployee->hired_on,0,10)<=$ref&&($netEmployee->left_on?substr($netEmployee->left_on,0,10)>=$ref:(bool)$netEmployee->active)&&!isset($stopped[(int)$netEmployee->id]);
                if($isWorking)$working++;
                foreach($monthCents as $key=>$sum)if($key!=='salary'||$isWorking)$monthCents[$key]=$sum+Money::minor($netStatement[$key]??'0');
                $monthStatus[$netStatement['status']]=($monthStatus[$netStatement['status']]??0)+1;
                if(isset($netPageIds[$netEmployee->id]))$netPageStatements[$netEmployee->id]=$netStatement;
            }
        });
        $ids=$employees->pluck('id');$days=DB::table('branch_employee_days')->whereIn('employee_id',$ids)->where('day',$v['day'])->get()->keyBy('employee_id');
        $daily=DB::table('branch_employee_entries')->whereIn('employee_id',$ids)->where('day',$v['day'])->whereNull('voided_at')->selectRaw('employee_id,kind,COUNT(*) AS count,SUM(amount_cents) AS amount')->groupBy('employee_id','kind')->get()->groupBy('employee_id');
        $closed=DB::table('branch_payrolls')->whereIn('employee_id',$ids)->where('month',substr($v['day'],0,7))->pluck('employee_id')->all();
        $stops=EmployeeSuspension::current($ids->all(),$v['day']);
        $items=[];foreach($employees as $employee){$statement=$netPageStatements[$employee->id]??$this->period($employee,$v['month']);$item=EmployeeIdentity::present((array)$employee);$item['attendance']=isset($days[$employee->id])?(array)$days[$employee->id]:null;$item['statement']=array_diff_key($statement,array_flip(['attendance','entries','employee']));$item['day_closed']=in_array($employee->id,$closed);$item['commission_terms']=EmployeeCommission::terms((int)$employee->id,$v['month']);$item['suspension']=EmployeeSuspension::present($stops[$employee->id]??null);$item['daily']=array_fill_keys(['bonus','deduction','advance'],['count'=>0,'amount'=>'0.00']);foreach($daily[$employee->id]??[] as $sum)$item['daily'][$sum->kind]=['count'=>(int)$sum->count,'amount'=>Money::decimal((int)$sum->amount)];$items[]=$item;}
        $today=DB::table('branch_employee_days')->whereIn('employee_id',(clone $q)->select('id'))->where('day',$v['day'])->selectRaw('status,COUNT(*) AS count')->groupBy('status')->pluck('count','status');
        $entrySums=DB::table('branch_employee_entries')->whereIn('employee_id',(clone $q)->select('id'))->where('day',$v['day'])->whereNull('voided_at')->selectRaw('kind,SUM(amount_cents) AS amount')->groupBy('kind')->pluck('amount','kind');
        $attendanceRules=[];if(Schema::hasTable('branch_attendance_rules'))foreach(DB::table('branch_attendance_rules')->whereIn('branch',array_column($branches,'value'))->get() as $rule)$attendanceRules[$rule->branch][$rule->shift]=$this->ruleData($rule);
        $workHours=[];foreach($branches as $branch)$workHours[$branch['value']]=EmployeePayHours::branch($branch['value'],$v['month']);
        return ['success'=>true,'left_hidden'=>$leftHidden,'operating_day'=>OperatingDay::metadata(),'work_hours'=>$workHours,'attendance_rules'=>$attendanceRules,'can_add_bonus'=>$this->canAddBonus($actor),'can_award_bonuses'=>$this->canVoidEntries($actor),'can_manage_employees'=>$this->canManageEmployees($actor),'can_manage_attendance'=>$this->canManageAttendance($actor),'items'=>$items,'branches'=>$branches,'options'=>$options,'filters'=>$v,'pagination'=>['page'=>$page,'last_page'=>$last,'total'=>$count],'month_summary'=>['month'=>$v['month'],'employees'=>$working,'has_commission'=>$hasCommission]+array_map(fn($cents)=>Money::decimal($cents),$monthCents)+['net'=>Money::decimal($netTotalCents)]+$monthStatus,'commission_ready'=>EmployeeCommission::ready(),'summary'=>['employees'=>$working,'present'=>(int)($today['present']??0)+(int)($today['morning']??0)+(int)($today['evening']??0)+(int)($today['part_time']??0),'absent'=>(int)($today['absent']??0)+(int)($today['unauthorized_absence']??0),'leave'=>(int)($today['paid_leave']??0)+(int)($today['unpaid_leave']??0)+(int)($today['preapproved_leave']??0),'deduction'=>Money::decimal((int)($entrySums['deduction']??0)),'bonus'=>Money::decimal((int)($entrySums['bonus']??0)),'advance'=>Money::decimal((int)($entrySums['advance']??0)),'net'=>Money::decimal($netTotalCents)]];
    }
}
