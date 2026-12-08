<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Checklist templates by return type. The single default checklist becomes
 * the "Employee" template (marked as the default), three example templates
 * are added, and each file records its return type (template_id).
 */
class ClientFilesChecklistTemplates extends Migration
{
    public static $examples = [
        'Employee' => [], // gets the existing default items
        'Self-employed' => ['T4A slips', 'Business income records', 'Business expense receipts', 'Vehicle log',
            'Home office expenses', 'GST/HST return', "Last year's return"],
        'Rental income' => ['Rent received', 'Mortgage interest statement', 'Property tax bill', 'Repair and maintenance receipts',
            'Insurance', 'Utilities', "Last year's return"],
        'Corporate' => ['Year end financial statements', 'Bank statements', 'General ledger', 'T4 summary',
            "Last year's T2 return", 'Shareholder loan details'],
    ];

    public function up()
    {
        $new = !Schema::hasTable('cf_checklist_templates');
        if ($new) {
            Schema::create('cf_checklist_templates', function (Blueprint $t) {
                $t->increments('id');
                $t->string('name', 100);
                $t->boolean('is_default')->default(false);
                $t->unsignedInteger('position')->default(0);
                $t->timestamps();
            });
        }
        if (!Schema::hasColumn('cf_checklist_defaults', 'template_id')) {
            Schema::table('cf_checklist_defaults', function (Blueprint $t) {
                $t->unsignedInteger('template_id')->nullable()->index();
            });
        }
        if (!Schema::hasColumn('cf_files', 'template_id')) {
            Schema::table('cf_files', function (Blueprint $t) {
                // The file's return type. NULL when its template was deleted.
                $t->unsignedInteger('template_id')->nullable()->index();
            });
        }
        if ($new) {
            self::seed();
        }
        // Files only on the first run: later a NULL return type means its template was deleted.
        self::adoptOrphans($new);
    }

    /** The example templates; the first is the default. */
    public static function seed()
    {
        $pos = 0;
        foreach (self::$examples as $name => $items) {
            $id = \DB::table('cf_checklist_templates')->insertGetId([
                'name' => $name, 'is_default' => $pos === 0 ? 1 : 0, 'position' => ++$pos,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($items as $i => $item) {
                \DB::table('cf_checklist_defaults')->insert([
                    'name' => $item, 'position' => $i + 1, 'template_id' => $id, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    /** Default items without a template, and files without a return type, go to the default template. */
    public static function adoptOrphans($files = true)
    {
        $default = \DB::table('cf_checklist_templates')->orderBy('is_default', 'desc')->orderBy('position')->orderBy('id')->value('id');
        if (!$default) {
            return;
        }
        \DB::table('cf_checklist_defaults')->whereNull('template_id')->update(['template_id' => $default]);
        if ($files) {
            \DB::table('cf_files')->whereNull('template_id')->update(['template_id' => $default]);
        }
    }

    public function down()
    {
        if (Schema::hasTable('cf_checklist_templates') && Schema::hasColumn('cf_checklist_defaults', 'template_id')) {
            // Only the default template's items stay as the single default list.
            $default = \DB::table('cf_checklist_templates')->orderBy('is_default', 'desc')->orderBy('position')->orderBy('id')->value('id');
            \DB::table('cf_checklist_defaults')->where(function ($q) use ($default) {
                $q->whereNull('template_id')->orWhere('template_id', '!=', (int) $default);
            })->delete();
        }
        if (Schema::hasColumn('cf_files', 'template_id')) {
            Schema::table('cf_files', function (Blueprint $t) {
                $t->dropIndex(['template_id']);
                $t->dropColumn('template_id');
            });
        }
        if (Schema::hasColumn('cf_checklist_defaults', 'template_id')) {
            Schema::table('cf_checklist_defaults', function (Blueprint $t) {
                $t->dropIndex(['template_id']);
                $t->dropColumn('template_id');
            });
        }
        Schema::dropIfExists('cf_checklist_templates');
    }
}
