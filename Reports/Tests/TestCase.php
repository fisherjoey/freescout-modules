<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Tests;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Modules\Reports\Http\Controllers\ReportsController;
use Modules\Reports\Services\Filters;
use Modules\Reports\Services\ReportService;

abstract class TestCase extends \FreeScoutModules\Harness\TestCase
{
    /** The fixed "now" every test runs at: Monday 2026-06-15 12:00 UTC. */
    const NOW = '2026-06-15 12:00:00';

    /** @var ReportService */
    protected $svc;

    private static $num = 1000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->svc = new ReportService();
        $this->svc->setNow(Carbon::parse(self::NOW, 'UTC'));
        $this->app->instance(ReportService::class, $this->svc);
    }

    protected function tearDown(): void
    {
        $this->app->forgetInstance(ReportService::class);
        parent::tearDown();
    }

    protected function ctl()
    {
        return $this->app->make(ReportsController::class);
    }

    protected function filters($user, array $query = [])
    {
        return $this->svc->filters(Request::create('/reports', 'GET', $query), $user);
    }

    /** Custom range filters for one mailbox-scoped user. */
    protected function range($user, $from, $to, array $extra = [])
    {
        return $this->filters($user, array_merge(['preset' => 'custom', 'from' => $from, 'to' => $to], $extra));
    }

    protected function admin()
    {
        return $this->makeUser(true);
    }

    /** A non-admin user with access to the given mailboxes. */
    protected function agent(array $mailboxes = [], $name = null)
    {
        $u = $this->makeUser(false, $name);
        foreach ($mailboxes as $mb) {
            $mb->users()->attach($u->id);
        }
        return $u;
    }

    /**
     * Insert a conversation with exact timestamps (UTC strings).
     * Options: status, state, closed_at, closed_by, user_id, source_via, customer.
     */
    protected function conv($mailbox, $createdAt, array $o = [])
    {
        $customer = array_key_exists('customer', $o) ? $o['customer'] : null;
        $folder = $mailbox->folders()->first();
        return \DB::table('conversations')->insertGetId([
            'number' => ++self::$num,
            'type' => \App\Conversation::TYPE_EMAIL,
            'folder_id' => $folder ? $folder->id : 0,
            'status' => $o['status'] ?? (isset($o['closed_at']) ? \App\Conversation::STATUS_CLOSED : \App\Conversation::STATUS_ACTIVE),
            'state' => $o['state'] ?? \App\Conversation::STATE_PUBLISHED,
            'subject' => 'Subject',
            'preview' => '',
            'mailbox_id' => $mailbox->id,
            'user_id' => $o['user_id'] ?? null,
            'customer_id' => $customer ? $customer->id : null,
            'customer_email' => $customer ? $customer->getMainEmail() : null,
            'source_via' => $o['source_via'] ?? \App\Thread::PERSON_CUSTOMER,
            'source_type' => \App\Conversation::SOURCE_TYPE_EMAIL,
            'closed_at' => $o['closed_at'] ?? null,
            'closed_by_user_id' => $o['closed_by'] ?? null,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    /** Insert a thread. Defaults to a published reply by $user. */
    protected function reply($convId, $user, $at, array $o = [])
    {
        return \DB::table('threads')->insertGetId([
            'conversation_id' => $convId,
            'type' => $o['type'] ?? \App\Thread::TYPE_MESSAGE,
            'status' => 1,
            'state' => $o['state'] ?? \App\Thread::STATE_PUBLISHED,
            'body' => 'x',
            'source_via' => $user ? \App\Thread::PERSON_USER : \App\Thread::PERSON_CUSTOMER,
            'source_type' => 1,
            'created_by_user_id' => $user ? $user->id : null,
            'created_at' => $at,
            'updated_at' => $at,
        ]);
    }

    /** Volume rows keyed by date. */
    protected function byDate(array $volume)
    {
        $out = [];
        foreach ($volume['days'] as $d) {
            $out[$d['date']] = [$d['created'], $d['closed']];
        }
        return $out;
    }

    protected function csvBody($response)
    {
        $body = $response->getContent();
        $this->assertSame(\Modules\Reports\Services\Csv::BOM, substr($body, 0, 3));
        return substr($body, 3);
    }

    /**
     * A GET request, also made the current request with a named route, because
     * the core layout asks the current route for its name when rendering.
     */
    protected function get(array $query = [])
    {
        $req = Request::create('/reports', 'GET', $query);
        $route = new \Illuminate\Routing\Route('GET', '/reports/{report}', []);
        $route->name('reports.show');
        $route->bind($req);
        $req->setRouteResolver(function () use ($route) {
            return $route;
        });
        $this->app->instance('request', $req);
        \Illuminate\Support\Facades\Facade::clearResolvedInstance('request');
        return $req;
    }
}
