<?php

namespace App\Support;

/** Whose copy of GO ERP this is (config/client.php): Fasakhansta's own site, or another restaurant's. */
final class Client
{
    public const HOME = 'fasakhansta';
    /** In public/ of another restaurant's copy only. */
    public const MARKER = 'another-restaurant.txt';

    /** Fasakhansta's own accounts and numbers written in the configuration, and what another restaurant starts with. */
    private const HOME_VALUES = [
        'services.fcm.project_id' => ['fasakhaninjatest', null],
        'services.support_chat.project_id' => ['fasakha-16ecd', null],
        'services.google.client_id' => ['224648167390-efdtr7rjcnept7eiml1d642sdn8n9ki7.apps.googleusercontent.com', null],
        'services.google.android_client_id' => ['224648167390-d4fc6jflatn61r66guemktla3itbsqum.apps.googleusercontent.com', null],
        'services.meta_conversions.android_package' => ['com.smartvision.faskhanista', null],
        'services.meta_conversions.ios_bundle_id' => ['com.faskhaninja.clients', null],
        'mail.from.address' => ['info@faskhansta.com', null],
        'mail.from.name' => ['Fasakha Ninja', 'GO ERP'],
        'dashboard_payments.alternatives.online' => [['5971490'], []],
        'takeaway.pinned_branches' => [['f:363', 'f:364'], []],
    ];

    public static function isHome(): bool
    {
        return self::code() === self::HOME;
    }

    /** The Windows program's file as people download it. */
    public static function installer(): string
    {
        return self::isHome() ? 'Fasakhansta-POS-Setup.exe' : 'GO-ERP-POS-Setup.exe';
    }

    public static function code(): string
    {
        return (string) config('client.code', self::HOME);
    }

    /** The restaurant's name in the page's language, or in the one asked for. */
    public static function name(?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'ar'
            ? (string) config('client.name_ar', 'فسخانستا') : (string) config('client.name_en', 'Fasakhansta');
    }

    public static function logo(): string
    {
        return (string) config('client.logo', 'dashboard/branding/fasakhansta-logo-transparent.png');
    }

    /** The shop fronts on the owner's home, each with the restaurant's own name on its sign. */
    public static function storeSigns(): array
    {
        $files = array_map(fn ($n) => 'dashboard/branding/go-store-'.$n.'-20261127.svg', [1, 2, 3, 4]);
        if (self::isHome()) return array_map('asset', $files);
        $name = mb_strimwidth(trim(self::name('ar')), 0, 22, '…');
        $size = max(9, min(22, (int) floor(170 / max(1, mb_strlen($name)))));
        return array_map(fn ($file) => 'data:image/svg+xml;base64,'.base64_encode(str_replace(['font-size="22"', 'فسخانستا'],
            ['font-size="'.$size.'"', htmlspecialchars($name, ENT_QUOTES | ENT_XML1, 'UTF-8')], (string) file_get_contents(public_path($file)))), $files);
    }

    /** A text written for Fasakhansta, with this restaurant's name in it. */
    public static function text(string $text): string
    {
        return self::isHome() ? $text : preg_replace(['/فسخانستا|فسخانينجا/u', '/fasakhansta|faskhansta|faskhanista|faskhaninja|fasakha ninja/i'],
            [addcslashes(self::name('ar'), '\\$'), addcslashes(self::name('en'), '\\$')], $text);
    }

    /**
     * Another restaurant never works with Fasakhansta's accounts: whatever it has not set for itself stays empty. The
     * assistant that answers customers knows only Fasakhansta's menu, prices and branches, so it stays off there.
     */
    public static function configure(): void
    {
        WhatsAppNumber::use(self::isHome() ? WhatsAppNumber::HOME_WABA : '', self::isHome() ? WhatsAppNumber::HOME_PHONE : '');
        if (self::isHome()) return;
        $changes = [];
        foreach (self::HOME_VALUES as $key => [$home, $neutral]) if (config($key) === $home) $changes[$key] = $neutral;
        config($changes + [
            'whatsapp_cart.branch_aliases' => [],
            'crm_whatsapp.feedback_body' => self::text((string) config('crm_whatsapp.feedback_body')),
            'fasakhansta_ai_training.comments_enabled' => false,
            'fasakhansta_ai_training.messages_enabled' => false,
            'fasakhansta_ai_training.messages_api_key' => null,
            'meta_comment_ai.api_key' => null,
            'whatsapp_orders.enabled' => false,
            'whatsapp_orders.api_key' => null,
        ]);
    }
}
