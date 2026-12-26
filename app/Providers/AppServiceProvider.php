<?php

namespace App\Providers;

use App\Common\StartupCheck;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Settings of the reference contract (annex A.7), kept with the code under app/.
        $this->mergeConfigFrom(app_path('Common/reference.php'), 'reference');
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Composer (package:discover) and PHPStan boot the application without an environment.
        if (defined('__PHPSTAN_RUNNING__') || ($this->app->runningInConsole() && ($_SERVER['argv'][1] ?? '') === 'package:discover')) {
            return;
        }
        StartupCheck::assertJwtSecret(config('reference.jwt_secret'));
    }
}
