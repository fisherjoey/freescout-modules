<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClientFiles\Console;

use Illuminate\Console\Command;
use Modules\ClientFiles\Services\Away;

/** Starts away periods that have begun and hands files back when they are over. */
class AwaySyncCommand extends Command
{
    protected $signature = 'clientfiles:away-sync';

    protected $description = 'Client Files: hand files to delegates when an away period starts, and back when it ends';

    public function handle()
    {
        $r = Away::sync();
        $this->info('Away periods started: ' . $r['started'] . ', ended: ' . $r['ended'] . '.');
        return 0;
    }
}
