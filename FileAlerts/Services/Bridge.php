<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\FileAlerts\Services;

use Illuminate\Support\Facades\Schema;

/**
 * Everything File alerts reads from the Client files module goes through here.
 *
 * Client files may be missing, older, or newer than this module. Every table
 * and column is checked before it is used, so with nothing to read this module
 * does nothing instead of failing.
 */
class Bridge
{
    const FILE_CLASS = '\Modules\ClientFiles\Entities\ClientFile';
    const STAGE_CLASS = '\Modules\ClientFiles\Entities\Stage';
    const SERVICE_CLASS = '\Modules\ClientFiles\Services\FileService';

    /**
     * Test hook: tables ("cf_stage_history") or columns ("cf_files.due_date")
     * to treat as missing. Dropping a real one would end the test transaction.
     *
     * @var string[]
     */
    public static $missing = [];

    /** Positive schema answers only; a missing table is asked again next time. */
    private static $known = [];

    public static function reset()
    {
        self::$missing = [];
        self::$known = [];
    }

    public static function has($table, $column = null)
    {
        $key = $column ? $table . '.' . $column : $table;
        if (in_array($table, self::$missing, true) || in_array($key, self::$missing, true)) {
            return false;
        }
        if (isset(self::$known[$key])) {
            return true;
        }
        try {
            $ok = Schema::hasTable($table) && (!$column || Schema::hasColumn($table, $column));
        } catch (\Throwable $e) {
            $ok = false;
        }
        if ($ok) {
            self::$known[$key] = true;
        }
        return $ok;
    }

    /** Client files is installed with the tables and columns every feature needs. */
    public static function ready()
    {
        if (!class_exists(self::FILE_CLASS) || !class_exists(self::STAGE_CLASS) || !class_exists(self::SERVICE_CLASS)) {
            return false;
        }
        // The classes autoload from Modules/ even when Client files is
        // disabled, and its tables stay; only its active flag says it is on.
        if (!self::clientFilesEnabled()) {
            return false;
        }
        foreach (['stage_id', 'owner_user_id', 'closed_at', 'customer_id', 'label'] as $col) {
            if (!self::has('cf_files', $col)) {
                return false;
            }
        }
        return self::has('cf_stages', 'name') && self::has('cf_stages', 'is_final');
    }

