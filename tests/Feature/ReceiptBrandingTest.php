<?php

namespace Tests\Feature;

use App\Support\ReceiptBranding;
use Tests\TestCase;

class ReceiptBrandingTest extends TestCase
{
    private function render(string $branch): string
    {
        $receipt = ['number' => 'TA-1', 'created_at' => '2026-12-10T10:00:00Z', 'channel' => 'takeaway',
            'branch' => ['value' => $branch, 'name' => 'فرع'], 'cashier' => ['name' => ''], 'context' => [], 'items' => [],
            'payment_method' => 'cash', 'payment_label' => 'كاش', 'show_cash_tender' => false, 'subtotal' => '0.00', 'discount' => '0.00',
            'service' => '0.00', 'delivery' => '0.00', 'tax' => '0.00', 'total' => '0.00'];
        return view('admin.printing.receipt', ['receipt' => $receipt, 'kitchenCopy' => false, 'preview' => false])->render();
    }

    public function test_toscanini_receipts_show_the_toscanini_logo(): void
    {
        $html = $this->render('f:364');
        $this->assertStringContainsString('dashboard/branding/toscanini-logo-print.png', $html);
        $this->assertStringNotContainsString('fasakhansta-logo-transparent.png', $html);
    }

    public function test_other_branches_keep_the_fasakhansta_logo(): void
    {
        $html = $this->render('f:100');
        $this->assertStringContainsString('dashboard/branding/fasakhansta-logo-transparent.png', $html);
        $this->assertSame(ReceiptBranding::DEFAULT, ReceiptBranding::for(null));
    }

    public function test_desktop_printing_embeds_the_toscanini_logo(): void
    {
        $html = ReceiptBranding::inlineLogos($this->render('f:364'));
        $png = base64_encode(file_get_contents(public_path('dashboard/branding/toscanini-logo-print.png')));
        $this->assertStringContainsString('src="data:image/png;base64,'.$png.'"', $html);
        $this->assertStringContainsString('data:image/png;base64,', ReceiptBranding::inlineLogos($this->render('f:100')));
    }

    public function test_desktop_printing_refuses_other_images(): void
    {
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        ReceiptBranding::inlineLogos('<img src="https://example.com/x.png">');
    }

    public function test_every_receipt_logo_file_exists(): void
    {
        foreach (ReceiptBranding::logos() as $logo) $this->assertFileExists(public_path($logo));
    }
}
