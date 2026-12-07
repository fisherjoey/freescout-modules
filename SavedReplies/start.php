<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

// Loaded by the module system when the module starts: registers the module routes.
if (!app()->routesAreCached()) {
    require __DIR__ . '/Http/routes.php';
}
