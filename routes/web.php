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
Route::get('/billing', function(Request $request)
{
        $user = auth()->user();
      
        //   dd(config('paddle.api_key'));
        $checkout = $request->user()->checkout('pri_01k2h5rwmrwd2n7hs077vcq9hy')
            ->returnTo(route('welcome'));
    return view('billing', ['checkout' => $checkout]);
  
    //     $subscription = $user->subscriptions()->active()->first();

    //     if (! $subscription) {
    //         return response()->json([
    //             'status'  => 'error',
    //             'message' => 'You do not have an active subscription, so you cannot update your payment method.'
    //         ], 404);
    //     }

    //    return $subscription->redirectToUpdatePaymentMethod();
})->middleware('auth:sanctum');