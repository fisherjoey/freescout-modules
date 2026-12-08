<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

return [
    // When the daily list runs, Monday to Friday, in the instance timezone.
    'digest_time' => '07:30',
    // Rows in one person's daily list before "and N more".
    'max_rows' => 25,
    // Files in the "worst" list of the weekly admin summary.
    'worst_rows' => 15,
    // A file is "due soon" when its due date is today or up to this many days ahead.
    'due_soon_days' => 7,
];
