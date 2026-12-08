<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\FileAlerts\Tests;

use App\Notifications\WebsiteNotification;
use Carbon\Carbon;
use Illuminate\Notifications\SendQueuedNotifications;
use Modules\FileAlerts\Jobs\SendAlertEmail;
use Modules\FileAlerts\Services\Bridge;
use Modules\FileAlerts\Services\Clock;

abstract class TestCase extends \FreeScoutModules\Harness\TestCase
{
    const TZ = 'America/Edmonton';

    private static $schemaReady = false;
    private $delivered = [];
    private $saved_timezone;
    private $saved_queue;
    private $originalRequest;
    private static $num = 5000;

    /** The mailbox alert emails go through: SMTP with an outgoing server, created for every test. */
    protected $sender;

    /**
     * The Client files contract (due_date, cf_stage_history) may not be in
     * the installed Client files yet. Add what is missing once, before any
     * test transaction starts (DDL would end it).
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        if (self::$schemaReady) {
            return;
        }
        self::$schemaReady = true;
        $schema = \Schema::getFacadeRoot();
        if (!$schema->hasTable('cf_files') || !$schema->hasTable('cf_stages')) {
            return;
        }
        if (!$schema->hasColumn('cf_files', 'due_date')) {
            $schema->table('cf_files', function ($t) {
                $t->date('due_date')->nullable();
            });
        }
        if (!$schema->hasTable('cf_stage_history')) {
            $schema->create('cf_stage_history', function ($t) {
                $t->increments('id');
                $t->unsignedInteger('file_id')->index();
                $t->unsignedInteger('stage_id');
                $t->unsignedInteger('user_id')->nullable();
                $t->timestamp('entered_at')->nullable();
                $t->timestamp('left_at')->nullable();
            });
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (!\Schema::hasTable('cf_files') || !\Schema::hasTable('fa_pool_alerts')) {
            $this->markTestSkipped('ClientFiles and FileAlerts must be enabled in the test install.');
        }
        $this->originalRequest = $this->app->make('request');
        config(['cache.default' => 'array']);
        \Cache::flush();
        $this->saved_timezone = config('app.timezone');
        $this->saved_queue = config('queue.default');
        config(['app.timezone' => self::TZ]);
        date_default_timezone_set(self::TZ);
        \Queue::fake();
        // migrate:fresh empties core's modules table, so the test database
        // has no active flags. Client files is enabled in the install the
        // tests run in: record that (rolled back with the test).
        \App\Module::clearModulesCache();
        \App\Module::setActive('clientfiles', true);
        \App\Module::clearModulesCache();
        Clock::reset();
        Bridge::reset();
        // Start from an empty Client files state: no default stages or files.
        foreach (['cf_file_conversations', 'cf_stage_history', 'cf_stage_users', 'cf_files', 'cf_stages'] as $t) {
            if (\Schema::hasTable($t)) {
                \DB::table($t)->delete();
            }
        }
        $this->delivered = [];
        $this->sender = $this->sendingMailbox('Alerts box');
        $this->clockAt('2026-12-08 10:00'); // a Tuesday
    }

    protected function tearDown(): void
    {
        \App\Module::clearModulesCache();
        Clock::reset();
        Bridge::reset();
        config(['app.timezone' => $this->saved_timezone, 'queue.default' => $this->saved_queue]);
        date_default_timezone_set($this->saved_timezone);
        if ($this->originalRequest) {
            $this->app->instance('request', $this->originalRequest);
            \Illuminate\Support\Facades\Facade::clearResolvedInstance('request');
        }
        parent::tearDown();
    }

    /** Freeze the module clock at an Edmonton wall-clock time. */
    protected function clockAt($local)
    {
        Clock::freeze(Carbon::parse($local, self::TZ));
    }

    protected function local($local)
    {
        return Carbon::parse($local, self::TZ)->format('Y-m-d H:i:s');
    }

    /** A mailbox with outgoing email set up (SMTP). Nothing connects to it: tests use an in-memory mailer. */
    protected function sendingMailbox($name = 'Sender', $server = null)
    {
        $mb = $this->makeMailbox();
        $mb->name = $name;
        $mb->out_method = \App\Mailbox::OUT_METHOD_SMTP;
        $mb->out_server = $server ?: 'smtp.' . $mb->id . '.example.test';
        $mb->out_port = 587;
        $mb->out_encryption = \App\Mailbox::OUT_ENCRYPTION_TLS;
        $mb->save();
        return $mb->fresh();
    }

