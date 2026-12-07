<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Tags\Tests;

use Modules\Tags\Services\TagService;

abstract class TestCase extends \FreeScoutModules\Harness\TestCase
{
    private $originalRequest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalRequest = $this->app->make('request');
        TagService::flushPreloaded();
    }

    protected function tearDown(): void
    {
        TagService::flushPreloaded();
        if ($this->originalRequest) {
            $this->app->instance('request', $this->originalRequest);
            \Illuminate\Support\Facades\Facade::clearResolvedInstance('request');
        }
        parent::tearDown();
    }

    /** A conversation in a fresh mailbox. */
    protected function conversation($subject = 'Hello', $mailbox = null)
    {
        return $this->incoming($mailbox ?: $this->makeMailbox(), $this->makeCustomer(), $subject);
    }

    /** A non-admin user with access to the conversation's mailbox. */
    protected function memberOf($conversation)
    {
        $u = $this->makeUser(false);
        $conversation->mailbox->users()->attach($u->id);
        return $u;
    }

    /**
     * Make $request the current request, matched to the named route, so
     * full pages (which read the current route for the menu) can render.
     */
    protected function bindRequest($request, $routeName)
    {
        $route = clone \Route::getRoutes()->getByName($routeName);
        $route->bind($request);
        $request->setRouteResolver(function () use ($route) {
            return $route;
        });
        $this->app->instance('request', $request);
        \Illuminate\Support\Facades\Facade::clearResolvedInstance('request');
        return $request;
    }

    protected function tagNames($conversation)
    {
        return TagService::tagsFor($conversation->id)->pluck('name')->all();
    }

    protected function lineItems($conversation)
    {
        return \App\Thread::where('conversation_id', $conversation->id)
            ->where('type', \App\Thread::TYPE_LINEITEM)
            ->whereIn('action_type', [TagService::ACTION_TAG_ADDED, TagService::ACTION_TAG_REMOVED])
            ->orderBy('id')->get();
    }
}
