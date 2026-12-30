<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Pagination\Paginator;
use Carbon\Carbon;
use App\Interfaces\Api\UserAuthRepositoryInterface;
use App\Repositories\Api\UserAuthRepository;
use App\Interfaces\Api\AuthRepositoryInterface;
use App\Repositories\Api\AuthRepository;

use App\Interfaces\UserRepositoryInterface;
use App\Repositories\UserRepository;
use App\Interfaces\AboutRepositoryInterface;
use App\Repositories\AboutRepository;

use App\Interfaces\SlotRepositoryInterface;
use App\Repositories\SlotRepository;

use App\Interfaces\QuestionAnswerRepositoryInterface;
use App\Repositories\QuestionAnswerRepository;
use App\Interfaces\ResturantProductRepositoryInterface;
use App\Repositories\ResturantProductRepository;

use App\Interfaces\ResturantRepositoryInterface;
use App\Repositories\ResturantRepository;
use App\Interfaces\CategoryTypeRepositoryInterface;
use App\Repositories\CategoryTypeRepository;

use App\Interfaces\CategoryRepositoryInterface;
use App\Repositories\CategoryRepository;

use App\Interfaces\ServiceRepositoryInterface;
use App\Repositories\ServiceRepository;

use App\Interfaces\ProductRepositoryInterface;
use App\Repositories\ProductRepository;

use App\Interfaces\TicketRepositoryInterface;
use App\Repositories\TicketRepository;
use App\Interfaces\BannerRepositoryInterface;
use App\Repositories\BannerRepository;

use App\Interfaces\FeatureRepositoryInterface;
use App\Repositories\FeatureRepository;
use App\Models\User;
use App\Models\Order;
use App\Observers\UserObserver;
use App\Observers\OrderCompetitionObserver;
use App\Observers\OrderMetaConversionObserver;
use App\Observers\OrderBoardClockObserver;
use App\Observers\NotificationObserver;
use Illuminate\Notifications\DatabaseNotification;

class AppServiceProvider extends ServiceProvider
{
    public function register()
    {
        \App\Support\Client::configure();
        if (!\App\Support\Client::isHome()) $this->app->extend('translator', function ($translator) {
            $named = new \App\Support\ClientTranslator($translator->getLoader(), $translator->getLocale());
            $named->setFallback($translator->getFallback());
            return $named;
        });
        // MySQL connections remember which tables and columns they have, instead of asking the database on every
        // check (App\Database\SchemaMemory): those questions were 44% of the live database's statements.
        \Illuminate\Database\Connection::resolverFor('mysql', fn ($connection, $database, $prefix, $config) =>
            new \App\Database\CachedMySqlConnection($connection, $database, $prefix, $config));
        $this->app->bind(UserAuthRepositoryInterface::class, UserAuthRepository::class);
        $this->app->bind(AuthRepositoryInterface::class, AuthRepository::class);

        $this->app->bind(UserRepositoryInterface::class, UserRepository::class);
        $this->app->bind(AboutRepositoryInterface::class, AboutRepository::class);
        $this->app->bind(SlotRepositoryInterface::class, SlotRepository::class);
        $this->app->bind(ResturantRepositoryInterface::class, ResturantRepository::class);
        $this->app->bind(ResturantProductRepositoryInterface::class, ResturantProductRepository::class);
        $this->app->bind(TicketRepositoryInterface::class, TicketRepository::class);
        $this->app->bind(CategoryTypeRepositoryInterface::class, CategoryTypeRepository::class);
        $this->app->bind(CategoryRepositoryInterface::class, CategoryRepository::class);
        $this->app->bind(ServiceRepositoryInterface::class, ServiceRepository::class);
        $this->app->bind(ProductRepositoryInterface::class, ProductRepository::class);
        $this->app->bind(FeatureRepositoryInterface::class, FeatureRepository::class);
        $this->app->bind(BannerRepositoryInterface::class, BannerRepository::class);
        $this->app->bind(QuestionAnswerRepositoryInterface::class, QuestionAnswerRepository::class);
    }

    public function boot()
    {
        // Another restaurant's own WhatsApp number and pages, as its owner connected them.
        if (!\App\Support\Client::isHome()) {
            app(\App\Services\Clients\ClientChannels::class)->apply();
            app(\App\Services\Clients\ClientAssistant::class)->apply();
        }
        // FASKHANSTA_CANONICAL_URL_V1: generate site, asset and payment links on the canonical origin.
        if (config('app.url') === 'https://faskhansta.com') {
            if (!in_array(strtolower((string) request()->getHost()), ['fasakhaninja.com', 'www.fasakhaninja.com'], true)) \Illuminate\Support\Facades\URL::forceRootUrl('https://faskhansta.com'); // the old domain keeps its own links (branch desktop program)
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }
        // A restaurant's own domain keeps its own links.
        if (config('client.domain')) {
            \Illuminate\Support\Facades\URL::forceRootUrl(config('app.url'));
            \Illuminate\Support\Facades\URL::forceScheme((string) parse_url((string) config('app.url'), PHP_URL_SCHEME));
        }
        // A hosted restaurant's photos, website, chat menus and webhooks have their own address on this site.
        if (\App\Support\HostedRestaurant::active())
            \Illuminate\Support\Facades\URL::formatPathUsing(fn ($path, $route = null) => \App\Support\HostedRestaurant::outsidePath($path, $route));

        \App\Models\Order::observe(\App\Observers\OrderLiveActivityObserver::class);
        // A migration may change tables in ways the connection does not see (straight through PDO): forget after each.
        \Illuminate\Support\Facades\Event::listen([\Illuminate\Database\Events\MigrationEnded::class, \Illuminate\Database\Events\SchemaLoaded::class],
            fn () => \App\Database\SchemaMemory::forgetEverything());
        // File sessions are saved whole or not at all (see AtomicFileSessionHandler).
        \Illuminate\Support\Facades\Session::extend('file', fn ($app) => new \App\Session\AtomicFileSessionHandler(
            $app['files'], $app['config']['session.files'], $app['config']['session.lifetime']));
        Paginator::useBootstrap();
        User::observe(UserObserver::class);
        User::observe(\App\Observers\CustomerDirectoryUserObserver::class);
        \App\Models\UserAddress::observe(\App\Observers\CustomerDirectoryAddressObserver::class);
        Order::observe(\App\Observers\CustomerDirectoryOrderObserver::class);
        Order::observe(OrderCompetitionObserver::class);
        Order::observe(OrderMetaConversionObserver::class);
        Order::observe(OrderBoardClockObserver::class);
        DatabaseNotification::observe(NotificationObserver::class);

        view()->composer('*', function ($view)
        {
            // $site_trademarks = \App\Models\Trademark::latest()->get();
            // $view->with(compact('site_trademarks'));
        });
    }
}
