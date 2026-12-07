<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Households: a named group of customers. A customer is in at most one. */
class ClientFilesHouseholds extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('cf_households')) {
            Schema::create('cf_households', function (Blueprint $t) {
                $t->increments('id');
                $t->string('name', 150);
                $t->unsignedInteger('created_by_user_id')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('cf_household_members')) {
            Schema::create('cf_household_members', function (Blueprint $t) {
                // Primary key on the customer: one household per customer, enforced by the database.
                $t->unsignedInteger('customer_id')->primary();
                $t->unsignedInteger('household_id')->index();
                $t->unsignedInteger('added_by_user_id')->nullable();
                $t->timestamp('created_at')->nullable();
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('cf_household_members');
        Schema::dropIfExists('cf_households');
    }
}
