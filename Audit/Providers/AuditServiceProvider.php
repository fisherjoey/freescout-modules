<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Audit\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Audit\Services\AccessLogger;

class AuditServiceProvider extends ServiceProvider
{
    protected $defer = false;

    public function boot()
    {
        $this->registerConfig();
        $this->registerViews();
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        $this->commands([
            \Modules\Audit\Console\PruneCommand::class,
        ]);
        $this->hooks();
    }

    public function register()
    {
        $this->registerTranslations();
    }

    public function hooks()
    {
        // Core fires this on every full conversation page view, after its own access checks.
        \Eventy::addAction('conversation.view.start', function ($conversation, $request = null) {
            $user = auth()->user();
            if (!$user) {
                return;
            }
            try {
                AccessLogger::recordView($conversation, $user, $request ? $request->ip() : request()->ip());
            } catch (\Throwable $e) {
                // Never break the conversation page because the log write failed.
                \Helper::logException($e, '[Audit] view log');
            }
        }, 20, 2);

        // Admin-only links in the Manage menu (admins always see that menu).
        \Eventy::addAction('menu.manage.append', function () {
            echo self::menuHtml();
        });

        // Core's console kernel passes its schedule through this filter on every
        // schedule:run, which a native install runs from cron each minute.
        \Eventy::addFilter('schedule', function ($schedule) {
            $schedule->command('audit:prune')->dailyAt('03:17');
            return $schedule;
        });
    }

    public static function menuHtml()
    {
        $user = auth()->user();
        if (!$user || !$user->isAdmin()) {
            return '';
        }
        $html = '';
        foreach ([['audit.log', 'audit/log*', __('Access log')], ['audit.retention', 'audit/retention*', __('Retention')]] as $item) {
            $html .= '<li class="' . (\Request::is($item[1]) ? 'active' : '') . '"><a href="' . e(route($item[0])) . '">' . e($item[2]) . '</a></li>';
        }
        return $html;
    }

    protected function registerConfig()
    {
        $this->publishes([
            __DIR__ . '/../Config/config.php' => config_path('audit.php'),
        ], 'config');
        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'audit');
    }

    public function registerViews()
    {
        $viewPath = resource_path('views/modules/audit');
        $sourcePath = __DIR__ . '/../Resources/views';

        $this->publishes([$sourcePath => $viewPath], 'views');

        $this->loadViewsFrom(array_merge(array_map(function ($path) {
            return $path . '/modules/audit';
        }, \Config::get('view.paths')), [$sourcePath]), 'audit');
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
