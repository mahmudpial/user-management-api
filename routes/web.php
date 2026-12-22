<?php

use App\Http\Controllers\Api\AffiliateController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/go/{slug}', [AffiliateController::class, 'redirect'])->middleware('throttle:affiliate-web-redirect');
