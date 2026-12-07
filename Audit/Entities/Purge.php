<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Audit\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\Audit\Services\Clock;

/**
 * Record of one purge run, written before anything is deleted.
 *
 * Rows are append-only at the application level. The model refuses saves of
 * existing rows, deletes, and mass updates or deletes through its query
 * builder. The one exception is progress(): while a row's outcome is
 * "running", it may change the outcome and the progress columns, and nothing
 * else. Who ran it, when, the years, cutoff, planned count and fingerprint
 * never change after the row is written.
 *
 * This is enforced by PHP code only. A database user, or code that goes
 * around the model with \DB::table(), can still change or delete rows, and
 * the migration's down() drops the table.
 */
class Purge extends Model
{
    const OUTCOME_RUNNING = 'running';
    const OUTCOME_DONE = 'done';
    const OUTCOME_FAILED = 'failed';
    /** Written by version 0.1.0 when a run stopped on an error. */
    const OUTCOME_PARTIAL = 'partial';

    /** Columns progress() may change. */
    const PROGRESS_COLUMNS = ['outcome', 'purged_count', 'skipped_count', 'skipped_ids', 'log_rows_removed', 'error', 'updated_at', 'finished_at'];

    protected $table = 'audit_purges';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $dates = ['created_at', 'cutoff_at', 'updated_at', 'finished_at'];

    protected static function boot()
    {
        parent::boot();
        static::updating(function () {
            throw new \LogicException('Purge records are append-only.');
        });
        static::deleting(function () {
            throw new \LogicException('Purge records are append-only.');
        });
    }

    /** Builder that refuses mass updates and deletes. */
    public function newEloquentBuilder($query)
    {
        return new PurgeBuilder($query);
    }

    /** Write the record of a run that is about to start deleting. */
    public static function start(array $attributes)
    {
        $attributes['outcome'] = self::OUTCOME_RUNNING;
        return static::create($attributes);
    }

    /**
     * The only way to change a purge record: update the outcome and progress
     * columns of a row that is still "running". Any other column is refused.
     * Returns true when the row was running and has been updated.
     */
    public static function progress($id, array $values)
    {
        $bad = array_diff(array_keys($values), self::PROGRESS_COLUMNS);
        if ($bad) {
            throw new \LogicException('Purge records are append-only; cannot change ' . implode(', ', $bad) . '.');
        }
        if (isset($values['outcome']) && !in_array($values['outcome'], [self::OUTCOME_RUNNING, self::OUTCOME_DONE, self::OUTCOME_FAILED], true)) {
            throw new \LogicException('Unknown purge outcome.');
        }
        if (!array_key_exists('updated_at', $values)) {
            $values['updated_at'] = Clock::now();
        }
        foreach (['updated_at', 'finished_at'] as $k) {
            if (isset($values[$k]) && $values[$k] instanceof \DateTimeInterface) {
                $values[$k] = $values[$k]->format('Y-m-d H:i:s');
            }
        }
        return \DB::table((new static())->getTable())
            ->where('id', (int) $id)
            ->where('outcome', self::OUTCOME_RUNNING)
            ->update($values) > 0;
    }

    /**
     * What the history table shows. A row still "running" with no progress
     * for longer than audit.purge_stale_minutes was cut off by a crash or a
     * time limit: it is shown as interrupted.
     */
    public function displayOutcome()
    {
        if ($this->outcome !== self::OUTCOME_RUNNING) {
            return (string) $this->outcome;
        }
        $last = $this->updated_at ?: $this->created_at;
        $stale = Clock::now()->subMinutes(max(1, (int) config('audit.purge_stale_minutes', 30)));
        return ($last && $last->lt($stale)) ? 'interrupted' : 'running';
    }
}
