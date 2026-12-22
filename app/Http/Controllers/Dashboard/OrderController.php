<?php

namespace App\Http\Controllers\Dashboard;
use App\Models\Order;
use App\Services\Dashboard\LegacyOrderCompletion;
use Illuminate\Support\Facades\DB;
use App\Models\Cart;
use App\Models\ShippingZone;
use App\Models\GeneralSettings;
use App\Models\User;
use App\Models\Product;
use App\Models\Wallet;
use App\Models\ProductCapacity;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use PDF;
use Mail;
use Notification;
use App\Http\Traits\ApiResponses;
use App\Events\VendorUpdated;
use App\Events\DelegateUpdated;
use App\Events\OrderUpdated;
class OrderController extends Controller
{  use ApiResponses;
    public function __construct() 
    {
        $this->middleware('permission:order-list', ['only' => ['index','show']]);
        $this->middleware('permission:order-delete', ['only' => ['destroy','delete_all']]);
    }

    public function getOrders(Request $request)
    {
        // Get orders for each status group with limit 20
        $pendingOrders = Order::has('carts')->orderBy('id','DESC')->whereIn('status', ['pending', 'another_delegate'])
            ->latest()
            ->limit(20)
            ->get();

        $acceptedOrders = Order::has('carts')->orderBy('id','DESC')->whereIn('status', ['accepted', 'shipped', 'new_order'])
            ->latest()
            ->limit(20)
            ->get();

        $completedOrders = Order::has('carts')->orderBy('id','DESC')->where(function($query) {
                $query->whereIn('status', ['completed', 'cancelled', 'declined'])
                    ->orWhereNull('status');
            })
            ->latest()
            ->limit(20)
            ->get();

        // Combine all orders
        $orders = $pendingOrders->merge($acceptedOrders)->merge($completedOrders);

        $view = view('admin.orders.order_section', compact('orders'))->render();

        return response()->json([   
            'view' => $view,
            'count' => $orders->count()
        ]);
    }
     public function downloadInvoice(Request $request)
    {        
        
        $invoice = Order::where('id',$request->id)->firstOrFail();
        view()->share('invoice',$invoice);
        
        if($request->type == 'admin'){
            if(request()->has('download')) {
            // pass view file
            $pdf = PDF::loadView('pdfInvoice')->setOption('images', true);
            // download pdf
            return $pdf->download('invoice_of_no_'.$request->id.'_'.now().'.pdf');
        }
        return view('pdfInvoice');
        }elseif($request->type == 'worker'){
            if(request()->has('download')) {
            // pass view file
            $pdfss = PDF::loadView('pdfWorkerInvoice');
            // download pdf
            return $pdfss->download('invoice_of_worker_no_'.$request->id.'_'.now().'.pdf');
        }
        return view('pdfWorkerInvoice');
        }
    }

    public function index(Request $request)
    {
        $request->validate(['from_date'=>'nullable|date_format:Y-m-d','to_date'=>'nullable|date_format:Y-m-d']);
        $searchQuery = trim($request->query('search'));
        $orders = Order::query();
        if(! empty(request('status')) ){
            $orders = $orders->where('status', request('status'));
        }
        if(! empty(request('user')) ){
            $orders = $orders->where('user_id', request('user'));
        }
        if(! empty(request('order_type')) ){
            $orders = $orders->where('type', request('order_type'));
        }
        if(! empty(request('resturant_id')) ){
            $orders = $orders->where('resturant_id', request('resturant_id'));
        }
      
        if(! empty(request('order_no')) ){
            $orders = $orders->where('order_no' , 'like', '%' . (int) request('order_no') . '%');
        }
        if($searchQuery != null){
            $orders = $orders->whereHas('user', function($q) use($searchQuery){
                $q->where('email', 'like',  '%' . $searchQuery .'%')->orWhere('mobile', 'like',  '%' . $searchQuery .'%')->orWhere('name', 'like',  '%' . $searchQuery .'%');
            });
        }   
        $orders = $orders->when($request->query('from_date'), function($query, $from_date) {
                $query->where('created_at', '>=', \App\Services\Dashboard\OperatingDay::start($from_date)->toDateTimeString());
            })->when($request->query('to_date'), function($query, $to_date) {
                $query->where('created_at', '<', \App\Services\Dashboard\OperatingDay::end($to_date)->toDateTimeString());
            });
            // ->where('type','!=','wallet');
            // ->whereNotNull('status')
            if(auth('admin')->user()->account_type=='vendor'){
                // $orders=$orders->where('type','current');
            }
           $orders=$orders->orderBy('id','DESC')->paginate(30);
        return view('admin.orders.index', compact('orders'));
    }

