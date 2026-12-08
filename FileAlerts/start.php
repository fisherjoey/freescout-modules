<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

// Runs when the module starts: load the routes unless they are cached.
if (!app()->routesAreCached()) {
    require __DIR__ . '/Http/routes.php';
}
