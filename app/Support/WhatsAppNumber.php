<?php

namespace App\Support;

/**
 * The WhatsApp Business account and number this copy of GO ERP works with. Fasakhansta's own are the ones here; another
 * restaurant starts with none, and gets the ones its owner connects (App\Services\Clients\ClientChannels).
 */
final class WhatsAppNumber
{
    public const HOME_WABA = '468336579702269';
    public const HOME_PHONE = '515388018324075';

    private static string $waba = self::HOME_WABA;
    private static string $phone = self::HOME_PHONE;

    public static function use(string $waba, string $phone): void
    {
        self::$waba = $waba;
        self::$phone = $phone;
    }

    public static function waba(): string
    {
        return self::$waba;
    }

    public static function phone(): string
    {
        return self::$phone;
    }
}
