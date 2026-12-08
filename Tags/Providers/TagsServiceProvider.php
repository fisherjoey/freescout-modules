<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Tags\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Tags\Entities\Tag;
use Modules\Tags\Services\TagService;

class TagsServiceProvider extends ServiceProvider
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
        // One small stylesheet for chips, the add box and the manage page.
        \Eventy::addAction('layout.head', function () {
            echo self::styles();
        });

        // Chips and the add box under the conversation subject.
        \Eventy::addAction('conversation.after_subject_block', function ($conversation, $mailbox = null) {
            echo self::conversationBlock($conversation);
        }, 15, 2);

        // Conversation lists: load every row's tags in one query, then show
        // them in front of the subject.
        \Eventy::addFilter('conversations_table.preload_table_data', function ($conversations) {
            return TagService::preload($conversations);
        }, 20, 1);
        \Eventy::addAction('conversations_table.before_subject', function ($conversation) {
            echo self::rowChips($conversation);
        }, 20, 1);

        // Search: "tag" filter.
        \Eventy::addFilter('search.filters_list', function ($filters_list, $mode = null, $filters = [], $q = '') {
            if ($mode === null || $mode == \App\Conversation::SEARCH_MODE_CONV) {
                $filters_list[] = 'tag';
            }
            return $filters_list;
        }, 20, 4);
        \Eventy::addFilter('search.filters', function ($filters, $mode = null, $request = null) {
            return self::cleanSearchFilters($filters);
        }, 20, 3);
        \Eventy::addFilter('search.conversations.apply_filters', function ($query, $filters, $q = '') {
            if (!empty($filters['tag']) && is_string($filters['tag'])) {
                TagService::applySearchFilter($query, $filters['tag']);
            }
            return $query;
        }, 20, 3);
        \Eventy::addAction('search.display_filters', function ($filters, $filters_data = [], $mode = null) {
            if ($mode === null || $mode == \App\Conversation::SEARCH_MODE_CONV) {
                echo view('tags::partials.search_filter', ['filters' => $filters, 'all_tags' => TagService::visibleTo(auth()->user())->orderBy('name_key')->limit(500)->get()])->render();
            }
        }, 20, 3);

        // Line items in the thread.
        \Eventy::addFilter('thread.action_text', function ($did_this, $thread, $conversation_number = '', $escape = false) {
            return TagService::actionText($did_this, $thread, $conversation_number, $escape);
        }, 20, 4);
        \Eventy::addFilter('thread.action_types', function ($types) {
            $types[TagService::ACTION_TAG_ADDED] = 'tag-added';
            $types[TagService::ACTION_TAG_REMOVED] = 'tag-removed';
            return $types;
        }, 20, 1);

        // Manage > Tags (admins).
        \Eventy::addAction('menu.manage.append', function () {
            echo self::manageMenuItem();
        });

        // Keep links consistent with core's merge and delete.
        \Eventy::addAction('conversation.merged', function ($first, $second, $user = null) {
            TagService::onConversationsMerged($first, $second);
        }, 20, 3);
        \Eventy::addAction('conversations.before_delete_forever', function ($conversation_ids) {
            TagService::forgetConversations($conversation_ids);
        }, 20, 1);
        \Eventy::addAction('conversation.deleting', function ($conversation) {
            TagService::forgetConversations([$conversation->id]);
        }, 20, 1);
    }

    /** The module's <style> block (with the CSP nonce), for signed-in users only. */
    public static function styles()
    {
        if (!auth()->check()) {
            return '';
        }
        return view('tags::partials.styles')->render();
    }

    /** HTML for the block under the subject. */
    public static function conversationBlock($conversation)
    {
        $user = auth()->user();
        if (!$user || !$user->can('view', $conversation)) {
            return '';
        }
        return view('tags::partials.conversation', [
            'conversation' => $conversation,
            'tags' => TagService::tagsFor($conversation->id),
            'max' => Tag::MAX_PER_CONVERSATION,
            'max_length' => Tag::MAX_NAME_LENGTH,
        ])->render();
    }

    /** HTML for the chips in a conversations table row (inside the row's link, so no links here). */
    public static function rowChips($conversation)
    {
        $tags = TagService::tagsForRow($conversation->id);
        if (!count($tags)) {
            return '';
        }
        return view('tags::partials.row', ['tags' => $tags])->render();
    }

    public static function manageMenuItem()
    {
        if (!auth()->user() || !auth()->user()->isAdmin()) {
            return '';
        }
        return '<li class="' . (\Request::is('tags') ? 'active' : '') . '"><a href="' . e(route('tags.manage')) . '">' . e(__('Tags')) . '</a></li>';
    }

    public static function cleanSearchFilters($filters)
    {
        if (!is_array($filters)) {
            return $filters;
        }
        if (array_key_exists('tag', $filters)) {
            $tag = is_string($filters['tag']) ? TagService::normalize($filters['tag']) : '';
            if ($tag === '') {
                unset($filters['tag']);
            } else {
                $filters['tag'] = $tag;
            }
        }
        return $filters;
    }

    public function register()
    {
        $this->registerTranslations();
    }

    protected function registerConfig()
    {
        $this->publishes([
            __DIR__ . '/../Config/config.php' => config_path('tags.php'),
        ], 'config');
        $this->mergeConfigFrom(
            __DIR__ . '/../Config/config.php', 'tags'
        );
    }

    public function registerViews()
    {
        $viewPath = resource_path('views/modules/tags');

        $sourcePath = __DIR__ . '/../Resources/views';

        $this->publishes([
            $sourcePath => $viewPath
        ], 'views');

        $this->loadViewsFrom(array_merge(array_map(function ($path) {
            return $path . '/modules/tags';
        }, \Config::get('view.paths')), [$sourcePath]), 'tags');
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
