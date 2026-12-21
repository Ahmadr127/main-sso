<?php
require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Role;

echo "=== SSO roles ===" . PHP_EOL;
foreach (Role::orderBy('id')->get() as $r) {
    echo sprintf("  %2d  %-20s display=%s", $r->id, $r->name, $r->display_name) . PHP_EOL;
}
