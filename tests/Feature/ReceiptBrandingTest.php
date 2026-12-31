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

    public function test_a_branch_whose_printer_starts_inside_the_paper_has_its_receipt_moved(): void
    {
        $this->assertStringContainsString('style="--ft-shift:-3.5mm"', $this->render('f:363'));
        $this->assertStringNotContainsString('style="--ft-shift', $this->render('f:100'));
        $this->assertSame(0.0, ReceiptBranding::shift(null));
    }

    public function test_toscanini_items_print_without_a_unit_and_the_technician_label(): void
    {
        $receipt = ['number' => 'TA-1', 'created_at' => '2026-12-10T10:00:00Z', 'channel' => 'takeaway', 'cashier' => ['name' => ''],
            'context' => ['barber_name' => 'أحمد'], 'payment_method' => 'cash', 'payment_label' => 'كاش', 'show_cash_tender' => false,
            'items' => [['name' => 'قص شعر', 'quantity' => '1.000', 'quantity_mode' => 'weight', 'unit_price' => '150.00', 'total' => '150.00']],
            'subtotal' => '150.00', 'discount' => '0.00', 'service' => '0.00', 'delivery' => '0.00', 'tax' => '0.00', 'total' => '150.00'];
        $render = fn ($branch) => view('admin.printing.receipt', ['receipt' => $receipt + ['branch' => ['value' => $branch, 'name' => 'فرع']],
            'kitchenCopy' => false, 'preview' => false])->render();
        $toscanini = $render('f:364');
        $this->assertStringNotContainsString(__('takeaway.kg'), $toscanini);
        $this->assertStringContainsString('<bdi>1</bdi></span>', $toscanini);
        $this->assertStringContainsString('الفني', $toscanini);
        $this->assertStringNotContainsString('الحلاق', $toscanini);
        $this->assertStringContainsString(__('takeaway.kg'), $render('f:100'));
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
