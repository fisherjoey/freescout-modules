<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tables for File alerts. Each one is created only when missing, so up() can
 * run again safely. Existing users get the two alert email subscriptions
 * (pool alerts and the daily list); they can untick them on their
 * Notifications page.
 */
class CreateFileAlertsTables extends Migration
{
    const MEDIUM_EMAIL = 1;
    const EVENT_POOL = 150;
    const EVENT_DIGEST = 151;

    public function up()
    {
        // One row per pool alert sent: the hourly limit per person and file.
        if (!Schema::hasTable('fa_pool_alerts')) {
            Schema::create('fa_pool_alerts', function (Blueprint $t) {
                $t->increments('id');
                $t->unsignedInteger('file_id');
                $t->unsignedInteger('user_id');
                // Hour slot (UTC, YmdH): two alerts racing in one hour hit the unique key.
                $t->string('slot', 10);
                $t->timestamp('created_at')->nullable();
                $t->unique(['file_id', 'user_id', 'slot'], 'fa_pool_alerts_once');
                $t->index(['file_id', 'user_id', 'created_at'], 'fa_pool_alerts_recent');
            });
        }

        // One row per person, kind (daily or weekly) and day: never two lists a day.
        if (!Schema::hasTable('fa_digests')) {
            Schema::create('fa_digests', function (Blueprint $t) {
                $t->increments('id');
                $t->unsignedInteger('user_id');
                $t->string('kind', 10);
                $t->date('day');
                $t->unsignedInteger('items')->default(0);
                $t->timestamp('created_at')->nullable();
                $t->unique(['user_id', 'kind', 'day'], 'fa_digests_once');
            });
        }

        // Per-stage "stuck after N days" overrides. 0 means never flag that stage.
        if (!Schema::hasTable('fa_stage_thresholds')) {
            Schema::create('fa_stage_thresholds', function (Blueprint $t) {
                $t->unsignedInteger('stage_id')->primary();
                $t->unsignedSmallInteger('days');
            });
        }

        // What each run of the list did, for the "last run" panel.
        if (!Schema::hasTable('fa_runs')) {
            Schema::create('fa_runs', function (Blueprint $t) {
                $t->increments('id');
                $t->string('kind', 20);
                $t->unsignedInteger('user_id')->nullable();
                $t->unsignedInteger('sent')->default(0);
                $t->unsignedInteger('skipped')->default(0);
                $t->text('details')->nullable();
                $t->timestamp('started_at')->nullable();
                $t->timestamp('finished_at')->nullable();
                $t->index(['kind', 'id']);
            });
        }

        foreach ([self::EVENT_POOL, self::EVENT_DIGEST] as $event) {
            $have = \DB::table('subscriptions')->where('medium', self::MEDIUM_EMAIL)->where('event', $event)->pluck('user_id')->all();
            $rows = [];
            foreach (\DB::table('users')->whereNotIn('id', $have ?: [0])->pluck('id') as $user_id) {
                $rows[] = ['user_id' => $user_id, 'medium' => self::MEDIUM_EMAIL, 'event' => $event];
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                \DB::table('subscriptions')->insert($chunk);
            }
        }
    }

    public function down()
    {
        \DB::table('subscriptions')->whereIn('event', [self::EVENT_POOL, self::EVENT_DIGEST])->delete();
        \DB::table('options')->where('name', 'like', 'filealerts.%')->delete();
        Schema::dropIfExists('fa_runs');
        Schema::dropIfExists('fa_stage_thresholds');
        Schema::dropIfExists('fa_digests');
        Schema::dropIfExists('fa_pool_alerts');
    }
}