    /**
     * Whether Client files is switched on (Manage > Modules): core's own
     * active flag from its modules table, the flag FreeScout reads when it
     * decides which modules to load.
     */
    public static function clientFilesEnabled()
    {
        try {
            return (bool) \App\Module::isActive('clientfiles');
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function hasDueDates()
    {
        return self::has('cf_files', 'due_date');
    }

    public static function hasHistory()
    {
        return self::has('cf_stage_history', 'entered_at') && self::has('cf_stage_history', 'left_at');
    }

    public static function file($id)
    {
        $class = self::FILE_CLASS;
        return self::ready() && $id ? $class::find((int) $id) : null;
    }

    public static function stage($id)
    {
        $class = self::STAGE_CLASS;
        return self::ready() && $id ? $class::find((int) $id) : null;
    }

    /** Stages in board order: [id => name]. */
    public static function stageNames()
    {
        if (!self::ready()) {
            return [];
        }
        $q = \DB::table('cf_stages');
        if (self::has('cf_stages', 'position')) {
            $q->orderBy('position');
        }
        return $q->orderBy('id')->pluck('name', 'id')->all();
    }

    /** Stages that are not final, in board order: [id => name]. */
    public static function openStageNames()
    {
        if (!self::ready()) {
            return [];
        }
        $q = \DB::table('cf_stages')->where('is_final', 0);
        if (self::has('cf_stages', 'position')) {
            $q->orderBy('position');
        }
        return $q->orderBy('id')->pluck('name', 'id')->all();
    }

    /**
     * The stage's effective mode: Client files' own Stage::mode() when it has
     * one, otherwise worked out from the columns the same way.
     */
    public static function mode($stage)
    {
        if (!$stage) {
            return null;
        }
        if (method_exists($stage, 'mode')) {
            return $stage->mode();
        }
        $mode = self::has('cf_stages', 'assign_mode') ? ($stage->assign_mode ?: 'pool') : 'pool';
        if ($mode === 'pool' && !empty($stage->owner_user_id)) {
            return 'named';
        }
        if ($mode === 'named' && empty($stage->owner_user_id)) {
            return 'pool';
        }
        return $mode;
    }

    /** User ids on the stage's own list (cf_stage_users), if it has one. */
    public static function stageUserIds($stage_id)
    {
        if (!self::has('cf_stage_users', 'user_id')) {
            return [];
        }
        return \DB::table('cf_stage_users')->where('stage_id', (int) $stage_id)->orderBy('user_id')
            ->pluck('user_id')->map(function ($id) {
                return (int) $id;
            })->all();
    }

    /** Client files' own access rule: the user can open every conversation in the file. */
    public static function canAccess($file, $user)
    {
        if (!$file || !$user || !self::ready()) {
            return false;
        }
        $service = self::SERVICE_CLASS;
        if (!method_exists($service, 'canAccess')) {
            return false;
        }
        try {
            return (bool) $service::canAccess($file, $user);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Newest existing conversation of each file: [file_id => conversation_id]. */
    public static function newestConversationIds(array $file_ids)
    {
        if (!$file_ids || !self::has('cf_file_conversations', 'file_id')) {
            return [];
        }
        return \DB::table('cf_file_conversations as fc')
            ->join('conversations as c', 'c.id', '=', 'fc.conversation_id')
            ->whereIn('fc.file_id', array_map('intval', $file_ids))
            ->groupBy('fc.file_id')
            ->select('fc.file_id', \DB::raw('max(fc.conversation_id) as cid'))
            ->pluck('cid', 'file_id')->map(function ($v) {
                return (int) $v;
            })->all();
    }

    /** The Files board, optionally "My files" only. */
    public static function boardUrl($mine = false)
    {
        $params = $mine ? ['mine' => 1] : [];
        if (\Route::has('clientfiles.board')) {
            return route('clientfiles.board', $params);
        }
        return url('/client-files') . ($mine ? '?mine=1' : '');
    }

    /**
     * Every open file that is not in a final stage, with what the alerts need:
     * id, label, customer_id, stage_id, stage_name, owner_user_id, since (when
     * it entered its current stage), due_date, waiting_since. Columns that do
     * not exist come back as null.
     */
    public static function openFiles()
    {
        if (!self::ready()) {
            return [];
        }
        $cols = ['f.id', 'f.label', 'f.customer_id', 'f.stage_id', 'f.owner_user_id', 'f.created_at', 's.name as stage_name'];
        $cols[] = self::has('cf_files', 'stage_changed_at') ? 'f.stage_changed_at' : \DB::raw('null as stage_changed_at');
        $cols[] = self::hasDueDates() ? 'f.due_date' : \DB::raw('null as due_date');
        $cols[] = self::has('cf_files', 'waiting_since') ? 'f.waiting_since' : \DB::raw('null as waiting_since');
        $q = \DB::table('cf_files as f')->join('cf_stages as s', 's.id', '=', 'f.stage_id')
            ->whereNull('f.closed_at')->where('s.is_final', 0)->select($cols)->orderBy('f.id');
        $rows = $q->get();

        $entered = [];
        if (self::hasHistory() && count($rows)) {
            // The open visit of each file: the row with no left_at.
            $entered = \DB::table('cf_stage_history')->whereNull('left_at')
                ->whereIn('file_id', $rows->pluck('id')->all())
                ->select('file_id', 'stage_id', \DB::raw('max(entered_at) as entered_at'))
                ->groupBy('file_id', 'stage_id')->get()
                ->mapWithKeys(function ($r) {
                    return [$r->file_id . ':' . $r->stage_id => $r->entered_at];
                })->all();
        }

        $out = [];
        foreach ($rows as $r) {
            $since = $entered[$r->id . ':' . $r->stage_id] ?? null;
            $since = $since ?: ($r->stage_changed_at ?: $r->created_at);
            $out[] = [
                'id' => (int) $r->id,
                'label' => (string) $r->label,
                'customer_id' => (int) $r->customer_id,
                'stage_id' => (int) $r->stage_id,
                'stage_name' => (string) $r->stage_name,
                'owner_user_id' => $r->owner_user_id ? (int) $r->owner_user_id : null,
                'since' => $since,
                'due_date' => $r->due_date ? substr((string) $r->due_date, 0, 10) : null,
                'waiting_since' => $r->waiting_since,
            ];
        }
        return $out;
    }

    /** Display names of customers: [id => name]. Names fall back to the email. */
    public static function customerNames(array $ids)
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $out = [];
        foreach (\App\Customer::whereIn('id', $ids)->get() as $c) {
            $name = trim((string) $c->getFullName(true));
            $out[$c->id] = $name !== '' ? $name : __('Client #:id', ['id' => $c->id]);
        }
        return $out;
    }
}
