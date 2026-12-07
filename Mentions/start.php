<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

// Runs when the module starts: load the module's routes.
if (!app()->routesAreCached()) {
    require __DIR__ . '/Http/routes.php';
}
