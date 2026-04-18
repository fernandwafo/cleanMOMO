<?php

namespace CleanMOMO\Laravel;

use Illuminate\Support\ServiceProvider;
use CleanMOMO\MomoVerifier;

/**
 * MomoAuthServiceProvider — Intégration Laravel auto-discovery
 *
 * Enregistre MomoVerifier comme singleton et la Facade 'momo.auth'.
 * Permet aussi de publier la config via :
 *
 *   php artisan vendor:publish --tag=clean-momo-config
 */
class MomoAuthServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__ . '/../../config/clean_momo.php',
            'clean_momo'
        );

        $this->app->singleton(MomoVerifier::class, function ($app) {
            return new MomoVerifier($app['config']->get('clean_momo', []));
        });

        $this->app->alias(MomoVerifier::class, 'momo.auth');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../../config/clean_momo.php' => config_path('clean_momo.php'),
            ], 'clean-momo-config');
        }
    }
}
