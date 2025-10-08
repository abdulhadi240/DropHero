<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\ContactUs;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Auth;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use App\Models\OauthConnection;

class GeneralTaskController extends BaseController
{
    public function storeMessage(Request $request)
    {
        $validated = $request->validate([
            'first_name' => 'required|string|max:100',
            'last_name'  => 'required|string|max:100',
            'email'      => 'required|email|max:255',
            'subject'    => 'required|string|max:255',
            'message'    => 'required|string|max:2000',
        ]);

        $contact = ContactUs::create([
            'first_name' => Str::title($validated['first_name']),
            'last_name'  => Str::title($validated['last_name']),
            'email'      => $validated['email'],
            'subject'    => $validated['subject'],
            'message'    => trim($validated['message']),
            'ip_address' => $request->getClientIp(),
            'user_agent' => $request->header('User-Agent'),
        ]);

        return $this->successResponse([
            'status'  => 'success',
            'message' => 'Your message has been received.',
        ], 201);
    }

    public function createJwtToken(Request $request)
    {   
        $user = $request->user();
        $connection = OauthConnection::where('user_id', $user->id)->where('provider', 'shopify')-> where('provider_id', 'clothing-store890.myshopify.com')->first();

        $secret = config('services.shopify.secret'); // from Shopify Partners dashboard
        $apiKey = config('services.shopify.key');  
        $shopDomain = $connection->provider_id; // your dev store domain
        $shopId = 276452704257; // Shopify numeric shop ID

        $payload = [
            'iss' => 'http://127.0.0.1:8000',   // your app domain
            'dest' => "https://{$shopDomain}",                        // store domain
            'aud' => $apiKey,                      // Shopify API key
            'sub' => "gid://shopify/Shop/{$shopId}",     // unique shop ID
            'iat' => time(),                              // issued at
            'exp' => time() + 3600,                       // expiry (1 hour)
        ];

        $token = JWT::encode($payload, $secret, 'HS256');

        return response()->json([
            'token' => $token,
        ]);
    }
}
