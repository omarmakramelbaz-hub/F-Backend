<?php
namespace App\Services\Dashboard;

use Illuminate\Http\UploadedFile;

/** Dispatches to the same business services used by the dashboard controllers. */
class DesktopDashboardCommands
{
    public function execute(string $route,array $payload,$actor): array
    {
        abort_unless(DesktopDashboardRoutes::journaled($route),422,'نوع العملية لم يُجهّز للمزامنة بعد.');
        if(DesktopDashboardOrderBoard::handles($route))return app(DesktopDashboardOrderBoard::class)->execute($payload,$actor);
        if(DesktopDashboardSettings::handles($route))return app(DesktopDashboardSettings::class)->execute($route,$payload,$actor);
        if(DesktopDashboardWalletCash::handles($route))return app(DesktopDashboardWalletCash::class)->execute($route,$payload,$actor);
        if(DesktopDashboardUserProfiles::handles($route))return app(DesktopDashboardUserProfiles::class)->execute($payload,$actor);
        if(DesktopDashboardUserAccounts::handles($route))return app(DesktopDashboardUserAccounts::class)->execute($route,$payload,$actor);
        if(DesktopDashboardCustomerDirectory::handles($route))return app(DesktopDashboardCustomerDirectory::class)->execute($route,$payload,$actor);
        if(DesktopDashboardRestaurantManagement::handles($route))return app(DesktopDashboardRestaurantManagement::class)->execute($route,$payload,$actor);
        if(DesktopDashboardGoStoreCreation::handles($route))return app(DesktopDashboardGoStoreCreation::class)->execute($route,$payload,$actor);
        if(DesktopDashboardGoProducts::handles($route))return app(DesktopDashboardGoProducts::class)->execute($route,$payload,$actor);
        if(DesktopDashboardRestaurantControl::handles($route))return app(DesktopDashboardRestaurantControl::class)->execute($route,$payload,$actor);
        if(DesktopDashboardRestaurantFlags::handles($route))return app(DesktopDashboardRestaurantFlags::class)->execute($route,$payload,$actor);
        if(DesktopDashboardRestaurantProducts::handles($route))return app(DesktopDashboardRestaurantProducts::class)->execute($route,$payload,$actor);
        if(DesktopDashboardRestaurantProductCrud::handles($route))return app(DesktopDashboardRestaurantProductCrud::class)->execute($route,$payload,$actor);
        if(DesktopDashboardRestaurantMenuCopy::handles($route))return app(DesktopDashboardRestaurantMenuCopy::class)->execute($route,$payload,$actor);
        if(DesktopDashboardReviewDeletion::handles($route))return app(DesktopDashboardReviewDeletion::class)->execute($payload,$actor);
        if(DesktopDashboardWishlistDeletion::handles($route))return app(DesktopDashboardWishlistDeletion::class)->execute($payload,$actor);
        if(DesktopDashboardNotificationReads::handles($route))return app(DesktopDashboardNotificationReads::class)->execute($route,$payload,$actor);
        if(DesktopDashboardMenuAvailability::handles($route))return app(DesktopDashboardMenuAvailability::class)->execute($payload,$actor);
        if(DesktopDashboardLegacy::handles($route))return app(DesktopDashboardLegacy::class)->execute($route,$payload,$actor);
        $v=$payload['values']??[];$p=$payload['parameters']??[];
        if($route==='dashboard-inbox.notifications.read'){
            abort_if(!empty($payload['files']),501);
            $original=app('router')->getRoutes()->getByName($route);
            abort_unless($original&&$original->getActionName()==='App\\Http\\Controllers\\Dashboard\\DashboardInboxController@readNotifications',409);
            $request=\Illuminate\Http\Request::create(url('/admin/dashboard-inbox/notifications/read'),'POST',$v);
            $request->headers->set('Accept','application/json');$request->setRouteResolver(fn()=>$original);
            $request->setUserResolver(fn($name=null)=>auth($name??'admin')->user());
            $guard=auth('admin');$previous=$guard->getUser();$previousDefault=auth()->getDefaultDriver();
            try{
                $guard->setUser($actor);auth()->shouldUse('admin');$router=app('router');
                $middleware=array_map(fn($item)=>\Illuminate\Routing\MiddlewareNameResolver::resolve($item,$router->getMiddleware(),$router->getMiddlewareGroups()),$original->controllerMiddleware());
                $response=(new \Illuminate\Pipeline\Pipeline(app()))->send($request)->through($middleware)
                    ->then(fn($request)=>app(\App\Http\Controllers\Dashboard\DashboardInboxController::class)->readNotifications($request));
                return json_decode($response->getContent(),true,512,JSON_THROW_ON_ERROR);
            }finally{
                if($previous)$guard->setUser($previous);
                else (function(){$this->user=null;})->call($guard);
                auth()->shouldUse($previousDefault);
            }
        }
        abort_unless(empty($payload['files'])||$route==='branch-expenses.save',422,'مرفقات هذا القسم لم تُجهّز للمزامنة بعد.');
        if(str_starts_with($route,'employees.'))abort_unless(in_array($actor->account_type,['admin','vendor','resturant_owner'],true),403);
        if($route==='takeaway.checkout')return app(TakeawayService::class)->checkout($v,$actor,[],true);
        $simple=[
            'customers.save'=>[BranchCustomers::class,'save'],'delivery-companies.save'=>[DeliveryCompanies::class,'save'],
            'employees.save'=>[BranchPayroll::class,'employeeSave'],'employees.attendance'=>[BranchPayroll::class,'attendance'],
            'employees.attendance-rules'=>[BranchPayroll::class,'saveAttendanceRules'],
            'employees.entry'=>[BranchPayroll::class,'entry'],'employees.wallet'=>[BranchPayroll::class,'wallet'],
            'employees.daily-notes'=>[BranchPayroll::class,'dailyNotes'],'employees.void-entry'=>[BranchPayroll::class,'voidEntry'],
            'employees.pay'=>[BranchPayroll::class,'pay'],'employees.reopen'=>[BranchPayroll::class,'reopen'],
            'branch-stock.minimum-save'=>[BranchStockMinimums::class,'save'],
            'branch-stock.basic-apply'=>[BranchBasicRecipes::class,'apply'],
            'branch-stock.recipe-save'=>[BranchInventory::class,'saveRecipe'],'branch-expenses.categorySave'=>[ExpenseCategories::class,'save'],
            'phone-orders.dispatch-company'=>[PhoneDeliveryBoard::class,'dispatch'],'phone-orders.finish-batch'=>[PhoneDeliveryBoard::class,'finish'],
        ];
        if(isset($simple[$route])){[$class,$method]=$simple[$route];return app($class)->$method($v,$actor);}
        if($route==='employees.close'){
            abort_unless(isset($payload['facts']['payroll'])&&is_array($payload['facts']['payroll']),409,'بيانات كشف المرتب المحلي غير مكتملة.');
            return app(BranchPayroll::class)->reconcileDesktop($v,$payload['facts']['payroll'],$actor);
        }
        if(in_array($route,['takeaway.movements','takeaway.settings'],true))return app(TakeawayService::class)->changeRegister($v,$actor,$route==='takeaway.settings');
        if(in_array($route,['dining.table-save','dining.settings'],true))return app(PosServiceTable::class)->configure($v,$actor,$route==='dining.settings');
        if($route==='branch-stock.receive')return app(BranchInventory::class)->installed()?app(BranchInventory::class)->receive($v,$actor):app(BranchStock::class)->receive($v,$actor);
        if($route==='branch-expenses.review')return app(BranchExpenses::class)->review((int)($p['id']??0),$v,$actor);
        if($route==='branch-expenses.save'){
            $file=null;$temporary=null;
            try{
                if(!empty($payload['files'])){
                    [$attachment,$bytes]=app(DesktopDashboardExpenseAttachments::class)->decoded($payload['files']);
                    if(!is_dir(storage_path('private')))mkdir(storage_path('private'),0700,true);
                    $temporary=tempnam(storage_path('private'),'desktop-attachment-');
                    abort_unless($temporary&&file_put_contents($temporary,$bytes)===strlen($bytes),503,'تعذّر تجهيز المرفق.');
                    $file=new UploadedFile($temporary,$attachment['name'],null,null,true);
                    abort_unless($file->getMimeType()===$attachment['mime'],422,'نوع المرفق مختلف عن محتواه.');
                }
                return app(BranchExpenses::class)->save($v,$actor,$file);
            }finally{if($temporary&&is_file($temporary))unlink($temporary);}
        }
        if($route==='branch-shifts.close'){
            abort_unless(isset($payload['facts']['shift'])&&is_array($payload['facts']['shift']),409,'مصادر تقفيل الوردية المحلية غير مكتملة.');
            return app(BranchShiftClosing::class)->reconcileDesktop($v,$payload['facts']['shift'],$actor);
        }
        foreach(['dining'=>'dine','phone-orders'=>'phone'] as $prefix=>$channel){
            if($route===$prefix.'.save')return app(PosServiceTicket::class)->save($channel,$v,$actor);
            if($route===$prefix.'.action')return app(PosServiceTicket::class)->action($channel,(int)($p['id']??0),$v,$actor);
            if($route===$prefix.'.settle')return app(PosServiceTicket::class)->settle($channel,(int)($p['id']??0),$v,$actor);
        }
        abort(422,'نوع العملية غير معروف.');
    }
}
