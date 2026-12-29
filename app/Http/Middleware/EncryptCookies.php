<?php

namespace App\Http\Middleware;

use Illuminate\Cookie\Middleware\EncryptCookies as Middleware;

class EncryptCookies extends Middleware
{
    /**
     * The names of the cookies that should not be encrypted.
     *
     * @var array
     */
    protected $except = [
        \App\Support\HostedRestaurant::COOKIE,
    ];

    public function __construct(\Illuminate\Contracts\Encryption\Encrypter $encrypter)
    {
        // One browser visits the shared sign-in page and a restaurant's dashboard: its cookies keep one key.
        parent::__construct(\App\Support\HostedRestaurant::active() ? \App\Support\HostedRestaurant::cookieEncrypter() : $encrypter);
    }
}
