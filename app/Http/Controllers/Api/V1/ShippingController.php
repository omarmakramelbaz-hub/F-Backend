<?php

namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Payment\PaymobController;
use App\Http\Controllers\Controller;
use App\Models\Shipping;
use App\Models\Order;
use App\Models\Wallet;
use App\Models\User;
use App\Models\GeneralSettings;
use Illuminate\Http\Request;
use App\Http\Requests\Api\Shipping\ShippingRequest;
use App\Http\Requests\Api\Shipping\ShippingPaymentRequest;
use App\Http\Requests\Api\Shipping\UpdateActualPriceRequest;
use App\Http\Requests\Api\Shipping\AcceptDelegateRequest;
use App\Http\Traits\ApiResponses;
use JWTAuth;
use Validator;
use Auth;
use App\Http\Resources\Api\User\OrderResource;
use App\Http\Resources\Api\Auth\UserDataResource;
use App\Http\Resources\Api\Auth\UserResource;
use App\Http\Resources\Api\ShippingResource;
use Notification;
use Mail;
use App\Events\DelegateUpdated;
use App\Events\ShippingUpdated;
use App\Models\DelegateNotification;
use App\Services\GoPayments\OrderPayments;
use Illuminate\Support\Facades\DB;
class ShippingController extends Controller {

    use ApiResponses;
  
      //  ===================================================================================
      //  =============================================cart==================================
      //  ===================================================================================

