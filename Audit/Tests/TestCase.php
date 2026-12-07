<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Audit\Tests;

use Illuminate\Http\Request;
use Modules\Audit\Services\Clock;
use Modules\Audit\Services\Retention;

abstract class TestCase extends \FreeScoutModules\Harness\TestCase
{
    /** Fixed "now" for every test, UTC. */
    const NOW = '2026-06-15 12:00:00';

    private static $num = 500000;
    private $originalRequest;
    private $originalConfig = [];

    protected function setUp(): void
    {
        parent::setUp();
        Clock::freeze(self::NOW);
        Retention::useClientFiles(null);
        Retention::setBatchHook(null);
        $this->originalRequest = $this->app->make('request');
        foreach (['audit.purge_cap', 'audit.purge_batch', 'audit.per_page', 'audit.log_retention_days', 'cache.default'] as $k) {
            $this->originalConfig[$k] = config($k);
        }
        // Core caches customer and mailbox lookups; keep that in memory per test.
        config(['cache.default' => 'array']);
        \Cache::flush();
    }

    protected function tearDown(): void
    {
        Clock::freeze(null);
        Retention::useClientFiles(null);
        Retention::setBatchHook(null);
        config($this->originalConfig);
        if ($this->originalRequest) {
            $this->app->instance('request', $this->originalRequest);
            \Illuminate\Support\Facades\Facade::clearResolvedInstance('request');
        }
        parent::tearDown();
    }

    protected function admin($name = null)
    {
        return $this->makeUser(true, $name);
    }

    protected function agent($name = null)
    {
        return $this->makeUser(false, $name);
    }

    /**
     * Insert a conversation directly with exact timestamps (UTC strings).
     * Options: status, closed_at, customer, subject, number.
     * Returns the id.
     */
    protected function conv($mailbox, array $o = [])
    {
        $customer = array_key_exists('customer', $o) ? $o['customer'] : $this->makeCustomer();
        $folder = $mailbox->folders()->first();
        $closed = $o['closed_at'] ?? null;
        return \DB::table('conversations')->insertGetId([
            'number' => $o['number'] ?? ++self::$num,
            'type' => \App\Conversation::TYPE_EMAIL,
            'folder_id' => $folder ? $folder->id : 0,
            'status' => $o['status'] ?? ($closed ? \App\Conversation::STATUS_CLOSED : \App\Conversation::STATUS_ACTIVE),
            'state' => \App\Conversation::STATE_PUBLISHED,
            'subject' => $o['subject'] ?? 'Subject',
            'preview' => '',
            'mailbox_id' => $mailbox->id,
            'customer_id' => $customer ? $customer->id : null,
            'customer_email' => $customer ? $customer->getMainEmail() : null,
            'source_via' => \App\Thread::PERSON_CUSTOMER,
            'source_type' => \App\Conversation::SOURCE_TYPE_EMAIL,
            'closed_at' => $closed,
            'created_at' => '2015-01-01 00:00:00',
            'updated_at' => '2015-01-01 00:00:00',
        ]);
    }

    protected function thread($convId, $body = 'x', $createdAt = '2015-01-01 00:00:00', $type = \App\Thread::TYPE_CUSTOMER)
    {
        return \DB::table('threads')->insertGetId([
            'conversation_id' => $convId,
            'type' => $type,
            'status' => 1,
            'state' => \App\Thread::STATE_PUBLISHED,
            'body' => $body,
            'source_via' => \App\Thread::PERSON_CUSTOMER,
            'source_type' => 1,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    /** A ClientFiles file for the conversation; requires the cf_ tables. */
    protected function fileFor($convId, $closedAt)
    {
        $stage = \DB::table('cf_stages')->value('id') ?: \DB::table('cf_stages')->insertGetId(['name' => 'S', 'position' => 0]);
        $customerId = \DB::table('conversations')->where('id', $convId)->value('customer_id');
        $fileId = \DB::table('cf_files')->insertGetId([
            'customer_id' => $customerId ?: 0,
            'label' => 'File',
            'stage_id' => $stage,
            'closed_at' => $closedAt,
            'created_at' => '2015-01-01 00:00:00',
            'updated_at' => '2015-01-01 00:00:00',
        ]);
        \DB::table('cf_file_conversations')->insert(['conversation_id' => $convId, 'file_id' => $fileId]);
        return $fileId;
    }

    protected function setYears($n)
    {
        \Modules\Audit\Services\Settings::setRetentionYears($n);
    }

    /** Make $request current, matched to the named route, so full layouts render. */
    protected function bindRequest(Request $request, $routeName)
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
}
