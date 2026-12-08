<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClientFiles\Tests;

use Modules\ClientFiles\Entities\Stage;
use Modules\ClientFiles\Services\Assigner;

abstract class TestCase extends \FreeScoutModules\Harness\TestCase
{
    private $originalRequest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalRequest = $this->app->make('request');
        // Core caches some lookups; keep the cache in memory so ids reused after
        // migrate:fresh never return stale rows.
        config(['cache.default' => 'array']);
        \Cache::flush();
        Assigner::$afterLock = null;
        \Modules\ClientFiles\Services\DueDates::$now = null;
        \Modules\ClientFiles\Http\Controllers\ClientFilesController::resetOnce();
    }

    protected function tearDown(): void
    {
        Assigner::$afterLock = null;
        \Modules\ClientFiles\Services\DueDates::$now = null;
        foreach ($this->hookListeners as [$name, $fn]) {
            \Eventy::removeAction($name, $fn, 10);
        }
        $this->hookListeners = [];
        if ($this->originalRequest) {
            $this->app->instance('request', $this->originalRequest);
            \Illuminate\Support\Facades\Facade::clearResolvedInstance('request');
        }
        parent::tearDown();
    }

    protected function stage($name)
    {
        return Stage::where('name', $name)->firstOrFail();
    }

    /** Set a stage's mode and list. Returns the fresh stage. */
    protected function mode($name, $mode, array $users = [], $owner = null)
    {
        $s = $this->stage($name);
        $s->assign_mode = $mode;
        $s->owner_user_id = $owner ? $owner->id : null;
        $s->save();
        $s->setUserIds(array_map(function ($u) {
            return $u->id;
        }, $users));
        return $s->fresh();
    }

    /** A non-admin user with access to the given mailboxes. */
    protected function agent(array $mailboxes, $name = null)
    {
        $u = $this->makeUser(false, $name);
        foreach ($mailboxes as $mb) {
            $mb->users()->attach($u->id);
        }
        return $u;
    }

    /**
     * A "see only assigned conversations" user, set the way core's user
     * permissions page does it (permission 11 in users.permissions).
     */
    protected function restricted(array $mailboxes, $name = null)
    {
        $u = $this->agent($mailboxes, $name);
        $u->permissions = [\App\User::PERM_ONLY_ASSIGNED_TICKETS => 1];
        $u->save();
        $u = \App\User::find($u->id);
        $this->assertTrue($u->canSeeOnlyAssignedConversations());
        return $u;
    }

    /**
     * Make $request the current request, matched to the named route, so full
     * pages (the layout reads the current route for the menu) can render.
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

    private $hookListeners = [];

    /**
     * Record every clientfiles.* hook fired from now until the test ends.
     * Returns an ArrayObject of [hook name, args...] entries.
     */
    protected function recordHooks()
    {
        $log = new \ArrayObject();
        foreach (['clientfiles.file_opened' => 2, 'clientfiles.stage_changed' => 4,
            'clientfiles.owner_changed' => 4, 'clientfiles.due_date_changed' => 4] as $name => $n) {
            $fn = function (...$args) use ($log, $name) {
                $log[] = array_merge([$name], $args);
            };
            \Eventy::addAction($name, $fn, 10, $n);
            $this->hookListeners[] = [$name, $fn];
        }
        return $log;
    }

    /** Only the entries of one hook, without the name. */
    protected function hooksNamed($log, $name)
    {
        $out = [];
        foreach ($log as $entry) {
            if ($entry[0] === $name) {
                $out[] = array_slice($entry, 1);
            }
        }
        return $out;
    }

    protected function eventTexts($file)
    {
        return \DB::table('cf_events')->where('file_id', $file->id)->orderBy('id')->pluck('text')->all();
    }
}
