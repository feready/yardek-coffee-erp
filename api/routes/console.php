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
    if (DB::table('users')->where('email',$email)->exists()) {
        $this->error('An account with this email already exists. No changes made.');
        return 1;
    }
    DB::table('users')->insert([
        'name'=>'Yardek Owner','email'=>$email,'password'=>Hash::make($password),'role'=>'owner',
        'created_at'=>now(),'updated_at'=>now(),
    ]);
    $this->info('Owner account created. Remove YARDEK_ADMIN_PASSWORD from environment after use.');
    return 0;
})->purpose('Create the first Yardek Coffee owner account from environment credentials');

Artisan::command('yardek:bootstrap-inventory', function () {
    $now=now();
    foreach ([
        ['code'=>'KG','name'=>'Kilogram','dimension'=>'weight'],
        ['code'=>'G','name'=>'Gram','dimension'=>'weight'],
        ['code'=>'L','name'=>'Liter','dimension'=>'volume'],
        ['code'=>'ML','name'=>'Milliliter','dimension'=>'volume'],
        ['code'=>'PCS','name'=>'Pieces','dimension'=>'count'],
        ['code'=>'BTL','name'=>'Bottle','dimension'=>'count'],
    ] as $unit) {
        DB::table('units')->updateOrInsert(['code'=>$unit['code']],$unit);
    }
    foreach ([
        ['code'=>'WH-CENTRAL','name'=>'Gudang Pusat Yardek','location_type'=>'central_warehouse','outlet_id'=>null],
        ['code'=>'TRANSIT','name'=>'Lokasi Transit Transfer','location_type'=>'transit','outlet_id'=>null],
    ] as $location) {
        DB::table('inventory_locations')->updateOrInsert(['code'=>$location['code']],$location+['is_active'=>true,'created_at'=>$now,'updated_at'=>$now]);
    }
    $this->info('Unit standar, Gudang Pusat, dan Lokasi Transit berhasil disiapkan.');
    return 0;
})->purpose('Create standard units and central inventory locations');
