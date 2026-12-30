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
    /** Its public address on this site is /r/<code>: the website, the chat menus, and Meta's messages for it. */
    public const ADDRESS = 'r';
    /** One small file for each restaurant's own domain; the server's own job reads their names (deploy/restaurant-domains.sh). */
    private const DOMAINS = '_domains';
    /** What opens there. Everything else under /r/ is no page at all. */
    private const PUBLIC_PATHS = '(?:shop(?:/.*)?|m/.+|privacy-policy\.html|api/whatsapp/webhook|api/meta/messaging/.+)';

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

    /** This request came through the restaurant's public address, not through its dashboard. */
    public static function visited(): bool
    {
        return self::active() && config('client.visited') === true;
    }

    /** The path the web server knows for a path of the restaurant: its public pages go under /r/<code>, photos under its own folder. */
    public static function outsidePath(string $path, $route = null): string
    {
        $code = self::code();
        if ($code === null) return $path;
        if (strncmp($path, '/storage/', 9) === 0)
            return strncmp($path, '/storage/restaurants/', 21) === 0 ? $path : '/storage/restaurants/'.$code.substr($path, 8);
        // On its own domain every page has its plain address.
        if (config('client.domain')) return $path;
        // The dashboard's scripts build addresses on url('/'), so there only the route named «home» means the website.
        $home = $path === '/' && (self::visited() || ($route instanceof \Illuminate\Routing\Route && $route->getName() === 'home'));
        return $home || preg_match('~\A/'.self::PUBLIC_PATHS.'\z~', $path) ? rtrim('/'.self::ADDRESS.'/'.$code.$path, '/') : $path;
    }

    /** Where Meta sends its messages: always this site, so they keep coming whatever happens to the restaurant's domain. */
    public static function channelAddress(string $path): string
    {
        $site = rtrim((string) (config('client.home_url') ?: config('app.url')), '/');
        return self::active() ? $site.'/'.self::ADDRESS.'/'.self::code().$path : $site.$path;
    }

    /** The restaurant's website as customers know it. */
    public static function website(): string
    {
        $profile = self::active() && !config('client.domain') ? self::profile(self::code()) : null;
        return ($profile['domain_live'] ?? false) && isset($profile['domain']) ? self::onDomain((string) config('app.url'), $profile['domain']) : route('home');
    }

    /** The restaurant whose own domain this request came to, with the domain: every page there is that restaurant's. */
    public static function fromDomain($request): ?array
    {
        $host = strtolower((string) $request->headers->get('Host'));
        $host = preg_replace('/:\d+\z/', '', $host);
        if (!self::validDomain($host)) return null;
        $kept = @file_get_contents(self::homeStorage().'/restaurants/'.self::DOMAINS.'/'.$host);
        $code = is_string($kept) ? strtok($kept, ' ') : null;
        if (!is_string($code) || (self::profile($code)['domain'] ?? null) !== $host) return null;
        // A desktop program's key names its restaurant (see fromRequest).
        if (preg_match('/\ABearer '.preg_quote($code, '/').'\.([a-f0-9]{64})\z/', (string) $request->headers->get('Authorization'), $match))
            $request->headers->set('Authorization', 'Bearer '.$match[1]);
        return [$code, $host];
    }

    public static function validDomain(?string $host): bool
    {
        return is_string($host) && strlen($host) <= 190 && preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,24}\z/', $host) === 1;
    }

    /** After select(): the restaurant answers as a site of its own, on its own domain. */
    public static function useDomain(Application $app, string $host): void
    {
        $config = $app['config'];
        $home = rtrim((string) $config->get('app.url'), '/');
        $own = self::onDomain($home, $host);
        foreach ($config->get('filesystems.disks', []) as $name => $disk)
            if (isset($disk['url']) && strncmp($disk['url'], $home.'/', strlen($home) + 1) === 0) $config->set('filesystems.disks.'.$name.'.url', $own.substr($disk['url'], strlen($home)));
        $config->set(['client.domain' => $host, 'client.home_url' => $home, 'app.url' => $own, 'session.domain' => null]);
    }

    private static function onDomain(string $home, string $host): string
    {
        $parts = parse_url($home);
        return ($parts['scheme'] ?? 'https').'://'.$host.(isset($parts['port']) ? ':'.$parts['port'] : '');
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
        self::keepDomain($profile);
        $temporary = $directory.'/profile.json.'.bin2hex(random_bytes(6));
        $content = json_encode($profile, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (file_put_contents($temporary, $content) !== strlen($content) || !chmod($temporary, 0640) || !rename($temporary, $directory.'/profile.json'))
            throw new \RuntimeException('The restaurant\'s profile could not be kept.');
    }

    /** The domain's file changes only with the domain, so the server's job sees one that was taken off and put back. */
    private static function keepDomain(array $profile): void
    {
        $folder = self::homeStorage().'/restaurants/'.self::DOMAINS;
        $old = self::profile($profile['code'])['domain'] ?? null;
        $new = $profile['domain'] ?? null;
        $mine = fn (?string $host) => $host !== null && strtok((string) @file_get_contents($folder.'/'.$host), ' ') === $profile['code'];
        if ($old !== null && $old !== $new && $mine($old)) unlink($folder.'/'.$old);
        if ($new === null || $mine($new)) return;
        if (!self::validDomain($new)) throw new \InvalidArgumentException('Not a domain.');
        if (!is_dir($folder) && !mkdir($folder, 0755, true) && !is_dir($folder)) throw new \RuntimeException('The domains folder could not be made.');
        if (file_put_contents($folder.'/'.$new, $profile['code'].' '.bin2hex(random_bytes(8))."\n", LOCK_EX) === false) throw new \RuntimeException('The domain could not be kept.');
    }

    /**
     * The restaurant a request belongs to. An address under /r/<code> names it, whoever is signed in. Only the dashboard
     * follows the cookie: any other page, the apps and the notices sent to the main addresses always reach Fasakhansta's
     * own site. The sign-in page is shared.
     */
    public static function fromRequest($request): ?string
    {
        $path = trim($request->path(), '/');
        if (($visited = self::visitedCode($path)) !== null) return self::profile($visited) !== null ? $visited : null;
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

    private static function visitedCode(string $path): ?string
    {
        return preg_match('~\A'.self::ADDRESS.'/('.self::CODE.')(?:/'.self::PUBLIC_PATHS.')?\z~', $path, $match) ? $match[1] : null;
    }

    /** From here on the request reads as if the restaurant had a site of its own: /r/<code>/shop/quote is /shop/quote. */
    public static function visit(Application $app, $request): void
    {
        $code = self::code();
        if ($code === null || self::visitedCode(trim($request->path(), '/')) !== $code) return;
        $address = preg_replace('~\A((?:https?://[^/]+)?(?:/public)?)/'.self::ADDRESS.'/'.$code.'(?=[/?]|\z)/?~', '$1/', (string) $request->server->get('REQUEST_URI'), 1);
        $request->server->set('REQUEST_URI', $address);
        (function () { $this->requestUri = $this->pathInfo = $this->baseUrl = $this->basePath = null; })
            ->bindTo($request, \Symfony\Component\HttpFoundation\Request::class)();
        $app['config']->set([
            'client.visited' => true,
            // A visitor's cookies stay under this address: the main site's cart and anybody's dashboard keep theirs.
            'session.cookie' => 'go_restaurant_site',
            'session.path' => '/'.self::ADDRESS.'/'.$code,
        ]);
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
        $program = $config->get('desktop_dashboard.enabled') === true;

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
            // The same Windows program works for every restaurant; it is downloaded from the restaurant's own dashboard too.
            'desktop_dashboard.downloads' => $program,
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
