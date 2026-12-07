<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

if (!app()->routesAreCached()) {
    require __DIR__ . '/Http/routes.php';
}
