<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Mentions\Providers;

use App\Subscription;
use App\Thread;
use Illuminate\Support\ServiceProvider;
use Modules\Mentions\Services\MentionParser;
use Modules\Mentions\Services\MentionService;

class MentionsServiceProvider extends ServiceProvider
{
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
        // New users get mention emails unless the admin's notification
        // defaults (Manage > Settings > Alerts) say otherwise.
        if (!in_array(MentionService::EVENT_MENTIONED, Subscription::$default_subscriptions[Subscription::MEDIUM_EMAIL] ?? [])) {
            Subscription::$default_subscriptions[Subscription::MEDIUM_EMAIL][] = MentionService::EVENT_MENTIONED;
        }

        // Every thread save passes here, whatever created it (editor, API,
        // other modules): notes get canonical mentions, replies lose markers.
        Thread::saving(function ($thread) {
            if (!$thread->exists || $thread->isDirty('body') || $thread->isDirty('type')) {
                MentionService::prepareBody($thread);
            }
        });

        \Eventy::addAction('conversation.note_added', function ($conversation, $thread) {
            MentionService::noteAdded($conversation, $thread);
        }, 20, 2);

        \Eventy::addAction('subscription.process_events', function ($notify = null) {
            MentionService::eventsProcessed();
        }, 20, 1);

        \Eventy::addFilter('subscription.users_to_notify', function ($users_to_notify, $event_type, $events, $thread) {
            return MentionService::addMentionedUsers($users_to_notify, $event_type, $events, $thread);
        }, 20, 4);

        // Show mentions in notes as badges.
        \Eventy::addFilter('thread.body_output', function ($body, $thread, $conversation = null, $mailbox = null) {
            if ($thread && $thread->type == Thread::TYPE_NOTE) {
                return MentionParser::render($body);
            }

            return $body;
        }, 20, 4);

        // Bell text: "X mentioned you in conversation #N".
        \Eventy::addFilter('thread.action_text', function ($did_this, $thread, $conversation_number = '', $escape = false, $viewed_by_user = null) {
            if ($viewed_by_user && $conversation_number !== '' && !$thread->isForward()
                && MentionService::noteMentions($thread, $viewed_by_user)
            ) {
                return __(':person mentioned you in conversation #:conversation_number', ['conversation_number' => $conversation_number]);
            }

            return $did_this;
        }, 20, 5);

        // Email opt-out row on the user's Notifications page.
        \Eventy::addAction('notifications_table.general.append', function ($vars) {
            echo view('mentions::partials.subscription_row', $vars)->render();
        }, 20, 1);

        // The JS and CSS are served from public/modules/mentions, a link that
        // core creates on `freescout:module-install` or Manage > Modules. If
        // it is missing, core's asset bundler throws and the layout prints no
        // scripts at all, so only list files that are actually reachable.
        // Without them the autocomplete is absent; everything else works.
        \Eventy::addFilter('stylesheets', function ($styles) {
            return self::addIfReachable($styles, '/modules/mentions/css/mentions.css');
        });

        \Eventy::addFilter('javascripts', function ($javascripts) {
            return self::addIfReachable($javascripts, '/modules/mentions/js/mentions.js');
        });

        \Eventy::addAction('javascript', function () {
            if (auth()->check()) {
                $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES;
                echo 'var fs_mentions_users_url = ' . json_encode(route('mentions.users'), $flags) . ';';
                echo 'var fs_mentions_limit = ' . max(1, (int) config('mentions.autocomplete_limit', 10)) . ';';
                echo 'var fs_mentions_text = ' . json_encode([
                    'none' => __('No matching colleague'),
                    'hint' => __('Colleagues who can open this conversation'),
                ], $flags) . ';';
            }
        });
    }

    /**
     * Append a public asset to one of core's asset lists, but only when the
     * file exists under the public directory (the same check core's bundler
     * makes before it throws).
     */
    public static function addIfReachable($list, $file)
    {
        if (!is_array($list)) {
            return $list;
        }
        if (is_file(public_path() . $file)) {
            $list[] = $file;
        }

        return $list;
    }

    public function register()
    {
        $this->registerTranslations();
    }

    protected function registerConfig()
    {
        $this->publishes([
            __DIR__ . '/../Config/config.php' => config_path('mentions.php'),
        ], 'config');
        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'mentions');
    }

    public function registerViews()
    {
        $viewPath = resource_path('views/modules/mentions');
        $sourcePath = __DIR__ . '/../Resources/views';

        $this->publishes([$sourcePath => $viewPath], 'views');

        $this->loadViewsFrom(array_merge(array_map(function ($path) {
            return $path . '/modules/mentions';
        }, \Config::get('view.paths')), [$sourcePath]), 'mentions');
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
