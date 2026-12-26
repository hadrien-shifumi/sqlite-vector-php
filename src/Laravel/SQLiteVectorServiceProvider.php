<?php

declare(strict_types=1);

namespace SqliteVector\Laravel;

use Illuminate\Support\ServiceProvider;

class SQLiteVectorServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../../config/sqlite-vector.php', 'sqlite-vector');

        $this->app->bind('db.connector.sqlite', fn ($app) => new SQLiteVectorConnector(
            $app['config']->get('sqlite-vector.extension_path')
        ));
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__ . '/../../config/sqlite-vector.php' => $this->app->configPath('sqlite-vector.php'),
        ], 'sqlite-vector-config');
    }
}
