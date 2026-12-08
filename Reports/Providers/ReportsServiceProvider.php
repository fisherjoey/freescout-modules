<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Reports\Services\ReportService;

class ReportsServiceProvider extends ServiceProvider
{
    protected $defer = false;

    public function boot()
    {
        $this->registerConfig();
        $this->registerViews();
        $this->hooks();
    }

    public function register()
    {
        $this->registerTranslations();
        // One instance per request, so tests can swap in a service with a fixed clock.
        $this->app->singleton(ReportService::class, function () {
            return new ReportService();
        });
    }

    public function hooks()
    {
        // "Reports" item in the top menu.
        \Eventy::addAction('menu.append', function () {
            echo '<li class="' . (\Request::is('reports*') ? 'active' : '') . '"><a href="' . e(url('/reports')) . '">' . e(__('Reports')) . '</a></li>';
        });
    }

    protected function registerConfig()
    {
        $this->publishes([
            __DIR__ . '/../Config/config.php' => config_path('reports.php'),
        ], 'config');
        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'reports');
    }

    public function registerViews()
    {
        $viewPath = resource_path('views/modules/reports');
        $sourcePath = __DIR__ . '/../Resources/views';

        $this->publishes([$sourcePath => $viewPath], 'views');

        $this->loadViewsFrom(array_merge(array_map(function ($path) {
            return $path . '/modules/reports';
        }, \Config::get('view.paths')), [$sourcePath]), 'reports');
    }

    public function registerTranslations()
    {
        $this->loadJsonTranslationsFrom(__DIR__ . '/../Resources/lang');
    }

    public function provides()
    {
        return [];
    }
}
