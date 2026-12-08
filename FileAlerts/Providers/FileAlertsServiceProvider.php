<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\FileAlerts\Providers;

use App\Subscription;
use Illuminate\Support\ServiceProvider;
use Modules\FileAlerts\Services\Notifier;
use Modules\FileAlerts\Services\PoolAlerts;

class FileAlertsServiceProvider extends ServiceProvider
{
    protected $defer = false;

    public function boot()
    {
        $this->registerConfig();
        $this->registerViews();
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        $this->commands([
            \Modules\FileAlerts\Console\DigestCommand::class,
        ]);
        $this->hooks();
    }

    public function register()
    {
        $this->registerTranslations();
    }

    public function hooks()
    {
        // New users get both alert emails unless the admin's notification
        // defaults (Manage > Settings > Alerts) say otherwise.
        foreach ([Notifier::EVENT_POOL, Notifier::EVENT_DIGEST] as $event) {
            if (!in_array($event, Subscription::$default_subscriptions[Subscription::MEDIUM_EMAIL] ?? [])) {
                Subscription::$default_subscriptions[Subscription::MEDIUM_EMAIL][] = $event;
            }
        }

        // Client files: a file opened at its first stage, or moved to a stage.
        \Eventy::addAction('clientfiles.file_opened', function ($file, $stage = null) {
            self::safely(function () use ($file, $stage) {
                PoolAlerts::fileEntered($file, $stage, auth()->user());
            });
        }, 20, 2);
        \Eventy::addAction('clientfiles.stage_changed', function ($file, $from = null, $to = null, $actor = null) {
            self::safely(function () use ($file, $to, $actor) {
                PoolAlerts::fileEntered($file, $to, $actor ?: auth()->user());
            });
        }, 20, 4);

        // The bell shows this module's own wording for its entries.
        \Eventy::addFilter('web_notification.header', function ($header, $data = null) {
            $ours = is_array($data) ? Notifier::header($data) : null;
            return $ours !== null ? $ours : $header;
        }, 20, 2);

        // A reply to an alert email that reaches the sending mailbox is not
        // imported as a customer conversation.
        \Eventy::addFilter('fetch_emails.should_save_thread', function ($save, $data = null) {
            return \Modules\FileAlerts\Services\ReplyGuard::shouldSave($save, $data);
        }, 20, 2);

        // Email opt-out rows on each user's Notifications page.
        \Eventy::addAction('notifications_table.general.append', function ($vars) {
            echo view('filealerts::partials.subscription_rows', $vars)->render();
        }, 20, 1);

        // Admin link. Client files' "Files" item is a plain link with no
        // submenu, so the page sits in the Manage menu, next to core's admin pages.
        \Eventy::addAction('menu.manage.append', function () {
            echo self::menuHtml();
        });

        // Core's console kernel passes its schedule through this filter on
        // every schedule:run (cron, each minute). Instance time zone.
        \Eventy::addFilter('schedule', function ($schedule) {
            $schedule->command('filealerts:digest')->weekdays()->at((string) config('filealerts.digest_time', '07:30'));
            return $schedule;
        });
    }

    /** An alert must never break the action that triggered it (a stage change, a new email). */
    public static function safely(callable $fn)
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            \Helper::logException($e, '[FileAlerts]');
        }
    }

    public static function menuHtml()
    {
        $user = auth()->user();
        if (!$user || !$user->isAdmin()) {
            return '';
        }
        return '<li class="' . (\Request::is('file-alerts*') ? 'active' : '') . '"><a href="' . e(route('filealerts.settings')) . '">' . e(__('File alerts')) . '</a></li>';
    }

    protected function registerConfig()
    {
        $this->publishes([
            __DIR__ . '/../Config/config.php' => config_path('filealerts.php'),
        ], 'config');
        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'filealerts');
    }

    public function registerViews()
    {
        $viewPath = resource_path('views/modules/filealerts');
        $sourcePath = __DIR__ . '/../Resources/views';

        $this->publishes([$sourcePath => $viewPath], 'views');

        $this->loadViewsFrom(array_merge(array_map(function ($path) {
            return $path . '/modules/filealerts';
        }, \Config::get('view.paths')), [$sourcePath]), 'filealerts');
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
