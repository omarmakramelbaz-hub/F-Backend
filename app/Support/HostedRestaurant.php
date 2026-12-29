<?php

namespace App\Support;

use App\Database\SchemaMemory;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * A restaurant that works from this same site: its owner signs in on the same page, and from then on every request of
 * that browser is answered from the restaurant's own database, files, cache, sessions and keys. The switch happens
 * before anything else starts (App\Http\Bootstrap\SelectRestaurant), so the code never sees two restaurants at once.
 * Whatever Fasakhansta set in its .env (accounts, payment, messages, AI, mail) is emptied there, by default.
 */
final class HostedRestaurant
{
    /** Which restaurant this browser signed in to; signed, and holding nothing private. */
    public const COOKIE = 'go_restaurant';
    /** The one-time pass from the sign-in page to the restaurant's own dashboard. */
    public const ENTRY = 'go_restaurant_entry';
    /** The environment value that makes an artisan command work for one restaurant. */
    public const ENVIRONMENT = 'GO_RESTAURANT';
    public const CODE = '[a-z][a-z0-9-]{1,38}[a-z0-9]';

    /** Configuration that describes how the program runs, not whose accounts it uses. Any other file starts empty. */
    private const SHARED = ['app', 'auth', 'cache', 'charts', 'ckeditor', 'client', 'cors', 'database', 'filesystems', 'hashing', 'jwt',
        'logging', 'media-library', 'permission', 'queue', 'session', 'settings', 'snappy', 'translatable', 'view'];

    private static ?string $homeStorage = null;
    private static ?string $homeKey = null;

    /** The restaurant this request works for, or null on Fasakhansta's own dashboard. */
    public static function code(): ?string
    {
        $code = config('client.hosted');
        return is_string($code) && $code !== '' ? $code : null;
    }

    public static function active(): bool
    {
        return self::code() !== null;
    }

    public static function valid(?string $code): bool
    {
        return is_string($code) && preg_match('/\A'.self::CODE.'\z/', $code) === 1 && $code !== Client::HOME;
    }

    public static function directory(string $code): string
    {
        if (!self::valid($code)) throw new \InvalidArgumentException('Not a restaurant code.');
        return self::homeStorage().'/restaurants/'.$code;
    }

    /** The restaurant's name, logo and database, or null for one that is not ready. */
    public static function profile(?string $code): ?array
    {
        if (!self::valid($code)) return null;
        $raw = @file_get_contents(self::directory($code).'/profile.json');
        $profile = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($profile) && ($profile['code'] ?? null) === $code && is_string($profile['name'] ?? null)
            && preg_match('/\A[a-z0-9_]{3,64}\z/', $profile['database'] ?? '') === 1 ? $profile : null;
    }

