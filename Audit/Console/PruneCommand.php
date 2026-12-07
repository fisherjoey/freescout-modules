<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Audit\Console;

use Illuminate\Console\Command;
use Modules\Audit\Services\AccessLogger;
use Modules\Audit\Services\Settings;

/** Deletes access log rows older than the configured retention. Never touches audit_purges. */
class PruneCommand extends Command
{
    protected $signature = 'audit:prune';

    protected $description = 'Delete Audit access log rows older than the configured number of days';

    public function handle()
    {
        $n = AccessLogger::prune();
        $this->info('Deleted ' . $n . ' access log rows older than ' . Settings::logRetentionDays() . ' days.');
        return 0;
    }
}
