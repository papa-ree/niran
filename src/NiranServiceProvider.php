<?php

namespace Bale\Niran;

use Bale\Niran\Commands\PublishMigrationCommand;
use Bale\Niran\Services\UptimeRobotClient;
use Illuminate\Support\ServiceProvider;

class NiranServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/niran.php', 'niran');

        $this->app->singleton(UptimeRobotClient::class, fn ($app) => new UptimeRobotClient(
            (string) $app['config']->get('niran.api_url'),
            $app['config']->get('niran.api_key'),
            (int) $app['config']->get('niran.cache_ttl', 300),
            (int) $app['config']->get('niran.timeout', 10),
        ));

        $this->app->singleton('niran', fn ($app) => new Niran(
            $app->make(UptimeRobotClient::class)
        ));

        $this->commands([PublishMigrationCommand::class]);
    }

    public function boot(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/niran.php' => config_path('niran.php'),
        ], 'niran:config');

        $this->publishes($this->getMigrations(), 'niran:migrations');
    }

    /**
     * @return array<string, string>
     */
    protected function getMigrations(): array
    {
        $migrations = [];
        $sourcePath = __DIR__.'/../database/migrations/';

        if (! is_dir($sourcePath)) {
            return $migrations;
        }

        foreach (glob($sourcePath.'*.php.stub') as $file) {
            $filename = basename($file);
            $existing = PublishMigrationCommand::existingTarget(
                PublishMigrationCommand::logicalName($filename)
            );

            $migrations[$filename] = $existing
                ?? database_path('migrations/'.basename($filename, '.php.stub').'.php');
        }

        return $migrations;
    }
}
