<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\DashboardAccountRole;
use App\Services\Dashboard\DashboardDeviceGate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** The owner approves or refuses the devices that open the dashboard. */
class DashboardDevicesController extends Controller
{
    public function index(DashboardDeviceGate $gate)
    {
        abort_unless(DashboardAccountRole::isOwner(Auth::guard('admin')->user()), 403);
        abort_unless($gate->ready(), 503, 'صفحة الأجهزة تحتاج تحديث قاعدة البيانات.');
        return response()->view('admin.dashboard_devices.index', ['devices'=>$gate->listing()])
            ->header('Cache-Control', 'private, no-store, max-age=0');
    }

    public function decide(Request $request, DashboardDeviceGate $gate, int $device)
    {
        $data = $request->validate(['decision'=>'required|in:approve,reject']);
        abort_unless($gate->ready(), 503);
        $row = $gate->decide($device, $data['decision'], Auth::guard('admin')->user());
        if ($request->expectsJson()) return response()->json(['success'=>true, 'status'=>$row->status]);
        return redirect()->route('dashboard-devices.index')
            ->with('success', $row->status === 'approved' ? 'تمت الموافقة على الجهاز.' : 'تم رفض الجهاز وهيخرج من الداشبورد.');
    }
}
