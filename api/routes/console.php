<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;

Artisan::command('yardek:create-admin', function () {
    $email = env('YARDEK_ADMIN_EMAIL');
    $password = env('YARDEK_ADMIN_PASSWORD');
    if (!$email || !$password) {
        $this->error('Set YARDEK_ADMIN_EMAIL and YARDEK_ADMIN_PASSWORD in the service environment first.');
        return 1;
    }
    $existing = DB::table('users')->where('email', $email)->first();
    if ($existing) {
        $this->error('An account with this email already exists. No changes made.');
        return 1;
    }
    DB::table('users')->insert([
        'id' => (string) Str::uuid(),
        'name' => 'Yardek Owner',
        'email' => $email,
        'password' => Hash::make($password),
        'role' => 'owner',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $this->info('Owner account created. Remove YARDEK_ADMIN_PASSWORD from environment after use.');
    return 0;
})->purpose('Create the first Yardek Coffee owner account from environment credentials');
