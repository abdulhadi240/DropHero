<?php

use Illuminate\Support\Facades\Route;
use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

Route::get('/', function () {
    return redirect('app');
});
Route::get('/home', function () {
    return view('welcome');
})->name('welcome');
// Route::get('/billing', function(Request $request)
// {
//         $user = auth()->user();
      
//         //   dd(config('paddle.api_key'));
//         $checkout = $request->user()->checkout('pri_01k2h5xw7785n79m9yj7psvdfe')
//             ->returnTo(route('welcome'));
//     return view('billing', ['checkout' => $checkout]);
// })->middleware('auth:sanctum');