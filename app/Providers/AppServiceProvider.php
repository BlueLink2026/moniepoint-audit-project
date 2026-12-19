<?php

namespace App\Providers;

use App\Services\BigQueryService;
use App\Support\CurrencyConverter;
use App\Support\PiiMasker;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(CurrencyConverter::class);
        $this->app->singleton(PiiMasker::class);
        $this->app->singleton(BigQueryService::class, function ($app): BigQueryService {
            return new BigQueryService($app->make(CurrencyConverter::class));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
