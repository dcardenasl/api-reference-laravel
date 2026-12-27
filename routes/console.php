<?php

use App\Features\Auth\AdminBootstrapService;
use Illuminate\Support\Facades\Artisan;

// Idempotent: creates the admin of ADMIN_EMAIL and ADMIN_PASSWORD only while there are no users; never overwrites.
Artisan::command('auth:bootstrap-admin', function (AdminBootstrapService $service): int {
    $this->info($service->ensureAdmin() ? 'Initial admin created.' : 'Users already exist; nothing to do.');

    return 0;
})->purpose('Create the initial admin when there are no users');
