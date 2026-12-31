<?php

namespace App\Support;

/** Which logo a printed receipt shows. Fasakhansta by default; a branch of another brand gets its own. */
final class ReceiptBranding
{
    public const DEFAULT = ['logo' => 'dashboard/branding/fasakhansta-logo-transparent.png', 'name' => 'فسخانستا'];

    /** Branch value => black-on-transparent logo for thermal paper. */
    private const BRANCHES = [
        'f:364' => ['logo' => 'dashboard/branding/toscanini-logo-print.png', 'name' => 'Toscanini'],
    ];

    /**
     * Branch value => how far its printer needs the receipt moved, in millimetres (minus: to the left). A thermal printer
     * starts printing a few millimetres inside the paper, and how many differs from one model to another.
     */
    private const SHIFTS = ['f:363' => -3.5];

    public static function shift(?array $branch): float
    {
        $value = is_array($branch) && is_string($branch['value'] ?? null) ? $branch['value'] : '';
        return Client::isHome() ? (float) (self::SHIFTS[$value] ?? 0) : 0.0;
    }

    public static function for(?array $branch): array
    {
        $value = is_array($branch) && is_string($branch['value'] ?? null) ? $branch['value'] : '';
        if (!Client::isHome()) return ['logo' => Client::logo(), 'name' => Client::name('ar'), 'title' => self::title($branch)];
        return self::BRANCHES[$value] ?? self::DEFAULT;
    }

    /** Another restaurant's own name above the branch's; none when the branch is called the same. */
    public static function title(?array $branch): ?string
    {
        $name = trim(Client::name('ar'));
        return Client::isHome() || $name === '' || $name === trim((string) ($branch['name'] ?? '')) ? null : $name;
    }

    /** What the desktop program prints without the internet; null on Fasakhansta's own, which it already carries. */
    public static function device(): ?array
    {
        return Client::isHome() ? null : ['name' => Client::name('ar'), 'logo' => '/'.Client::logo()];
    }

    /** Every logo a receipt may embed, relative to public/. */
    public static function logos(): array
    {
        if (!Client::isHome()) return [Client::logo()];
        return array_values(array_unique(array_merge([self::DEFAULT['logo']], array_column(self::BRANCHES, 'logo'))));
    }

    /** Desktop printing: embeds each receipt logo as data; any other image refuses the print (503). */
    public static function inlineLogos(string $html): ?string
    {
        return preg_replace_callback('~(<img\b[^>]*\bsrc=)["\x27]([^"\x27]+)["\x27]~i', function ($m) {
            $logo = null;
            foreach (self::logos() as $allowed) if (str_ends_with($m[2], '/'.$allowed)) $logo = public_path($allowed);
            abort_unless($logo !== null && is_file($logo), 503);
            return $m[1].'"data:image/png;base64,'.base64_encode(file_get_contents($logo)).'"';
        }, $html);
    }
}
