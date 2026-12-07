<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Assignment modes per stage: pool, named, round robin, least loaded.
 * Adds columns and tables only; existing cf_* tables and columns are untouched.
 */
class ClientFilesAssignmentModes extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('cf_stages', 'assign_mode')) {
            Schema::table('cf_stages', function (Blueprint $t) {
                // pool | named | round_robin | least_loaded
                $t->string('assign_mode', 20)->default('pool')->after('owner_user_id');
                // Round robin cursor: the last user this stage handed a file to.
                $t->unsignedInteger('rr_last_user_id')->nullable()->after('assign_mode');
            });
            self::mapExistingStages();
        }

        if (!Schema::hasTable('cf_stage_users')) {
            Schema::create('cf_stage_users', function (Blueprint $t) {
                $t->unsignedInteger('stage_id');
                $t->unsignedInteger('user_id');
                $t->primary(['stage_id', 'user_id']);
            });
        }

        // One row per user the module has ever auto-assigned or handed a file to.
        // last_seq comes from the "assign" counter, so "assigned longest ago" is
        // exact even within one second.
        if (!Schema::hasTable('cf_assignees')) {
            Schema::create('cf_assignees', function (Blueprint $t) {
                $t->unsignedInteger('user_id')->primary();
                $t->unsignedBigInteger('last_seq')->default(0);
                $t->timestamp('last_assigned_at')->nullable();
            });
        }

        // Counter rows. The "assign" row is locked (SELECT ... FOR UPDATE) around
        // every automatic pick so two picks never read the same loads.
        if (!Schema::hasTable('cf_counters')) {
            Schema::create('cf_counters', function (Blueprint $t) {
                $t->string('name', 40)->primary();
                $t->unsignedBigInteger('value')->default(0);
            });
        }
        if (!\DB::table('cf_counters')->where('name', 'assign')->exists()) {
            \DB::table('cf_counters')->insert(['name' => 'assign', 'value' => 0]);
        }
    }

    /** Existing rows: a named owner means "named", everything else is a pool. */
    public static function mapExistingStages()
    {
        \DB::table('cf_stages')->whereNotNull('owner_user_id')->update(['assign_mode' => 'named']);
        \DB::table('cf_stages')->whereNull('owner_user_id')->update(['assign_mode' => 'pool']);
    }

    public function down()
    {
        Schema::dropIfExists('cf_counters');
        Schema::dropIfExists('cf_assignees');
        Schema::dropIfExists('cf_stage_users');
        if (Schema::hasColumn('cf_stages', 'assign_mode')) {
            Schema::table('cf_stages', function (Blueprint $t) {
                $t->dropColumn(['assign_mode', 'rr_last_user_id']);
            });
        }
    }
}
