<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\TicketNumber\Providers;

use Illuminate\Support\ServiceProvider;

class TicketNumberServiceProvider extends ServiceProvider
{
    protected $defer = false;

    public function boot()
    {
        $this->registerConfig();
        $this->registerViews();
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        \Modules\TicketNumber\Hooks::register();
    }

    public function register()
    {
        $this->loadJsonTranslationsFrom(__DIR__ . '/../Resources/lang');
    }

    protected function registerConfig()
    {
        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'ticketnumber');
    }

    public function registerViews()
    {
        $sourcePath = __DIR__ . '/../Resources/views';
        $this->loadViewsFrom(array_merge(array_map(function ($path) {
            return $path . '/modules/ticketnumber';
        }, \Config::get('view.paths')), [$sourcePath]), 'ticketnumber');
    }

    public function provides()
    {
        return [];
    }
}
