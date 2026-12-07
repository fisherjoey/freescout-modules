<?php

/*
 * Boots a FreeScout install for the modules' tests. Point FREESCOUT_PATH at the
 * install (default /var/www/html).
 * Tests run against a separate database, set by FREESCOUT_TEST_DB, because the
 * suite migrates it fresh. Never point this at a database that holds real data.
 */

$root = getenv('FREESCOUT_PATH') ?: '/var/www/html';
$db = getenv('FREESCOUT_TEST_DB') ?: 'freescout_test';

foreach (['DB_DATABASE'] as $k) {
    putenv("$k=$db");
    $_ENV[$k] = $db;
    $_SERVER[$k] = $db;
}

require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

// FreeScout caches its config, so the env override above may be ignored.
// Point the connection at the test database explicitly, then verify.
$default = config('database.default');
config(["database.connections.$default.database" => $db]);
\DB::purge($default);

if (\DB::connection()->getDatabaseName() !== $db) {
    fwrite(STDERR, "Refusing to run: connected to " . \DB::connection()->getDatabaseName() . ", expected $db\n");
    exit(1);
}

\Artisan::call('migrate:fresh', ['--force' => true]);

require_once __DIR__ . '/TestCase.php';

$GLOBALS['freescout_app'] = $app;
