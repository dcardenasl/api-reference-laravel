<?php

use Illuminate\Support\Env;

// Settings of the reference contract (annex A.7). DATABASE_URL is read by config/database.php.
// Env::get (not env()) because this file lives under app/ and is merged by AppServiceProvider.
return [
    'jwt_secret' => Env::get('JWT_SECRET'),
    'access_token_ttl_seconds' => (int) Env::get('ACCESS_TOKEN_TTL_SECONDS', 900),
    'refresh_token_ttl_seconds' => (int) Env::get('REFRESH_TOKEN_TTL_SECONDS', 604800),
    'admin_email' => Env::get('ADMIN_EMAIL'),
    'admin_password' => Env::get('ADMIN_PASSWORD'),
];