    protected function admin($name = null)
    {
        return $this->makeUser(true, $name);
    }

    /** A non-admin with access to the given mailboxes. */
    protected function agent(array $mailboxes, $name = null)
    {
        $u = $this->makeUser(false, $name);
        foreach ($mailboxes as $mb) {
            $mb->users()->attach($u->id);
        }
        return $u;
    }

    /** A "see only assigned conversations" user. */
    protected function restricted(array $mailboxes, $name = null)
    {
        $u = $this->agent($mailboxes, $name);
        $u->permissions = [\App\User::PERM_ONLY_ASSIGNED_TICKETS => 1];
        $u->save();
        return \App\User::find($u->id);
    }

    /** Give a user the email subscription for an alert event (the migration does this for existing users). */
    protected function subscribe($user, $event)
    {
        \DB::table('subscriptions')->insert(['user_id' => $user->id, 'medium' => 1, 'event' => $event]);
    }

    protected function unsubscribe($user, $event)
    {
        \DB::table('subscriptions')->where('user_id', $user->id)->where('medium', 1)->where('event', $event)->delete();
    }

    /** makeUser() does not add default subscriptions; give both alert emails like the migration does. */
    protected function withEmails($user)
    {
        foreach ([150, 151] as $e) {
            if (!\DB::table('subscriptions')->where('user_id', $user->id)->where('medium', 1)->where('event', $e)->exists()) {
                $this->subscribe($user, $e);
            }
        }
        return $user;
    }

