<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/admin/queue/clear', function () {
    Artisan::call('queue:clear');
    Artisan::call('queue:restart');
    Artisan::call('queue:flush');

    return response()->json(['status' => 'Queue cleared and restarted']);
});
