<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClientFiles\Providers;

use Illuminate\Support\ServiceProvider;

class ClientFilesServiceProvider extends ServiceProvider
{
    /**
     * Indicates if loading of the provider is deferred.
     *
     * @var bool
     */
    protected $defer = false;

    /**
     * Boot the application events.
     *
     * @return void
     */
    public function boot()
    {
        $this->registerConfig();
        $this->registerViews();
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        $this->commands([
            \Modules\ClientFiles\Console\AwaySyncCommand::class,
        ]);
        $this->hooks();
    }

    /**
     * Module hooks.
     */
    public function hooks()
    {
        // A new conversation from a customer joins that customer's (or household's) open file.
        \Eventy::addAction('conversation.created_by_customer', function ($conversation, $thread, $customer) {
            \Modules\ClientFiles\Services\FileService::attach($conversation, $customer);
        }, 20, 3);

        // Bar under the subject: file, stage, owner, take button, checklist.
        \Eventy::addAction('conversation.after_subject_block', function ($conversation, $mailbox) {
            echo \Modules\ClientFiles\Http\Controllers\ClientFilesController::barHtml($conversation);
        }, 20, 2);

        // Core passes its schedule through this filter on every schedule:run (cron, each minute).
        \Eventy::addFilter('schedule', function ($schedule) {
            $schedule->command('clientfiles:away-sync')->everyFifteenMinutes();
            return $schedule;
        });

        // "Away" in the user menu, next to Your profile.
        \Eventy::addAction('menu_right.user.after_profile', function () {
            echo self::awayMenuHtml();
        });

        // Top menu link to the board.
        \Eventy::addAction('menu.append', function () {
            echo '<li class="' . (\Request::is('client-files*') ? 'active' : '') . '"><a href="' . e(url('/client-files')) . '">' . e(__('Files')) . '</a></li>';
        });

        // Files and household on the customer profile (and the conversation sidebar).
        \Eventy::addAction('customer.profile.extra', function ($customer, $conversation = null) {
            if (!$customer || !$customer->id || !auth()->check()) {
                return;
            }
            // Only files the viewer may access (same rule as the board).
            $q = \Modules\ClientFiles\Entities\ClientFile::with(['stage', 'owner'])->where('customer_id', $customer->id);
            $files = \Modules\ClientFiles\Services\FileService::scopeAccessible($q, auth()->user())->orderBy('id', 'desc')->get();
            $household = \Modules\ClientFiles\Services\Households::ofCustomer($customer->id);
            echo view('clientfiles::partials.customer', [
                'customer' => $customer,
                'files' => $files,
                'household' => $household,
                'members' => $household ? \Modules\ClientFiles\Services\Households::members($household->id) : collect(),
                'full' => empty($conversation),
            ])->render();
        }, 20, 2);

        // Conversations deleted forever: drop their file links.
        \Eventy::addAction('conversations.before_delete_forever', function ($conversation_ids) {
            \Modules\ClientFiles\Services\FileService::forgetConversations($conversation_ids);
        }, 20, 1);
        \Eventy::addAction('conversation.deleting', function ($conversation) {
            \Modules\ClientFiles\Services\FileService::forgetConversations([$conversation->id]);
        }, 20, 1);

        // Customer merged in core: files and household follow the surviving customer.
        \Eventy::addAction('customer.merged', function ($survivor, $merged, $user = null) {
            \Modules\ClientFiles\Services\Households::onCustomerMerged($survivor, $merged, $user);
        }, 20, 3);
        \Eventy::addAction('customer.deleting', function ($customer) {
            \Modules\ClientFiles\Services\Households::onCustomerDeleting($customer);
        }, 20, 1);
    }

    /** The user menu entry: "Away" or "Away until Dec 29". */
    public static function awayMenuHtml()
    {
        $user = auth()->user();
        if (!$user) {
            return '';
        }
        try {
            $rec = \Modules\ClientFiles\Services\Away::openRecordOf($user->id);
        } catch (\Throwable $e) {
            return '';
        }
        $text = $rec ? \Modules\ClientFiles\Services\Away::untilText($rec) : __('Away or on vacation');
        return '<li class="cf-away-menu"><a href="' . e(route('clientfiles.board', ['away' => 1])) . '#cf-away">' . e($text) . '</a></li>';
    }

    /**
     * Register the service provider.
     *
     * @return void
     */
    public function register()
    {
        $this->registerTranslations();
    }

    /**
     * Register config.
     *
     * @return void
     */
    protected function registerConfig()
    {
        $this->publishes([
            __DIR__.'/../Config/config.php' => config_path('clientfiles.php'),
        ], 'config');
        $this->mergeConfigFrom(
            __DIR__.'/../Config/config.php', 'clientfiles'
        );
    }

    /**
     * Register views.
     *
     * @return void
     */
    public function registerViews()
    {
        $viewPath = resource_path('views/modules/clientfiles');

        $sourcePath = __DIR__.'/../Resources/views';

        $this->publishes([
            $sourcePath => $viewPath
        ],'views');

        $this->loadViewsFrom(array_merge(array_map(function ($path) {
            return $path . '/modules/clientfiles';
        }, \Config::get('view.paths')), [$sourcePath]), 'clientfiles');
    }

    /**
     * Register translations.
     *
     * @return void
     */
    public function registerTranslations()
    {
        $this->loadJsonTranslationsFrom(__DIR__ .'/../Resources/lang');
    }

    /**
     * Get the services provided by the provider.
     *
     * @return array
     */
    public function provides()
    {
        return [];
    }
}
