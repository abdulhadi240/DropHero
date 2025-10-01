<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Http;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

class VerifyShopifySession
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $shopifyToken = $request->header('X-Shopify-Session-Token');

        if (!$shopifyToken) {
            return response()->json([
                'error' => 'Missing Shopify session token'
            ], 401);
        }

        try {
            // Decode the Shopify session token
            $decoded = JWT::decode($shopifyToken, new Key(config('services.shopify.secret'), 'HS256'));
            
            // Optionally, validate more claims like exp, aud, iss
            if (empty($decoded->dest) || empty($decoded->sub)) {
                return response()->json(['error' => 'Invalid Shopify session token'], 401);
            }

            // Make decoded token available in request
            $request->shopifySession = $decoded;
            // $request->attributes->add(['shopify_session' => $decoded]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Invalid Shopify session token',
                'message' => $e->getMessage()
            ], 401);
        }

        return $next($request);
    }
}
