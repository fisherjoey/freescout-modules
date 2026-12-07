<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

// Loaded when the module starts: registers the module's routes.
if (!app()->routesAreCached()) {
    require __DIR__ . '/Http/routes.php';
}
