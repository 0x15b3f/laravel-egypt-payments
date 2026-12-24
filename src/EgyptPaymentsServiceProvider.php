<?php

namespace EgyptPayments;

use EgyptPayments\Console\CheckCommand;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\ServiceProvider;

class EgyptPaymentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/egypt-payments.php', 'egypt-payments');

        $this->app->singleton(PaymentsManager::class, function ($app) {
            return new PaymentsManager(
                $app,
                $app->make(Repository::class),
                $app->make(Factory::class),
            );
        });

        $this->app->alias(PaymentsManager::class, 'egypt-payments');
    }

    public function boot(): void
    {
        if (config('egypt-payments.webhooks.enabled', true)) {
            $this->loadRoutesFrom(__DIR__.'/../routes/webhooks.php');
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/egypt-payments.php' => config_path('egypt-payments.php'),
            ], 'egypt-payments-config');

            $this->commands([CheckCommand::class]);
        }
    }
}
