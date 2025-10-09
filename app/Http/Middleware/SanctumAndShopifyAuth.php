<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Auth;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use App\Models\User;
use App\Models\OauthConnection;

class SanctumAndShopifyAuth
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $bearerToken = $request->bearerToken();
        $shopifyToken = $request->header('X-Shopify-Session-Token');
        \Log::info('Middleware check - initial', [
            'url' => $request->fullUrl(),      // full URL including query parameters
            'method' => $request->method(),    // HTTP method
            'bearer_token_present' => !empty($bearerToken),
            'shopify_token_present' => !empty($shopifyToken)
        ]);

        // Case 1: Bearer token (Sanctum) And When Both are present then priortizing bearer
        if ($request->bearerToken() ) {
            if ($shopifyToken) {
                \Log::warning('Both Bearer and Shopify tokens sent. Prioritizing Bearer token.');
            }

            $user = Auth::guard('sanctum')->user(); // attempts to authenticate token
            if (!$user) {
                return response()->json(['error' => 'Unauthenticated.'], 401);
            }
            // manually set request user
            $request->setUserResolver(fn() => $user);
            Auth::setUser($user);
            // \Log::info('middleware check - user', ['user' => Auth::user()]);        
            \Log::info('middleware check - bearer token');
            \Log::info('userR check', ['userRMiddlw' => $user]);
            return $next($request);
        }

        // Case 2: Shopify session token
        if ($shopifyToken) {
            try {
                $decoded = JWT::decode($shopifyToken, new Key(config('services.shopify.secret'), 'HS256'));

                if (empty($decoded->dest) || empty($decoded->sub)) {
                    return response()->json(['error' => 'Invalid Shopify session token'], 401);
                }

                if (isset($decoded->exp) && $decoded->exp < time()) {
                    return response()->json(['error' => 'Shopify session token expired'], 401);
                }

                \Log::info('decoded shopify response', ['response' => $decoded]);
                $decodedDest = preg_replace('#^https?://#', '', $decoded->dest);
                // Find the user via oauth_connections
                $connection = OauthConnection::where('provider', 'shopify')->where('metadata->shopify_user->id', $decoded->sub)
                    ->where('provider_id',  $decodedDest)->first();

                if (!$connection) {
                    return response()->json(['error' => 'Shopify User not found'], 401);
                }

                $user = User::find($connection->user_id);

                if (!$user) {
                    return response()->json(['error' => 'User not found'], 401);
                }

                $request->shopifySession = $decoded;
                $request->setUserResolver(fn() => $user);
                Auth::setUser($user);

            } catch (\Exception $e) {
                return response()->json([
                    'error' => 'Invalid Shopify session token',
                    'message' => $e->getMessage()
                ], 401);
            }

            return $next($request);
        }

        // Case 3: No auth provided
        return response()->json([
            'error' => 'Unauthorized: No valid Bearer or Shopify token provided'
        ], 401);
    }
}
