<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateClientFilesTables extends Migration
{
    /** Each table is created only if missing, so up() can run again safely. */
    public function up()
    {
        $new_stages = !Schema::hasTable('cf_stages');
        if ($new_stages) {
            Schema::create('cf_stages', function (Blueprint $t) {
                $t->increments('id');
                $t->string('name', 100);
                $t->unsignedInteger('position')->default(0);
                // When a file enters this stage it is assigned to this user.
                // NULL = pool stage: unassigned until someone takes it.
                $t->unsignedInteger('owner_user_id')->nullable();
                $t->boolean('is_final')->default(false);
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('cf_files')) {
            Schema::create('cf_files', function (Blueprint $t) {
                $t->increments('id');
                $t->unsignedInteger('customer_id')->index();
                $t->string('label', 150);
                $t->unsignedInteger('stage_id')->index();
                $t->unsignedInteger('owner_user_id')->nullable()->index();
                $t->timestamp('closed_at')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('cf_file_conversations')) {
            Schema::create('cf_file_conversations', function (Blueprint $t) {
                $t->unsignedInteger('conversation_id')->primary();
                $t->unsignedInteger('file_id')->index();
            });
        }

        if (!Schema::hasTable('cf_events')) {
            Schema::create('cf_events', function (Blueprint $t) {
                $t->increments('id');
                $t->unsignedInteger('file_id')->index();
                $t->unsignedInteger('user_id')->nullable();
                $t->string('text', 255);
                $t->timestamp('created_at')->nullable();
            });
        }

        // Default stages only into a table made just now; a second run adds none.
        if ($new_stages) {
            $names = ['Engagement requested', 'Intake', 'Prep', 'Review', 'Second review',
                      'Signing', 'Payment', 'Filing', 'Complete'];
            foreach ($names as $i => $name) {
                \DB::table('cf_stages')->insert([
                    'name' => $name, 'position' => $i + 1,
                    'is_final' => $name === 'Complete' ? 1 : 0,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down()
    {
        Schema::dropIfExists('cf_events');
        Schema::dropIfExists('cf_file_conversations');
        Schema::dropIfExists('cf_files');
        Schema::dropIfExists('cf_stages');
    }
}