    public function store(ShippingRequest $request,GeneralSettings $setting){
        $order=auth('api')->user()->orders()->has('paid')->whereNull('status')->where('type','shipping')->first();

        if($order==null){
            if (auth('api')->user()->app_scope === 'go') OrderPayments::assertMethod($request->payment_type);
            $order=Order::create([
                'user_id'=>auth('api')->user()->id,
                // 'status'=>'pending',
                'type'=>'shipping',
                'order_type'=>'shipping',
                // 'delegate_from_out'=>'out_resturant',
                'delivery_price'=>$request->actual_price,
                'payment_type'=>$request->payment_type
                
            ]);

            // The request's own details, then what the server decides: the request never names another user or order.
            $cart= Shipping::create(array_merge($request->except(['payment_type', 'id', 'user_id', 'order_id', 'created_at', 'updated_at']), [
             'user_id'=>auth('api')->user()->id,
             'order_id'=>$order->id,
             ]));
             

                if (auth('api')->user()->app_scope === 'go') {
                    DB::transaction(fn() => app(OrderPayments::class)->deferShipping($order),3);
                    $this->searchDelegates($order->id);
                    return $this->successResponse(ShippingResource::make($order->refresh()), __('api.order created successfully'));
                }

                if($request->payment_type == 'online'){
                return (new PaymobController)->checkingOut(
                        'paymob_card_payment',
                        config('services.paymob.card_integration_id'),
                        $order->id,
                        config('services.paymob.card_iframe_id'));
             }else if ($request->payment_type == 'v_cash')
             {
                return (new PaymobController)->checkingOut(
                        'paymob_mobile_wallet_payment',
                        config('services.paymob.wallet_integration_id'),
                        $order->id,
                        $order->user_address?->mobile);
             }else if($request->payment_type == 'wallet'){
                 // Taken in one step, only while the balance covers it: two requests at once never spend the same money.
                 $amount = $order->grand_total;
                 if($amount > 0 && \Illuminate\Support\Facades\DB::table('users')->where('id', auth('api')->id())->where('balance', '>=', $amount)->decrement('balance', $amount)){
                     Wallet::create([
                         'from_user' => auth('api')->user()->id,
                         'to_user' => null,
                         'status' => 'completed',
                         'payment' => 'wallet',
                         'type' => 'transfer',
                         'amount' => $amount,
                         'order_id'=>$order->id
                         ]);
                    $order->update([
                        'status' => 'pending',
                        ]);
                    $customer = User::withoutGlobalScopes()->find(auth('api')->id());
                    if ($customer) app(\App\Services\Dashboard\OrderProviderDelivery::class)->event(new \App\Events\BalanceUpdated($customer, $customer->id));
                     $this->searchDelegates($order->id);
                    // (new \App\Http\Controllers\Dashboard\OrderController)->transferPrice($order->id);
                 }
                 else{
                     return $this->errorResponse(__('api.charge your wallet first'));
                 }
             }elseif($request->payment_type == 'cash'){
                 $order->update([
                        'status' => 'pending',
                        ]);
                    $this->searchDelegates($order->id);

             }
             $order_data=ShippingResource::make($order);
        return $this->successResponse($order_data,__('api.order created successfully'));
        }else{
                    return $this->errorResponse(__('api.complete old order first'));

        }
    
        
       
    }

     
         //  ===================================================================================
         //  =============================================orders================================
        //  ===================================================================================

public function order_payment(ShippingPaymentRequest $request,GeneralSettings $setting){
         $order=auth('api')->user()->orders()->where('type','shipping')->whereNull('status')->first();
        //  dd($order->carts->count());
      
         if($order  && $order->grand_total > 0){
           
             // Only what the customer chooses at payment: never the price agreed before, the parties or the order's state.
             $updated = $order->update($request->except(array_merge(\App\Services\Orders\CustomerOrderFields::SERVER_DECIDES,
                 \App\Services\Orders\CustomerOrderFields::SHIPPING_PAYMENT_DECIDES)) + ['created_at' => now()]);
             $order_data=new OrderResource($order);
              
                
            if($request->payment_type == 'online'){
                return (new PaymobController)->checkingOut(
                        'paymob_card_payment',
                        config('services.paymob.card_integration_id'),
                        $order->id,
                        config('services.paymob.card_iframe_id'));
             }else if ($request->payment_type == 'v_cash')
             {
                return (new PaymobController)->checkingOut(
                        'paymob_mobile_wallet_payment',
                        config('services.paymob.wallet_integration_id'),
                        $order->id,
                        $order->user_address?->mobile);
             }else if($request->payment_type == 'wallet'){
                 // Taken in one step, only while the balance covers it: two payments at once never spend the same money.
                 $amount = $order->grand_total;
                 if($amount > 0 && \Illuminate\Support\Facades\DB::table('users')->where('id', auth('api')->id())->where('balance', '>=', $amount)->decrement('balance', $amount)){
                     Wallet::create([
                         'from_user' => auth('api')->user()->id,
                         'to_user' => null,
                         'status' => 'completed',
                         'payment' => 'wallet',
                         'type' => 'transfer',
                         'amount' => $amount,
                         'order_id'=>$order->id
                         ]);
                      $order->update([
                        'status' => 'pending',
                        ]);
                    $customer = User::withoutGlobalScopes()->find(auth('api')->id());
                    if ($customer) app(\App\Services\Dashboard\OrderProviderDelivery::class)->event(new \App\Events\BalanceUpdated($customer, $customer->id));
                    return $this->searchDelegates($order->id);
                 }
                 else{
                     return $this->errorResponse(__('api.charge your wallet first'));
                 }
             }elseif($request->payment_type == 'cash'){
                  $order->update([
                        'status' => 'pending',
                        ]);
                return $this->searchDelegates($order->id);

             }
             
            
         }
         return $this->errorResponse(__('api.cannot create order'));
     }


     


