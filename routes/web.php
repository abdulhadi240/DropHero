<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect('app');
});
Route::get('/home', function () {
    return view('welcome');
});