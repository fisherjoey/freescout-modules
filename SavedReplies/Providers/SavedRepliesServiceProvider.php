<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\SavedReplies\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\SavedReplies\Services\SavedReplyService;

class SavedRepliesServiceProvider extends ServiceProvider
{
    /**
     * Indicates if loading of the provider is deferred.
     *
     * @var bool
     */
    protected $defer = false;

    public function boot()
    {
        $this->registerConfig();
        $this->registerViews();
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        $this->hooks();
    }

    public function hooks()
    {
        // Every signed-in user gets the Manage menu, so the Saved replies link is reachable.
        \Eventy::addFilter('menu.manage.can_view', function ($value) {
            return auth()->check() ? true : $value;
        });

        \Eventy::addAction('menu.manage.append', function () {
            echo self::menuItemHtml();
        });

        // Styles for the manage page, the form and the editor picker.
        \Eventy::addAction('layout.head', function () {
            echo self::styles();
        });

        // Picker button in the conversation reply/note editor toolbar. The code runs
        // inside core's nonce'd script block, before the editor is created on DOM ready.
        \Eventy::addAction('javascript', function () {
            echo self::editorScript();
        });

        \Eventy::addAction('user.deleted', function ($deleted_user, $by_user = null) {
            SavedReplyService::userDeleted($deleted_user);
        }, 20, 2);

        \Eventy::addAction('mailbox.deleted', function ($mailbox) {
            SavedReplyService::mailboxDeleted($mailbox);
        }, 20, 1);
    }

    public static function menuItemHtml()
    {
        if (!auth()->check()) {
            return '';
        }
        $active = \Request::is('sr/saved-replies*') ? 'active' : '';
        return '<li class="' . $active . '"><a href="' . e(route('sr_replies.index')) . '">' . e(__('Saved Replies')) . '</a></li>';
    }

    /** The module's <style> block (with the CSP nonce), for signed-in users only. */
    public static function styles()
    {
        if (!auth()->check()) {
            return '';
        }
        return view('sr_replies::partials.styles')->render();
    }

    /** JS that adds the toolbar button. Empty when nobody is signed in. */
    public static function editorScript()
    {
        if (!auth()->check()) {
            return '';
        }
        return view('sr_replies::partials.editor_js', [
            'picker_url' => route('sr_replies.picker'),
            'render_url' => url('/sr/saved-replies'),
            'manage_url' => route('sr_replies.index'),
            'create_url' => route('sr_replies.create'),
        ])->render();
    }

    public function register()
    {
        $this->registerTranslations();
    }

    // Config key, view namespace and published paths use "sr_replies" so they
    // cannot clash with FreeScout's official Saved Replies module.
    protected function registerConfig()
    {
        $this->publishes([
            __DIR__ . '/../Config/config.php' => config_path('sr_replies.php'),
        ], 'config');
        $this->mergeConfigFrom(
            __DIR__ . '/../Config/config.php', 'sr_replies'
        );
    }

    public function registerViews()
    {
        $viewPath = resource_path('views/modules/sr_replies');

        $sourcePath = __DIR__ . '/../Resources/views';

        $this->publishes([
            $sourcePath => $viewPath,
        ], 'views');

        $this->loadViewsFrom(array_merge(array_map(function ($path) {
            return $path . '/modules/sr_replies';
        }, \Config::get('view.paths')), [$sourcePath]), 'sr_replies');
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