    public function searchDelegates($order_id){
        // dd(request()->all());
        $order = Order::where('id',$order_id)->first();
        if ($order?->user?->app_scope === 'go') {
            app(\App\Services\GoDelivery\Dispatch::class)->dispatch($order);
            return 'success';
        }
        $latitude = (float) $order->shipping?->from_lat;
        $longitude = (float) $order->shipping?->from_lng;
        $setting=app(GeneralSettings::class);
        // return [$latitude,$longitude];
        $delegates = User::where('connected','active')->where('status','accepted')->where('account_type','delegate')->when($order->user?->app_scope==='go',fn($q)=>$q->where('balance','>=','50.00'))->select(\DB::raw('*, ( 6367 * acos( cos( radians('.$latitude.') ) * cos( radians( lat ) ) * 
          cos( radians( lng ) - radians('.$longitude.') ) + sin( radians('.$latitude.') ) * sin( radians( lat ) ) ) ) AS distance'))
        ->having('distance', '<', 10)
        ->orderBy('distance')->get();
        $order->update(['delegate_id' => null]);
        // dd($delegates);
        //send notification for all delegates
        if($delegates){
        
            foreach($delegates as $key => $value){

                $order->update(['delegate_from_out' => 'out_resturant']);
                $delegte=DelegateNotification::where([
                    'delegate_id' => $value->id,
                    'order_id' => $order->id,
                    ])->delete();
               
                DelegateNotification::create([
                    'delegate_id' => $value->id,
                    'order_id' => $order->id,
                    ]);
                broadcast(new DelegateUpdated($order,1,$value->id));
                Notification::send($value,new \App\Notifications\NotifyDelegatesNewOrderNotification($order));
            }
        } 
       return "success";
    }
    
    
    public function search_deleagates(Request $request){
        // dd(request()->all());
        $request->validate(['lat' => 'required|numeric|between:-90,90', 'lng' => 'required|numeric|between:-180,180']);
        // Written into the distance query below: only ever numbers.
        $latitude = (float) $request->lat;
        $longitude = (float) $request->lng;
        $setting=app(GeneralSettings::class);
        // return [$latitude,$longitude];
        if (auth('api')->user()->app_scope === 'go') {
            $candidates = app(\App\Services\GoDelivery\Dispatch::class)->candidates($latitude, $longitude)->keyBy('id');
            $delegates = User::withoutGlobalScopes()->whereIn('id', $candidates->keys())->get();
            foreach ($delegates as $delegate) {
                $delegate->lat = $candidates[$delegate->id]->lat;
                $delegate->lng = $candidates[$delegate->id]->lng;
            }
        } else {
        $delegates = User::where('connected','active')->where('account_type','delegate')->select(\DB::raw('*, ( 6367 * acos( cos( radians('.$latitude.') ) * cos( radians( lat ) ) * 
          cos( radians( lng ) - radians('.$longitude.') ) + sin( radians('.$latitude.') ) * sin( radians( lat ) ) ) ) AS distance'))
        ->having('distance', '<', 10)
        ->orderBy('distance')->get();
        }
        // dd($delegates);

        if (request()->wantsJson() || request()->is('api/*')) {
            $usersData=UserDataResource::collection($delegates);
            $order=Order::where('user_id',auth('api')->user()->id)->where('type','shipping')->where('status','pending')->first();
              $order_data=$order?ShippingResource::make($order):null;

            return $this->successResponse(['user_data'=>$usersData,'shipping_order_id'=>$order?$order->id:0,'order_data'=>$order_data,'shipping_min_price_precentage'=>(double)$setting->shipping_min_price,
            'shipping_km_price'=>(double)$setting->shipping_km_price,
            'default_0_1'=>(double)$setting->default_0_1,
            'default_1_2'=>(double)$setting->default_1_2,
            'default_2_3'=>(double)$setting->default_2_3,
            'go_drive_block'=>auth('api')->user()->go_drive_block,
            ],__('api.success data'));
        }else{
            
            return redirect()->back()->with('success_code', 5);
        }
    }
    public function updated_actual_price(UpdateActualPriceRequest $request,GeneralSettings $setting){
        $customerId = (int) auth('api')->id();
        $result = DB::transaction(function () use ($request, $setting, $customerId) {
            $order = Order::withoutGlobalScopes()->where('user_id', $customerId)->where('type', 'shipping')->whereKey($request->order_id)->lockForUpdate()->first();
            if (!$order) return $this->errorResponse(__('api.order not found'));
            if ($order->status != 'pending') return $this->errorResponse(__('api.can not update price now'));
            $shipping = $order->shipping;
            $newPrice = round((float) $request->new_price, 2);
            $expected = (float) $shipping->expected_price;
            $lowest = $expected - ($expected * ((float) $setting->shipping_min_price / 100));
            if ($newPrice <= 0 || $newPrice < $lowest) return $this->errorResponse(__('api.price must be greater than or  equal ').$lowest);
            // A GO request is paid only once a courier's fare is accepted: nothing was taken yet.
            if ($order->payment_type != 'cash' && !OrderPayments::record((int) $order->id)) {
                // Paid ahead: the customer is refunded a lower price's difference, or pays a higher one's (only from his balance).
                $difference = round((float) $shipping->actual_price - $newPrice, 2);
                if ($difference > 0) {
                    DB::table('users')->where('id', $customerId)->increment('balance', $difference);
                    Wallet::create(['to_user' => $customerId, 'amount' => $difference, 'payment' => 'wallet', 'type' => 'transfer', 'order_id' => $order->id, 'status' => 'completed']);
                    $refund = $difference;
                } elseif ($difference < 0) {
                    $extra = -$difference;
                    if (!DB::table('users')->where('id', $customerId)->where('balance', '>=', $extra)->decrement('balance', $extra)) {
                        return $this->errorResponse(__('api.charge your wallet first'));
                    }
                    Wallet::create(['from_user' => $customerId, 'amount' => $extra, 'payment' => 'wallet', 'type' => 'transfer', 'order_id' => $order->id, 'status' => 'completed']);
                }
            }
            $shipping->update(['actual_price' => $newPrice]);
            $order->update(['delivery_price' => $newPrice]);
            return ['order' => $order, 'refund' => $refund ?? 0];
        });
        if (!is_array($result)) return $result;
        $customer = User::withoutGlobalScopes()->find($customerId);
        if ($customer && $result['refund'] > 0) Notification::send($customer, new \App\Notifications\NotifyOrderPriceTransferToWalletNotification($result['order'], $result['refund']));
        if ($customer) app(\App\Services\Dashboard\OrderProviderDelivery::class)->event(new \App\Events\BalanceUpdated($customer, $customer->id));
        $this->searchDelegates($result['order']->id);
        return $this->successResponse(new OrderResource($result['order']), __('api.order updated successfully'));
    }

