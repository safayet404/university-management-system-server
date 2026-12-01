<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// A platform admin: signs in without an institution code and manages every
// institution at /platform. Run once against the live database:
//   php artisan platform:admin you@example.com --name="Your Name"
Artisan::command('platform:admin {email} {--name=Platform Admin}', function (string $email) {
    $user = \App\Models\User::whereNull('institution_id')->where('email', $email)->first();
    $password = $this->secret('Password (at least 8 characters, letters and numbers)');

    if (strlen((string) $password) < 8 || ! preg_match('/[a-z]/i', $password) || ! preg_match('/\d/', $password)) {
        $this->error('The password needs at least 8 characters with letters and numbers.');
        return 1;
    }

    $user ??= new \App\Models\User(['email' => $email]);
    $user->forceFill([
        'name'              => $user->name ?: $this->option('name'),
        'password'          => $password,
        'status'            => 'active',
        'is_platform_admin' => true,
    ])->save();

    $this->info("Platform admin ready: {$email}. Sign in without an institution code.");
})->purpose('Create or update a platform admin account');
