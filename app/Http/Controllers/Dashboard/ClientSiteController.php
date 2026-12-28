<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Clients\ClientSite;
use App\Services\Clients\RestaurantSetup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** «موقع العملاء»: another restaurant's owner prepares the restaurant's website and chat menu. */
class ClientSiteController extends Controller
{
    private ClientSite $site;

    public function __construct(ClientSite $site)
    {
        $this->site = $site;
        $this->middleware(function ($request, $next) {
            abort_unless(RestaurantSetup::for(Auth::guard('admin')->user()), 404);
            return $next($request);
        });
    }

    public function index()
    {
        return response()->view('admin.clients.site', ['site' => $this->site->settings(), 'branches' => $this->site->branches()])
            ->header('Cache-Control', 'private, no-store, max-age=0');
    }

    public function update(Request $request)
    {
        $values = $request->validate(['headline' => 'nullable|string|max:120', 'color' => ['required', 'regex:/\A#[0-9a-f]{6}\z/i', function ($name, $value, $fail) {
            // White words are written on this colour.
            if (is_string($value) && preg_match('/\A#[0-9a-f]{6}\z/i', $value) && self::contrast($value) < 4.5) $fail('اللون فاتح، والكلام الأبيض مش هيتقري عليه. اختار لون أغمق.');
        }]], ['headline.*' => 'الجملة طويلة (120 حرف بالكتير).', 'color.regex' => 'اللون مش مكتوب صح.']);
        try {
            $this->site->save(['open' => $request->boolean('open'), 'headline' => trim((string) ($values['headline'] ?? '')),
                'color' => strtolower($values['color']), 'automatic_menu' => $request->boolean('automatic_menu')]);
        } catch (HttpException $error) {
            return redirect()->route('client-site.index')->withInput()->with('error', $error->getMessage());
        }
        return redirect()->route('client-site.index')->with('success', $request->boolean('open') ? 'اتحفظ، والموقع مفتوح للعملاء.' : 'اتحفظ. الموقع لسه مقفول.');
    }

    public function branch(Request $request, int $branch)
    {
        $values = $request->validate(['lat' => 'required|numeric|between:22,32', 'lng' => 'required|numeric|between:24,37',
            'radius' => 'required|numeric|min:0.5|max:40', 'km_price' => 'required|numeric|min:0|max:1000', 'min_order_price' => 'nullable|numeric|min:0|max:20000',
            // Past three kilometres the price is by the kilometre alone, so the least price stays below it.
            'min_delivery' => 'nullable|numeric|min:0|max:'.(3 * max(0, (float) $request->input('km_price')))],
            ['lat.*' => 'حط الدبوس على مكان الفرع في الخريطة.', 'lng.*' => 'حط الدبوس على مكان الفرع في الخريطة.',
                'radius.*' => 'نطاق التوصيل من نص كيلو إلى 40 كيلو.', 'km_price.*' => 'اكتب سعر الكيلو (0 لو التوصيل مجاني).', 'min_order_price.*' => 'أقل طلب مش مكتوب صح.',
                'min_delivery.*' => 'أقل سعر توصيل ما يزيدش عن سعر 3 كيلو.']);
        $this->site->saveBranch($branch, $values, Auth::guard('admin')->user());
        return redirect()->route('client-site.index')->with('success', 'مكان الفرع وتوصيله اتحفظوا.');
    }

    /** WCAG contrast of white on this colour. */
    private static function contrast(string $color): float
    {
        $parts = array_map(function ($pair) {
            $part = hexdec($pair) / 255;
            return $part <= 0.04045 ? $part / 12.92 : (($part + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($color, 1), 2));
        return 1.05 / (0.2126 * $parts[0] + 0.7152 * $parts[1] + 0.0722 * $parts[2] + 0.05);
    }
}