    public function get_orders(){
        $orders=Order::whereNotNull('status')->where('user_id',auth('api')->user()->id)->where('type','shipping')
        ->when(request()->has('status'),function($q){
            $q->where('status',request()->status);
        })
        ->orderBy('created_at','desc')->get();
        $order_data=ShippingResource::collection($orders);
            return $this->successResponse($order_data,__('api.success data'));

    }
    public function single_order($id){
        $orders=Order::where('user_id',auth('api')->user()->id)->where('id',$id)->where('type','shipping')->first();
        $order_data=ShippingResource::make($orders);
            return $this->successResponse($order_data,__('api.success data'));

    }
    public function accepted_delegates($order_id){
        // A customer sees the couriers' offers on their own delivery request only.
        if(!Order::where('id',$order_id)->where('user_id',auth('api')->id())->where('type','shipping')->exists()){
            return $this->errorResponse(__('api.order not found'));
        }
        $offers=DelegateNotification::where('order_id',$order_id)
            ->whereIn('status' , ['accepted','price_revision'])->get()->keyBy('delegate_id');
        $delegates=User::whereIn('id',$offers->keys())->get();
        $usersData=$delegates->map(function($delegate) use ($offers){
            $offer=$offers->get($delegate->id);
            $data=(new UserDataResource($delegate))->resolve();
            $data['offer_price']=$offer ? (float) $offer->offer_price : null;
            $data['offer_status']=$offer ? $offer->status : null;
            return $data;
        })->values();
        $order=Order::find($order_id);
         $order_data=ShippingResource::make($order);
        $activeOffer = null;
        if($order && $order->delegate_id){
            $activeOffer = DelegateNotification::where('order_id',$order->id)
                ->where('delegate_id',$order->delegate_id)
                ->where('status','price_revision')->first();
        }
        return $this->successResponse([
            'delegates'=>$usersData,
            'order'=>$order_data,
            'active_offer'=>$activeOffer ? [
                'delegate_id'=>$activeOffer->delegate_id,
                'price'=>(float)$activeOffer->offer_price,
                'status'=>$activeOffer->status,
            ] : null,
        ],__('api.success data'));
    }
    
