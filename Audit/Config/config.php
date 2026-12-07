<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

return [
    // Default number of days access log rows are kept. Admins can change it on
    // the Access log page. Values below log_retention_min_days are raised to it.
    'log_retention_days' => 400,
    'log_retention_min_days' => 30,

    // Views of the same conversation by the same user within this many minutes
    // of their last view are folded into one row.
    'view_dedupe_minutes' => 10,

    // Most conversations one purge request may delete, and how many are handed
    // to core's delete-forever at a time.
    'purge_cap' => 500,
    'purge_batch' => 100,

    // Seconds of PHP time a purge request may use. Raised to this only when
    // PHP's own limit is lower and not unlimited.
    'purge_time_limit' => 900,

    // A purge record still "running" with no progress for this many minutes
    // was cut off (crash or time limit) and is shown as interrupted.
    'purge_stale_minutes' => 30,

    // Rows per page on the access log, and most rows one CSV export may hold.
    'per_page' => 50,
    'csv_max_rows' => 100000,
];