    /** Creates the restaurant's folders and keeps its profile, written whole. */
    public static function save(array $profile): void
    {
        $directory = self::directory($profile['code']);
        foreach (['app/public', 'app/private', 'framework/cache/data', 'framework/sessions'] as $folder)
            if (!is_dir($directory.'/'.$folder) && !mkdir($directory.'/'.$folder, 0755, true) && !is_dir($directory.'/'.$folder))
                throw new \RuntimeException('The restaurant\'s folders could not be made.');
        // Its photos are served by the web server from Fasakhansta's public storage, under the restaurant's own address.
        $public = self::homeStorage().'/app/public/restaurants';
        if (!is_dir($public) && !mkdir($public, 0755, true) && !is_dir($public)) throw new \RuntimeException('The photos folder could not be made.');
        $link = $public.'/'.$profile['code'];
        if (!is_link($link) && !symlink($directory.'/app/public', $link)) throw new \RuntimeException('The photos folder could not be linked.');
        $temporary = $directory.'/profile.json.'.bin2hex(random_bytes(6));
        $content = json_encode($profile, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (file_put_contents($temporary, $content) !== strlen($content) || !chmod($temporary, 0640) || !rename($temporary, $directory.'/profile.json'))
            throw new \RuntimeException('The restaurant\'s profile could not be kept.');
    }

    /**
     * The restaurant a request belongs to. Only the dashboard follows the cookie: the website, the apps and every
     * notice from Meta or the payment company always reach Fasakhansta's own site. The sign-in page is shared.
     */
    public static function fromRequest($request): ?string
    {
        $path = trim($request->path(), '/');
        if (preg_match('~\Astorage/restaurants/('.self::CODE.')/thumbs/~', $path, $match)) return $match[1];
        if (preg_match('~\Aapi/desktop-sync/v1/(?:sync|release)\z~', $path)) {
            // The desktop program's key names its restaurant: "<code>.<key>".
            if (!preg_match('/\ABearer ('.self::CODE.')\.([a-f0-9]{64})\z/', (string) $request->headers->get('Authorization'), $match)) return null;
            if (self::profile($match[1]) === null) return null;
            $request->headers->set('Authorization', 'Bearer '.$match[2]);
            return $match[1];
        }
        if (in_array($path, ['admin/login', 'admin/signin'], true)) return null;
        if (!preg_match('~\A(?:admin(?:/|\z)|change-language/|generate-qr/|download-daily-report-pdf\z|broadcasting/auth\z)~', $path)) return null;
        return self::fromCookie($request);
    }

    public static function fromCookie($request): ?string
    {
        $value = $request->cookies->get(self::COOKIE);
        if (!is_string($value) || !preg_match('/\A('.self::CODE.')\.([a-f0-9]{64})\z/', $value, $match)) return null;
        return hash_equals(self::sign($match[1]), $match[2]) && self::profile($match[1]) !== null ? $match[1] : null;
    }

    public static function cookie(string $code, bool $remember, bool $secure): Cookie
    {
        return Cookie::create(self::COOKIE, $code.'.'.self::sign($code), $remember ? time() + 5 * 365 * 86400 : 0, '/', null, $secure, true, false, 'lax');
    }

    public static function forgetCookie(): Cookie
    {
        return Cookie::create(self::COOKIE, '', 1, '/', null, null, true, false, 'lax');
    }

    /** Cookies are read and written with Fasakhansta's key everywhere: one browser visits both. */
    public static function cookieEncrypter(): Encrypter
    {
        return new Encrypter(self::parseKey(self::homeKey()), (string) config('app.cipher'));
    }

    /** From here on this process works for the restaurant only. */
    public static function select(Application $app, string $code): void
    {
        $profile = self::profile($code);
        if ($profile === null) throw new \RuntimeException('No such restaurant.');
        if (self::active()) throw new \RuntimeException('This process already works for a restaurant.');
        $config = $app['config'];
        $home = self::homeStorage();
        $key = self::homeKey();
        $directory = self::directory($code);
        $app->useStoragePath($directory);

        foreach (self::emptyConfiguration($app) as $name => $values) $config->set($name, $values);
        foreach ($config->get('filesystems.disks', []) as $name => $disk) {
            if (($disk['driver'] ?? null) !== 'local') { $config->set('filesystems.disks.'.$name, null); continue; }
            $config->set('filesystems.disks.'.$name.'.root', self::moved($disk['root'], $home, $directory));
            if (isset($disk['url'])) $config->set('filesystems.disks.'.$name.'.url', preg_replace('~/storage(?=/|\z)~', '/storage/restaurants/'.$code, $disk['url'], 1));
        }
        $config->set([
            // Services with keys of their own that nothing here uses.
            'cache.stores.dynamodb' => null,
            'queue.connections.sqs' => null,
            'client.code' => $code,
            'client.hosted' => $code,
            'client.registry' => false,
            'client.name_ar' => $profile['name'],
            'client.name_en' => $profile['name_en'] ?? $profile['name'],
            'client.logo' => $profile['logo'] ?? 'dashboard/branding/go-erp-icon.png',
            'database.connections.mysql.url' => null,
            'database.connections.mysql.database' => $profile['database'],
            'cache.prefix' => $config->get('cache.prefix').'_r_'.$code,
            'cache.stores.file.path' => $directory.'/framework/cache/data',
            'session.files' => $directory.'/framework/sessions',
            // No worker looks into a restaurant's own queue: its work is done at once.
            'queue.default' => 'sync',
            'mail.default' => 'array',
            'broadcasting.default' => 'null',
            // Nothing signed or encrypted for one restaurant opens at another, nor at Fasakhansta's.
            'app.key' => 'base64:'.base64_encode(hash_hmac('sha256', 'restaurant-key:'.$code, self::parseKey($key), true)),
            'jwt.secret' => hash_hmac('sha256', 'restaurant-jwt:'.$code, self::parseKey($key)),
        ]);
    }

    /** Does one piece of work inside a restaurant, then comes back exactly as before. Never inside a transaction. */
    public static function within(string $code, \Closure $work)
    {
        if (DB::transactionLevel() > 0) throw new \RuntimeException('A restaurant cannot be opened inside a transaction.');
        $app = app();
        $before = $app['config']->all();
        $storage = $app->storagePath();
        try {
            self::select($app, $code);
            self::startOver($app);
            return $work();
        } finally {
            $app['config']->set($before);
            $app->useStoragePath($storage);
            self::startOver($app);
        }
    }

    /** What was already built from the configuration is built again from the new one. */
    private static function startOver(Application $app): void
    {
        DB::purge();
        foreach (['cache', 'cache.store', 'cache.psr6', 'filesystem', 'filesystem.disk', 'encrypter', \Spatie\Permission\PermissionRegistrar::class] as $name)
            $app->forgetInstance($name);
        foreach (['cache', 'cache.store', 'filesystem', 'encrypter', 'db.schema'] as $name) Facade::clearResolvedInstance($name);
        SchemaMemory::forgetThisProcess();
        Client::configure();
    }

    /** Every other configuration file as a new site with an empty .env reads it. */
    private static function emptyConfiguration(Application $app): array
    {
        $empty = \Dotenv\Repository\RepositoryBuilder::createWithNoAdapters()->make();
        $swap = \Closure::bind(function ($repository) {
            $before = static::$repository;
            static::$repository = $repository;
            return $before;
        }, null, Env::class);
        $before = $swap($empty);
        try {
            $values = [];
            foreach (glob($app->configPath('*.php')) as $file) {
                $name = basename($file, '.php');
                if (!in_array($name, self::SHARED, true)) $values[$name] = (static fn () => require $file)();
            }
            return $values;
        } finally {
            $swap($before);
        }
    }

    private static function moved(string $path, string $from, string $to): string
    {
        return strncmp($path, $from, strlen($from)) === 0 ? $to.substr($path, strlen($from)) : $to.'/app';
    }

    private static function sign(string $code): string
    {
        return hash_hmac('sha256', 'restaurant-cookie:'.$code, self::parseKey(self::homeKey()));
    }

    private static function homeStorage(): string
    {
        // Kept from the first question, which always comes before any restaurant is selected.
        return self::active() ? (string) self::$homeStorage : self::$homeStorage = storage_path();
    }

    private static function homeKey(): string
    {
        return self::active() ? (string) self::$homeKey : self::$homeKey = (string) config('app.key');
    }

    private static function parseKey(string $key): string
    {
        return strncmp($key, 'base64:', 7) === 0 ? base64_decode(substr($key, 7)) : $key;
    }
}