    /**
     * The customer accepts (or declines) a courier's offer on their own delivery request. Accepting charges the courier
     * the app's commission once: the order, the offer and the courier are locked and checked again inside one
     * transaction, so two taps (or two couriers at once) never charge twice nor leave a charged courier unassigned.
     */
    public function accept_delegate(AcceptDelegateRequest $request){
        $customerId = (int) auth('api')->id();
        $order = Order::where('id', $request->order_id)->where('user_id', $customerId)->where('type', 'shipping')->first();
        if(!$order){
            return $this->errorResponse(__('api.order not found'));
        }

        if($request->status != 'accepted'){
            $offer = DelegateNotification::where('order_id', $order->id)->where('delegate_id', $request->delegate_id)->first();
            if(!$offer){
                return $this->errorResponse(__('api.delegate not found'));
            }
            // The courier already taken on this request is not dropped from here.
            if((int) $order->delegate_id === (int) $request->delegate_id && $order->status !== 'pending'){
                return $this->errorResponse(__('api.already accepted delegate'));
            }
            $offer->delete();
            $value = User::find($request->delegate_id);
            if($value){
                broadcast(new DelegateUpdated($order, 1, $value->id));
                Notification::send($value, new \App\Notifications\NotifyDelegatesShippingOrderStatusNotification($order, $request->status));
            }
            return $this->successResponse(ShippingResource::make($order), __('api.declined order successfully'));
        }

        $setting = app(GeneralSettings::class);
        $result = DB::transaction(function () use ($order, $request, $setting) {
            $locked = Order::where('id', $order->id)->lockForUpdate()->first();
            if(!$locked || $locked->status !== 'pending'){
                return __('api.already accepted delegate');
            }
            $offer = DelegateNotification::where('order_id', $locked->id)->where('delegate_id', $request->delegate_id)
                ->where('status', 'accepted')->lockForUpdate()->first();
            if(!$offer || $offer->offer_price === null){
                return __('api.delegate not found');
            }
            $delegate = User::where('account_type', 'delegate')->where('id', $request->delegate_id)->lockForUpdate()->first();
            if(!$delegate){
                return __('api.delegate not found');
            }
            // The delegate's offer is stored on the shipping order before customer confirmation. Commission is charged
            // only here, after both sides have agreed to the request.
            $finalPrice = (float) $offer->offer_price;
            $commission = round($finalPrice * (max(0, (float) $setting->shipping_min_price) / 100), 2);
            if($commission > 0 && !DB::table('users')->where('id', $delegate->id)->where('balance', '>=', $commission)->decrement('balance', $commission)){
                return __('api.charge your wallet first');
            }
            $locked->update(['status'=>'accepted', 'delegate_id'=>$delegate->id, 'delivery_price'=>$finalPrice]);
            if($locked->shipping){
                $locked->shipping->update(['actual_price'=>$finalPrice]);
            }
            // Make the accepted driver exclusive; all other offers are closed.
            DelegateNotification::where('order_id', $locked->id)->where('delegate_id', '!=', $delegate->id)->delete();
            if($commission > 0){
                Wallet::create(['from_user'=>$delegate->id, 'to_user'=>null, 'status'=>'completed', 'payment'=>'wallet',
                    'type'=>'transfer', 'amount'=>$commission, 'order_id'=>$locked->id]);
                // The commission is the app's: its balance shows it, as an order's commission.
                app(\App\Services\Dashboard\LegacyOrderCompletion::class)->incrementAppBalance(\App\Services\GoServices\Money::minor(number_format($commission, 2, '.', '')));
            }
            // Persist exactly what was charged for this mutually accepted final fare. Future revisions settle against
            // this amount, never against an unaccepted offer.
            $offer->update(['commission_amount'=>$commission]);
            app(OrderPayments::class)->acceptShipping($locked->refresh());
            return $delegate;
        });
        if(is_string($result)){
            return $this->errorResponse($result);
        }

        $order->refresh();
        // The fare and the money are settled: a failed notification never tells the customer the acceptance failed.
        try {
            Notification::send($result, new \App\Notifications\NotifyDelegateAfterOrderAcceptedByUser($order));
            broadcast(new DelegateUpdated($order, 1, $result->id));
            broadcast(new ShippingUpdated($order, 1, $order->user_id));
        } catch (\Throwable $e) {
            \Log::warning('Accepted delivery notification unavailable', ['order_id' => $order->id]);
        }
        return $this->successResponse(ShippingResource::make($order), __('api.accept order successfully'));
    }
}
