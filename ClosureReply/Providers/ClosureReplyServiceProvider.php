<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClosureReply\Providers;

use Illuminate\Support\ServiceProvider;

class ClosureReplyServiceProvider extends ServiceProvider
{
    protected $defer = false;

    public function boot()
    {
        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'closurereply');
        $this->registerViews();
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        \Modules\ClosureReply\Hooks::register();
    }

    public function register()
    {
        $this->loadJsonTranslationsFrom(__DIR__ . '/../Resources/lang');
    }

    public function registerViews()
    {
        $sourcePath = __DIR__ . '/../Resources/views';
        $this->loadViewsFrom(array_merge(array_map(function ($path) {
            return $path . '/modules/closurereply';
        }, \Config::get('view.paths')), [$sourcePath]), 'closurereply');
    }

    public function provides()
    {
        return [];
    }
}