    public function show(Order $order)
    {
        $this->assertAdminOrderAccess($order);
        if($order->order_type=='shipping'){
          return view('admin.orders.shipping_show', compact('order'));
        }else{
            if(auth('admin')->user()->account_type=='admin'){
            return view('admin.orders.show', compact('order'));
            }else{
                return view('admin.orders.single_apply', compact('order'));
            }
        }
    }
    
    public function applies()
    {
        request()->validate(['date'=>'nullable|date_format:Y-m-d']);
        $orders = Order::query()->with('carts');
        

        if(request('q') == 'accepted'){
        $orders = $orders->whereIn('status',['accepted','shipped','new_order']);
        }
        else if(request('q') == 'completed'){
        $orders = $orders->where(function ($q) {
                    $q->whereIn('status', ['cancelled', 'completed', 'declined'])
                      ->orWhereNull('status');
                });
        }
        else if(request('q') == 'pending'){
        $orders = $orders->whereIn('status',['pending','another_delegate']);
        }
        if(! empty(request('status'))){
            $orders = $orders->where('status',request('status'));
        }
        
        if(! empty(request('order_no'))){
            $orders = $orders->where('order_no' , 'like', '%' . request()->order_no . '%');
        }
        if(! empty(request()->delegate_from_out) ){
            $orders = $orders->where('delegate_from_out' , request()->delegate_from_out);
        }
        
        if(! empty(request()->date) ){
            $orders->where('created_at','>=',\App\Services\Dashboard\OperatingDay::start(request()->date)->toDateTimeString())
                ->where('created_at','<',\App\Services\Dashboard\OperatingDay::end(request()->date)->toDateTimeString());
        }
       
         if(request()->q){
              $orders = $orders->has('carts')->orderBy('id','DESC')->paginate(10);
            return view('admin.orders.applies', compact('orders'));
         }else{
              $orders = $orders->has('carts')->orderBy('id','DESC')->get();
              return view('admin.orders.applies_card', compact('orders'));
         }
    }
     public function changeStatus(Order $order, Request $request)
    {
        $this->assertAdminOrderAccess($order);
        if (\App\Services\GoPayments\OrderPayments::record((int) $order->id)) {
            $payments = app(\App\Services\GoPayments\OrderPayments::class);
            if ($request->status === 'completed') $payments->finish((int) $order->id);
            elseif (in_array($request->status, ['cancelled', 'declined', 'new_order'], true)) $payments->cancel((int) $order->id, (int) $order->user_id);
            else { $payments->assertPayableWork($order); $order->update(['status' => $request->status]); }
            return redirect()->back()->with('success', trans('messages.UpdatedSuccessfully'));
        }
        if ($order->type !== 'current') return $this->changeStatusLocked($order, $request);
        return DB::transaction(function () use ($order, $request) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_if(in_array($locked->status, ['completed', 'cancelled', 'declined'], true) && $locked->status !== $request->status, 409, 'تم إغلاق الطلب.');
            return $this->changeStatusLocked($locked, $request);
        }, 3);
    }

    private function changeStatusLocked(Order $order, Request $request)
    {
        $this->assertAdminOrderAccess($order);
        if ($request->status === 'completed' && $order->type === 'current') {
            app(LegacyOrderCompletion::class)->complete($order);
            return redirect()->back()->with('success', trans('messages.UpdatedSuccessfully'));
        }
        if($order->status!= $request->status){
        $update = $order->update([
            'status' => $request->status,
            // 'order_date' => $request->order_date,
        ]);   
        
             $user_order_owner = User::where('id',$order->user_id)->first();
        $resturant_owner = User::where('id',$order->resturant->user_id)->first();
        if($order->status=='completed'){
               if($order->payment_type!='cash'){
                 $user_price=$order->total-$order->updated_total;

                 if($user_price>0){
                    if($user_order_owner){
                        if($user_price>0){
                    //  return $resturant_owner->id;
                        // if($user_order_owner && $resturant_owner && $resturant_owner->balance>=$user_price){
                            $resturant_owner->update(['balance' => $resturant_owner->balance-$user_price]);
                            $user_order_owner->update(['balance' => $user_order_owner->balance+$user_price]); 
                             Wallet::create([
                            'from_user'=>$resturant_owner->id,
                            'to_user'=>$user_order_owner->id,
                            'amount'=>$user_price,
                            'payment'=>'wallet',
                            'type'=>'transfer',
                            'order_id' => $order->id,
                            'status' => 'completed',
                            ]);
                            Notification::send($user_order_owner,new \App\Notifications\NotifyOrderPriceTransferToWalletNotification($order,$user_price));
                        // }
                 }
            }
         }}
        }
        
        $body = $request->body;
        if($order->user_id){
            $to_email = $order->user?->email;
        }else{
            $to_email = $order->user_address?->email;
        }
            // $mail=Mail::send('emails.order_track', ['cart' => $order, 'body' => $body], function($message) use ($request, $to_email) {
            //      $message->to($to_email);
            //      $message->subject('Order Tracking');
            // });
        if($order->user){
         Notification::send($order->user,new \App\Notifications\NotifyUserOrderStatusUpdatedNotification($order));
        }
        return redirect()->back()->with('success',trans('messages.UpdatedSuccessfully'));
        }else{
            return redirect()->back()->with('success',trans('messages.UpdatedSuccessfully'));
        }
        
    }




    public function cancel_order_delegate(Request $request , $id, GeneralSettings $setting){
        $order = Order::findOrFail($id);
        if (\App\Services\GoPayments\OrderPayments::record((int)$id)) {
            app(\App\Services\GoPayments\OrderPayments::class)->cancel((int)$id,(int)$order->user_id);
            return redirect()->back()->with('success',trans('messages.UpdatedSuccessfully'));
        }

         $update = $order->update([
            'status' => 'new_order',
            'reason'=>'تم إلغاء الطلب بسبب تعطل المندوب برجاء تنفيذ طلب جديد',
        ]);   
        
        $user_order_owner = User::where('id',$order->user_id)->first();
        $resturant_owner = User::where('id',$order->resturant?->user_id)->first();
      
        $this->transfer_order_total_from_delegate($order->id, $setting);
        if($resturant_owner && $resturant_owner->email){
            $to_email = $resturant_owner->email;
        // dd($resturant_owner->email);
            $mail=Mail::send('emails.resturant_schedule_order', ['cart' => $order], function($message) use ($request, $to_email) {
                 $message->to($to_email);
                 $message->subject('Order Tracking');
            });
                                 broadcast(new VendorUpdated($order,1,$resturant_owner->id));
                                 if($order->delegate_id){
                                 broadcast(new DelegateUpdated($order,1,$order->delegate_id));
                                 }

            Notification::send($resturant_owner,new \App\Notifications\NotifyUserOrderStatusUpdatedNotification($order));
        }
        if($order->user){
                                 broadcast(new OrderUpdated($order,1,$order->user_id));

           Notification::send($order->user,new \App\Notifications\NotifyUserOrderStatusUpdatedNotification($order));
        }
        return redirect()->back()->with('success',trans('messages.UpdatedSuccessfully'));
    }

    public function destroy(Cart $order)
    {
        Order::whereKey($order->order_id)->firstOrFail();
        $order->delete();      
        return redirect('admin/orders')->with('success',trans('messages.DeleteSuccessfully'));
        
    }
    public function deleteAll(Request $request)
    {
        $ids = $request->ids;
        $orders = Order::whereIn('id',explode(",",$ids))->delete();

        return response()->json(['success'=> trans('messages.RecordsDeleteSuccessfully')]);
    }

    public function singleOrder($id){
        $order = Order::where('id', $id)->firstOrFail();
        if($order){
            $img = $order->getFirstMediaUrl('front_cover','thumb');
            return response()->json($img);
        }else{
            return 2;
        }
    }
    
    public function fetchCapacity(Request $request)
    {
        if($request->ajax()){
            $capacitys = ProductCapacity::where("product_id",$request->product_id)->get(["amount",'product_id', "id"]);
            if($capacitys->isEmpty()){
                $prices = Product::where("id",$request->product_id)->first(["from_price", "id"]);
                $shipping = 1;
                $data = view('admin.orders.ajax-product-price-select',compact('prices','shipping'))->render();
                return response()->json(['options'=>$data,'prices'=> $prices, 'shipping' => $shipping]);
            }else{
                // dd($capacitys);
                $data = view('admin.orders.ajax-capacity-select',compact('capacitys'))->render();
                return response()->json(['options'=>$data,'capacitys'=> $capacitys]);
            }
        }
    }

    public function fetchShipping(Request $request)
    {
        if($request->ajax()){
            $is_powdered = Product::where("id",$request->product_id)->first(["is_powdered", "id"]);
            $data = view('admin.orders.ajax-is_powdered-select',compact('is_powdered'))->render();
            return response()->json(['options'=>$data,'is_powdered'=> $is_powdered]);
        }
    }

    public function fetchPrice(Request $request)
    { 
        if($request->ajax()){
            $prices = priceOfCapacity($request->product_id, $request->capacity_id);
            $shipping = 1;
            $data = view('admin.orders.ajax-price-select',compact('prices','shipping'))->render();
            return response()->json(['options'=>$data,'prices'=> $prices, 'shipping' => $shipping]);
        }
    }
    
    public function updateOrder(Cart $order , Request $request){
        Order::whereKey($order->order_id)->firstOrFail();
        // dd($request->all());
        $order->orders()->delete();
        $sum = 0;
        for($i=0; $i< count($request->product_id); $i++){
            if($request->product_id[$i] != null){
            $create_order = Order::create([
                // 'is_powdered' => ($request->is_powdered[$i])? true: false,
                'capacity' => $request->capacity_id[$i],
                'cart_id' => $order->id,
                'is_powdered' => $request->is_powdered[$i],
                'product_id' => $request->product_id[$i],
                'product_price' => $request->price[$i],
                'qty' => $request->quantity[$i],  //1
                'total_price' => $request->quantity[$i] * $request->price[$i] ,
                'user_id' => $order->user_id,
            ]);
            $sum += $create_order->total_price;
            }
        }
        $update = $order->update([
            'total_price' => $sum,
            ]);
            
            if($order->user_id){
            $to_email = $order->user?->email;
        }else{
            $to_email = $order->user_address?->email;
        }
            $mail=Mail::send('emails.order_updated', ['cart' => $order], function($message) use ($request, $to_email) {
                 $message->to($to_email);
                 $message->subject('Order Updates');
            });
        return redirect()->back()->with('success',trans('messages.UpdateSuccessfully'));
    }
    
    
    
    public function download_fatora(){
        app(\App\Services\Dashboard\OrderBoardPrinting::class)->issue('legacy', (int) request()->id,
            auth('admin')->user(), app(\App\Services\Dashboard\OrderBoardService::class));
        $invoice=Order::findOrFail(request()->id);
        view()->share('invoice',$invoice);

        if(request()->has('download')) {
            // pass view file
            $pdf = PDF::loadView('pdfOrder');
            // download pdf
            $response = $pdf->download('order_'.now().'.pdf');
            $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
            $response->headers->set('Referrer-Policy', 'no-referrer');
            return $response;
        }
        return response()->view('pdfOrder')->header('Cache-Control', 'private, no-store, max-age=0')
            ->header('Referrer-Policy', 'no-referrer');
    
    }
    public function print_fatora(){
        app(\App\Services\Dashboard\OrderBoardPrinting::class)->issue('legacy', (int) request()->id,
            auth('admin')->user(), app(\App\Services\Dashboard\OrderBoardService::class));
        $invoice=Order::findOrFail(request()->id);
        view()->share('invoice',$invoice);

        if(request()->has('download')) {
            // pass view file
            $pdf = PDF::loadView('printReceipt');
            // download pdf
            $response = $pdf->download('order_'.now().'.pdf');
            $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
            $response->headers->set('Referrer-Policy', 'no-referrer');
            return $response;
        }
        return response()->view('printReceipt')->header('Cache-Control', 'private, no-store, max-age=0')
            ->header('Referrer-Policy', 'no-referrer');
    }
    public function download_daily_report(){
        app(\App\Services\Dashboard\DesktopDashboardWorkspaceReadAuthority::class)->authorizeRequest(request());
        $user = User::where('id',request('vendor'))->first();
         
        if($user->account_type == 'vendor' && !request()->month && !request()->year){
            $orders =Order::where('resturant_id', $user->base_resturant->id)->where('type','!=','wallet')->where('status','completed')->whereDay('created_at', now()->day)->get();
            if($orders->count() > 0){
            $vendor = $orders->first()?->resturant?->user;
            view()->share(['vendor' => $vendor,'orders'=>$orders]);
   
            if(request()->has('download')) {
                // pass view file
                $pdf = PDF::loadView('dailyVendorReport');
                // download pdf
                return $pdf->download('order_'.now().'.pdf');
            }
              return view('dailyVendorReport');
            }else{
                return redirect()->back()->with('success',trans('messages.no orders today'));
            }
        }if($user->account_type == 'vendor' && request()->month && !request()->year){
            $orders =Order::where('resturant_id', $user->base_resturant->id)->where('type','!=','wallet')->where('status','completed')->whereMonth('created_at', now()->month)->get();
            if($orders->count() > 0){

            $vendor = $orders->first()?->resturant?->user;
            view()->share(['vendor' => $vendor,'orders'=>$orders]);
            if(request()->has('download')) {
                // pass view file
                $pdf = PDF::loadView('dailyVendorReport');
                // download pdf
                return $pdf->download('order_'.now().'.pdf');
            }
              return view('dailyVendorReport');
            }else{
                return redirect()->back()->with('success',trans('messages.no orders today'));
            }
        }
        if($user->account_type == 'vendor' && request()->year){
            $orders =Order::where('resturant_id', $user->base_resturant->id)->where('type','!=','wallet')->where('status','completed')->whereYear('created_at', now()->year)->get();
            if($orders->count() > 0){

            $vendor = $orders->first()?->resturant?->user;
            view()->share(['vendor' => $vendor,'orders'=>$orders]);
            if(request()->has('download')) {
                // pass view file
                $pdf = PDF::loadView('dailyVendorReport');
                // download pdf
                return $pdf->download('order_'.now().'.pdf');
            }
              return view('dailyVendorReport');
            }else{
                return redirect()->back()->with('success',trans('messages.no orders today'));
            }
        }else{
            $orders =Order::where('delegate_id', $user->id)->where('type','!=','wallet')->where('status','completed')->whereDay('created_at', now()->day)->get();
            if($orders->count() > 0){
            $vendor = $orders->first()?->delegate;
            view()->share(['vendor' => $vendor,'orders'=>$orders]);
            if(request()->has('download')) {
                // pass view file
                $pdf = PDF::loadView('dailyDelegateReport');
                // download pdf
                return $pdf->download('delegate_order_'.now().'.pdf');
            }
            return view('dailyDelegateReport');
            }else{
                return redirect()->back()->with('success',trans('messages.no orders today'));
            }
        }
    
    }
    
    
    public function transferCancelledOrderPrice($id){
        if (\App\Services\GoPayments\OrderPayments::record((int)$id)) return $this->errorResponse('تسوية طلب جو مسجلة في سجل الدفع؛ راجع حالة الاسترداد قبل أي تحويل إضافي.',409);

        try{
            // $order=Order::where('status','cancelled')->find($id);
             $order=Order::whereIn('status',['cancelled','declined'])->find($id);

            if($order && $order->grand_total>0 && $order->transfer_price_by==null ){
                // The order was scoped above; use its actual customer even when
                // a JSON branch session applies the unrelated user listing scope.
                $userQuery = auth('admin')->check()
                    ? User::withoutGlobalScope(\App\Scopes\AdminScope::class)
                    : User::query();
                $user = $userQuery->findOrFail($order->user_id);
                    // transfer grand_total to user
                        Wallet::create([
                            'to_user'=>$user->id,
                            'amount'=>$order->grand_total,
                            'payment'=>'wallet',
                            'type'=>'transfer',
                            'order_id'=>$order->id,
                            'status'=>'completed'
                            ]);
                       $user->update(['balance'=>$user->balance+$order->grand_total]);
                       if($order->status=='cancelled'){
                     Notification::send($user,new \App\Notifications\NotifyUserCancelledOrderPriceNotification($order));
                       }else{
                                           Notification::send($user,new \App\Notifications\NotifyOrderPriceTransferToWalletNotification($order,$order->grand_total));

                       }
                    $order->update(['transfer_price_by'=>'admin']);
                    // return $this->successResponse(OrderResource::make($order),__('api.successfully transfer')); 
            return redirect()->back()->with('success',__('api.successfully transfer'));
                
            }else{
                 return $this->errorResponse(__('api.error'));
            }
        }catch(\Exception $e){
            //  return $this->errorResponse($e->getMessage());
            return redirect()->back()->with('error',$e->getMessage());
          }
    }
    
    
    public function transferPrice($id){
        if (app(\App\Services\GoPayments\OrderPayments::class)->complete((int) $id)) return redirect()->back()->with('success', __('api.successfully transfer'));
        return DB::transaction(function () use ($id) {
            $locked = Order::whereKey($id)->lockForUpdate()->firstOrFail();
            app(LegacyOrderCompletion::class)->lockParties($locked);
            $eligible = $locked->grand_total > 0 && $locked->transfer_price_by === null;
            $result = $this->transferPriceLocked($id);
            if ($result instanceof \Throwable) throw $result;
            if ($eligible && Order::whereKey($id)->value('transfer_price_by') === null) throw new \RuntimeException('Order gross settlement did not commit');
            return $result;
        }, 3);
    }

    private function transferPriceLocked($id){
        // Resolve before the legacy catch so inaccessible dashboard IDs
        // produce a 404 instead of returning an exception as a response.
        $order=Order::findOrFail($id);
        if (auth('admin')->check()) {
            // The scoped order fixes the recipient IDs; dashboard list scopes
            // must not hide the assigned restaurant owner or courier.
            $restaurant = \App\Models\Resturant::withoutGlobalScopes()->find($order->resturant_id);
            if ($restaurant) {
                $restaurant->setRelation('user', User::withoutGlobalScope(\App\Scopes\AdminScope::class)->find($restaurant->user_id));
            }
            $order->setRelation('resturant', $restaurant);
            $order->setRelation('delegate', User::withoutGlobalScope(\App\Scopes\AdminScope::class)->find($order->delegate_id));
        }
        try{
            $delegate=$order->delegate;
            if($order && $order->grand_total>0 && $order->transfer_price_by==null ){
                $vendor_price=$order->vendor_percentage;
                    if(!$delegate){
                        $vendor_price=$vendor_price+$order->delivery_price;
                    }
                    $vendor=$order->resturant?->user;
                    if($vendor){
                        // transfer order price for vendor
                        $vendor->update(['balance'=>$vendor->balance+$vendor_price]);
                        Wallet::create([
                            'to_user'=>$vendor->id,
                            'amount'=>$vendor_price,
                            'payment'=>'wallet',
                            'type'=>'transfer',
                            'order_id'=>$order->id,
                            'status'=>'completed'
                            ]);
                        //notify vendor with order percentage
                        Notification::send($vendor,new \App\Notifications\NotifyOrderPercentageNotification($order));

                    }
                    // transfer tax for delivery
                   if($delegate && !$order->reason){
                        Wallet::create([
                            'to_user'=>$delegate->id,
                            'amount'=>$order->delegate_percentage,
                            'payment'=>'wallet',
                            'type'=>'transfer',
                            'order_id'=>$order->id,
                            'status'=>'completed'
                            ]);
                       $delegate->update(['balance'=>$delegate->balance+$order->delegate_percentage]);
                       
                        //notify delegate with order percentage
                        Notification::send($delegate,new \App\Notifications\NotifyOrderPercentageNotification($order));

                   }
                    $order->update(['transfer_price_by'=>'admin']);
                    // return $order->id;
                    // return $this->successResponse(OrderResource::make($order),__('api.successfully transfer')); 
            return redirect()->back()->with('success',__('api.successfully transfer'));
                
            }else{
                 return $this->errorResponse(__('api.error'));
            }
        }catch(\Exception $e){
            //  return $this->errorResponse($e->getMessage());
            return $e;
            return redirect()->back()->with('error',$e->getMessage());
          }
    }
    
    
    
    public function transfer_order_total_from_delegate($id, GeneralSettings $setting){
        if (\App\Services\GoPayments\OrderPayments::record((int)$id)) return $this->errorResponse('تسوية طلب جو مسجلة في سجل الدفع؛ راجع حالة الاسترداد قبل أي تحويل إضافي.',409);

      
        try{
            $order=Order::find($id);
            $delegate=$order->delegate;
            if($order && $order->grand_total>0 && $order->transfer_price_by==null  && $order->status == 'new_order'){
                $vendor_price=$order->vendor_percentage;
                $app_price=$order->app_percentage + $order->delegate_percentage;
            
                $total=$app_price+$vendor_price;
                // if($delegate->balance>$total){
                    $vendor=$order->resturant?->user;
                    if($vendor){
                        // transfer order price for vendor
                        $vendor->update(['balance'=>$vendor->balance+$vendor_price]);
                        Wallet::create([
                            'from_user'=>$delegate->id,
                            'to_user'=>$vendor->id,
                            'amount'=>$vendor_price,
                            'payment'=>'wallet',
                            'type'=>'transfer',
                            'status' => 'completed',
                            'order_id' => $order->id,
                            ]);
                            

                    }
                    // transfer tax for app
                    $setting->app_balance=$setting->app_balance+$app_price;
                    $setting->save();
                        Wallet::create([
                            'from_user'=>$delegate->id,
                            'amount'=>$app_price,
                            'payment'=>'wallet',
                            'type'=>'transfer',
                            'status' => 'completed',
                            'order_id' => $order->id,
                            ]);
                    $delegate->update(['balance'=>$delegate->balance-$total]);
                    if($delegate->balance<0){
                     // The courier in debt is paused, not the order (orders have no such columns: the write failed).
                     $delegate->update(['expiration_date' => now()->addHours(2),'connected'=>'inactive']);
                     Notification::send($delegate,new \App\Notifications\NotifyMinWalletBalanceNotification($delegate));
                    }
                    return 'ok'; 
                // }else{
                //       return $this->errorResponse(__('api.charge your wallet first')); 
                // }
                
            }else{
                 return redirect()->back();
            }
        }catch(\Exception $e){
             return redirect()->back();
          }
    }
    
    public function fetchProduct(Request $request)
    {
         if($request->ajax()){
            $product_id = $request->product_id;
            $product = Order::where("id",$product_id)->firstOrFail();
            $data = view('admin.orders.ajax-modal',compact('product','product_id'))->render();
            return response()->json(['options'=>$data,'product'=> $product,'product_id' => $product_id]);
        }

    }
    private function assertAdminOrderAccess(Order $order): void
    {
        if (auth('admin')->check()) {
            // Also protect direct calls with an already-loaded model.
            Order::whereKey($order->getKey())->firstOrFail();
        }
    }
}
