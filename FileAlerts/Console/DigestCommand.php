<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\FileAlerts\Console;

use Illuminate\Console\Command;
use Modules\FileAlerts\Services\Digest;

/**
 * Sends the daily lists (and on Mondays the weekly admin summary). Core's
 * scheduler runs it at 07:30 on weekdays. Running it twice on one day sends
 * nothing new: each list is claimed once per person and day.
 */
class DigestCommand extends Command
{
    protected $signature = 'filealerts:digest {--weekly : Also send the weekly admin summary, whatever the day}';

    protected $description = 'Send the daily lists of late, due soon and stuck client files (and the weekly summary on Mondays)';

    public function handle()
    {
        $stats = Digest::runScheduled($this->option('weekly') ? true : null);
        $this->info(sprintf('Daily lists: %d by email, %d in the bell only. Weekly summaries: %d. Skipped: %d.',
            $stats['daily_email'], $stats['daily_bell_only'], $stats['weekly'], array_sum($stats['skipped'])));
        return 0;
    }
}