    /** A stage row. Mode: pool, named, round_robin, least_loaded. */
    protected function stage($name, $mode = 'pool', array $opts = [])
    {
        $id = \DB::table('cf_stages')->insertGetId([
            'name' => $name,
            'position' => $opts['position'] ?? (\DB::table('cf_stages')->max('position') + 1),
            'owner_user_id' => $opts['owner'] ?? null,
            'is_final' => !empty($opts['final']) ? 1 : 0,
            'assign_mode' => $mode,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($opts['users'] ?? [] as $u) {
            \DB::table('cf_stage_users')->insert(['stage_id' => $id, 'user_id' => $u->id]);
        }
        return \Modules\ClientFiles\Entities\Stage::find($id);
    }

    /** A customer conversation with one customer message, saved without other modules' hooks. */
    protected function conv($mailbox, $customer, array $o = [])
    {
        $folder = $mailbox->folders()->where('type', \App\Folder::TYPE_UNASSIGNED)->first();
        $c = new \App\Conversation();
        $c->type = \App\Conversation::TYPE_EMAIL;
        $c->subject = 'Taxes';
        $c->number = ++self::$num;
        $c->mailbox_id = $mailbox->id;
        $c->folder_id = $folder->id;
        $c->customer_id = $customer->id;
        $c->customer_email = $customer->getMainEmail();
        $c->status = \App\Conversation::STATUS_ACTIVE;
        $c->state = \App\Conversation::STATE_PUBLISHED;
        $c->source_via = \App\Thread::PERSON_CUSTOMER;
        $c->source_type = \App\Conversation::SOURCE_TYPE_EMAIL;
        $c->user_id = $o['user_id'] ?? null;
        $c->save();
        \DB::table('threads')->insert([
            'conversation_id' => $c->id, 'type' => \App\Thread::TYPE_CUSTOMER, 'status' => 1,
            'state' => \App\Thread::STATE_PUBLISHED, 'body' => 'Here are my slips', 'source_via' => \App\Thread::PERSON_CUSTOMER,
            'source_type' => 1, 'customer_id' => $customer->id, 'created_by_customer_id' => $customer->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return $c->fresh();
    }

    /**
     * A client file row. Options: owner (user), stage_days (days since it
     * entered the stage), due (Y-m-d), waiting_days, closed, convs (list of
     * conversations), mailbox (makes one conversation there), label.
     */
    protected function file($stage, array $o = [])
    {
        $customer = $o['customer'] ?? $this->makeCustomer();
        $now = \Modules\FileAlerts\Services\Clock::now();
        $since = $now->copy()->subDays($o['stage_days'] ?? 0)->subMinutes(5);
        $row = [
            'customer_id' => $customer->id,
            'label' => $o['label'] ?? '2026 file',
            'stage_id' => $stage->id,
            'owner_user_id' => isset($o['owner']) ? $o['owner']->id : null,
            'closed_at' => !empty($o['closed']) ? $now->format('Y-m-d H:i:s') : null,
            'stage_changed_at' => $since->format('Y-m-d H:i:s'),
            'created_at' => $since->format('Y-m-d H:i:s'),
            'updated_at' => $since->format('Y-m-d H:i:s'),
            'due_date' => $o['due'] ?? null,
        ];
        if (isset($o['waiting_days']) && \Schema::hasColumn('cf_files', 'waiting_since')) {
            $row['waiting_since'] = $now->copy()->subDays($o['waiting_days'])->subMinutes(5)->format('Y-m-d H:i:s');
        }
        $id = \DB::table('cf_files')->insertGetId($row);
        $convs = $o['convs'] ?? (isset($o['mailbox']) ? [$this->conv($o['mailbox'], $customer)] : []);
        foreach ($convs as $c) {
            \DB::table('cf_file_conversations')->insert(['conversation_id' => $c->id, 'file_id' => $id]);
        }
        return \Modules\ClientFiles\Entities\ClientFile::find($id);
    }

    /** What Client files fires after a stage change. */
    protected function fireStageChanged($file, $from, $to, $actor = null)
    {
        \Eventy::action('clientfiles.stage_changed', $file, $from, $to, $actor);
    }

    /** Email jobs queued, optionally of one kind. */
    protected function emails($kind = null)
    {
        $jobs = \Queue::pushed(SendAlertEmail::class)->all();
        if ($kind) {
            $jobs = array_values(array_filter($jobs, function ($j) use ($kind) {
                return $j->kind === $kind;
            }));
        }
        return array_values($jobs);
    }

    protected function emailedIds($kind = null)
    {
        $ids = array_map(function ($j) {
            return $j->user_id;
        }, $this->emails($kind));
        sort($ids);
        return $ids;
    }

    /** Website notification jobs queued for a user. */
    protected function bellJobs($user = null)
    {
        $out = [];
        foreach (\Queue::pushed(SendQueuedNotifications::class) as $job) {
            if (!$job->notification instanceof WebsiteNotification) {
                continue;
            }
            $to = $job->notifiables instanceof \Illuminate\Database\Eloquent\Model ? [$job->notifiables] : $job->notifiables;
            if ($user && !collect($to)->contains('id', $user->id)) {
                continue;
            }
            $out[] = $job;
        }
        return $out;
    }

    /** Deliver queued bell notifications into the notifications table, as the worker would, and return $user's rows. */
    protected function bell($user)
    {
        foreach ($this->bellJobs() as $job) {
            if (!in_array($job, $this->delivered, true)) {
                $job->handle(app(\Illuminate\Notifications\ChannelManager::class));
                $this->delivered[] = $job;
            }
        }
        return \DB::table('notifications')->where('notifiable_type', \App\User::class)->where('notifiable_id', $user->id)->get();
    }

    /**
     * Run $fn with jobs executed at once and every mail captured in memory.
     * Core's mail setup fires mail.reapply_mail_config; the in-memory mailer
     * is put back each time, so nothing can leave.
     *
     * @return \Swift_Message[]
     */
    protected function capture(callable $fn)
    {
        $transport = new \Illuminate\Mail\Transport\ArrayTransport();
        $mailer = new \Illuminate\Mail\Mailer(app('view'), new \Swift_Mailer($transport), app('events'));
        $mailer->alwaysFrom('alerts@example.test');
        $keep = function () use ($mailer) {
            \Mail::swap($mailer);
        };
        $keep();
        \Eventy::addAction('mail.reapply_mail_config', $keep, 1, 0);
        try {
            $fn();
        } finally {
            \Eventy::removeAction('mail.reapply_mail_config', $keep, 1);
            \App\Misc\Mail::$last_mail_config_hash = '';
            \Mail::clearResolvedInstance('mailer');
        }
        return array_values($transport->messages()->all());
    }

    /** Run queued email jobs inside capture(). */
    protected function deliverEmails()
    {
        $jobs = $this->emails();
        return $this->capture(function () use ($jobs) {
            foreach ($jobs as $job) {
                $job->handle();
            }
        });
    }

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
}
