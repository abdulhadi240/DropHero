<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use App\Models\OauthConnection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends BaseController
{
    /**
     * Register a new user
     */
    public function register(RegisterRequest $request)
    {
        try {
            $user = User::create([
                'name' => $request->name,
                'email' => $request->email,
                'password' => Hash::make($request->password),
                'role' => 'user',
                'credits' => 5, // Default credits
            ]);

            $token = $user->createToken('auth_token')->plainTextToken;

            return $this->createdResponse([
                'user' => new UserResource($user),
                'token' => $token,
                'token_type' => 'Bearer'
            ], 'User registered successfully');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Registration failed: ' . $e->getMessage());
        }
    }

    /**
     * Login user
     */
    public function login(LoginRequest $request)
    {
        try {
            $user = User::where('email', $request->email)->first();

            if (!$user || !Hash::check($request->password, $user->password)) {
                return $this->unauthorizedResponse('Invalid credentials');
            }

            // Update last login
            $user->update(['last_login_at' => now()]);

            $token = $user->createToken('auth_token')->plainTextToken;

            return $this->successResponse([
                'user' => new UserResource($user),
                'token' => $token,
                'token_type' => 'Bearer'
            ], 'Login successful');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Login failed: ' . $e->getMessage());
        }
    }

    /**
     * Logout user
     */
    public function logout(Request $request)
    {
        try {
            $request->user()->currentAccessToken()->delete();

            return $this->successResponse(null, 'Logged out successfully');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Logout failed: ' . $e->getMessage());
        }
    }

    /**
     * Get current user profile
     */
    public function me(Request $request)
    {
        try {
            return $this->successResponse(
                new UserResource($request->user()),
                'User profile retrieved successfully'
            );
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to retrieve user profile: ' . $e->getMessage());
        }
    }

    /**
     * Refresh token
     */
    public function refresh(Request $request)
    {
        try {
            $user = $request->user();
            $user->tokens()->delete(); // Delete old tokens
            $token = $user->createToken('auth_token')->plainTextToken;

            return $this->successResponse([
                'token' => $token,
                'token_type' => 'Bearer'
            ], 'Token refreshed successfully');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Token refresh failed: ' . $e->getMessage());
        }
    }

    /**
     * Forgot password
     */
    public function forgotPassword(Request $request)
    {
        try {
            $request->validate([
                'email' => 'required|email|exists:users,email'
            ]);

            // TODO: Implement password reset logic
            // Send reset email, etc.

            return $this->successResponse(null, 'Password reset link sent to your email');
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e->errors());
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Password reset failed: ' . $e->getMessage());
        }
    }

    /**
     * Reset password
     */
    public function resetPassword(Request $request)
    {
        try {
            $request->validate([
                'token' => 'required',
                'email' => 'required|email',
                'password' => 'required|min:8|confirmed'
            ]);

            // TODO: Implement password reset logic
            // Verify token, update password, etc.

            return $this->successResponse(null, 'Password reset successfully');
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e->errors());
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Password reset failed: ' . $e->getMessage());
        }
    }

    // OAuth methods (to be implemented)
    public function redirectToGoogle()
    {
        return Socialite::driver('google')->stateless()->redirect();
    }

    public function handleGoogleCallback(Request $request)
    {
        try {
            $socialUser = Socialite::driver('google')->stateless()->user();
            $googleId = $socialUser->getId();
            $email = $socialUser->getEmail();
            $name = $socialUser->getName();

            $oauth = OauthConnection::where('provider', 'google')->where('provider_id', $googleId)->first();
            if ($oauth) {
                // OAuth connection found, log in associated user
                $user = $oauth->user;
                Auth::login($user);
            }
            else {
                // No OAuth found, check if user exists by email
                $existingUser = User::where('email', $email)->first();
                if ($existingUser) {
                    $token = PersonalAccessToken::where('tokenable_type', User::class)->where('tokenable_id', $existingUser->id)->latest()->get();
                    if ($token->isNotEmpty()) {
                        $existingUser->tokens()->delete();
                        Auth::login($existingUser);
                        $newToken = $existingUser->createToken('auth_token')->plainTextToken;
                        $oauth = OauthConnection::updateOrCreate([
                            'user_id' => $existingUser->id,
                            'provider' => 'google',
                            'provider_id' => $googleId,
                            'access_token' => Crypt::encryptString($socialUser->token),
                            'refresh_token' =>  $socialUser->refreshToken ?? null,
                            'expires_at' => null,
                            'metadata' => [
                                'email' => $email,
                                'name' => $name,
                                'avatar' => $socialUser->getAvatar(),
                                'user_provider_id' => $googleId,
                            ],
                        ]);
                        // return response()->json([
                        //     'message' => 'Google account linked to your profile successfully!',
                        //     'user' => $existingUser,
                        //     'oauth_connection' => $oauth,
                        //     'token' => $newToken,
                        //     'token_type' => 'Bearer'
                        // ]);
                        $frontendUrl = config('app.frontend_url', 'http://localhost:3000');
                        return redirect()->away(
                            "{$frontendUrl}/auth/callback?token=" . urlencode($newToken) . 
                            "&user_id={$existingUser->id}&success=true&provider=google"
                        );
                    }
                    else
                    {
                        // Email already in use, but not linked to Google
                        $frontendUrl = config('app.frontend_url', 'http://localhost:3000');
                        return redirect()->away(
                            "{$frontendUrl}/auth/callback?error=" . urlencode('This email is already registered but not linked with Google. Please connect Google from your profile settings first.') . "&success=false"
                        );
                    }
                }
                // Create new user
                $user = User::create([
                    'name' => $name,
                    'email' => $email,
                    'email_verified_at' => now(),
                    'role' => 'user',
                    'credits' => 5, // Default credits
                ]);

                Auth::login($user);

                // Save OAuth connection
                $oauth = OauthConnection::create([
                    'user_id' => $user->id,
                    'provider' => 'google',
                    'provider_id' => $googleId,
                    'access_token' => Crypt::encryptString($socialUser->token),
                    'refresh_token' => $socialUser->refreshToken ?? null,
                    'expires_at' => null,
                    'metadata' => [
                        'email' => $email,
                        'name' => $name,
                        'avatar' => $socialUser->getAvatar(),
                        'user_provider_id' => $googleId,
                    ],
                ]);
            }
            
            $user->last_login_at = now();
            $user->save();
            $user->tokens()->delete();
            $token = $user->createToken('auth_token')->plainTextToken;

            // Redirect to frontend with success
            $frontendUrl = config('app.frontend_url', 'http://localhost:3000');
            return redirect()->away(
                "{$frontendUrl}/auth/callback?token=" . urlencode($token) . 
                "&user_id={$user->id}&success=true&provider=google"
            );
            
        } catch (\Exception $e) {
            // Redirect to frontend with error
            $frontendUrl = config('app.frontend_url', 'http://localhost:3000');
            return redirect()->away(
                "{$frontendUrl}/auth/callback?error=" . urlencode($e->getMessage()) . "&success=false"
            );
        }
    }

    public function redirectToFacebook()
    {
        return Socialite::driver('facebook')->stateless()->redirect();
    }

    public function handleFacebookCallback()
    {
        try {
            $socialUser = Socialite::driver('facebook')->stateless()->user();

            $facebookId = $socialUser->getId();
            $email = $socialUser->getEmail();
            $name = $socialUser->getName();
            // Try to find existing OAuth connection by provider_id
            $oauth = OauthConnection::where('provider', 'facebook')->where('provider_id', $facebookId)->first();
            if ($oauth) {
                // Case 3: Match found via provider ID → login user
                $user = $oauth->user;
                Auth::login($user);
            } 
            else {
                if ($email) {
                    // Email exists in Facebook data
                    $existingUser = User::where('email', $email)->first();
                    if ($existingUser) {
                        $token = PersonalAccessToken::where('tokenable_type', User::class)->where('tokenable_id', $existingUser->id)->latest()->get();
                        if ($token->isNotEmpty()) {
                            $existingUser->tokens()->delete();
                            Auth::login($existingUser);
                            $newToken = $existingUser->createToken('auth_token')->plainTextToken;
                            $oauth = OauthConnection::updateOrCreate([
                                'user_id' => $existingUser->id,
                                'provider' => 'facebook',
                                'provider_id' => $facebookId,
                                'access_token' => Crypt::encryptString($socialUser->token),
                                'refresh_token' =>  $socialUser->refreshToken ?? null,
                                'expires_at' => null,
                                'metadata' => [
                                    'email' => $email,
                                    'name' => $name,
                                    'avatar' => $socialUser->getAvatar(),
                                    'user_provider_id' => $facebookId,
                                ],
                            ]);
                            $frontendUrl = config('app.frontend_url', 'http://localhost:3000');
                            return redirect()->away(
                                "{$frontendUrl}/auth/callback?token=" . urlencode($newToken) . 
                                "&user_id={$existingUser->id}&success=true&provider=facebook"
                            );
                        }
                        else{
                            // Case 1: Email already registered, but no FB OAuth → block login
                            $frontendUrl = config('app.frontend_url', 'http://localhost:3000');
                            return redirect()->away(
                                "{$frontendUrl}/auth/callback?error=" . urlencode('This Email is already registered but not linked with Facebook. Please connect Facebook from your profile settings First.') . "&success=false"
                            );
                        }
                    } 
                    else {
                        // Case 2: Email not registered → create user and OAuth
                        $user = User::create([
                            'name' => $name,
                            'email' => $email,
                            'email_verified_at' => now(),
                            'role' => 'user',
                            'credits' => 5, // Default credits
                        ]);

                        Auth::login($user);

                        $oauth = OauthConnection::create([
                            'user_id' => $user->id,
                            'provider' => 'facebook',
                            'provider_id' => $facebookId,
                            'access_token' => Crypt::encryptString($socialUser->token),
                            'refresh_token' =>  $socialUser->refreshToken ?? null,
                            'expires_at' => null,
                            'metadata' => [
                                'email' => $email,
                                'name' => $name,
                                'avatar' => $socialUser->getAvatar(),
                                'user_provider_id' => $facebookId,
                            ],
                        ]);
                    }
                } 
                else {
                    // Case 4: No email + No provider match → create new user
                    $user = User::create([
                        'name' => $name,
                        'email' => null,
                        'email_verified_at' => null,
                        'role' => 'user',
                        'credits' => 5, // Default credits
                    ]);

                    Auth::login($user);

                    $oauth = OauthConnection::create([
                        'user_id' => $user->id,
                        'provider' => 'facebook',
                        'provider_id' => $facebookId,
                        'access_token' => Crypt::encryptString($socialUser->token),
                        'refresh_token' =>  $socialUser->refreshToken ?? null,
                        'expires_at' => null,
                        'metadata' => [
                            'email' => null,
                            'name' => $name,
                            'avatar' => $socialUser->getAvatar(),
                            'user_provider_id' => $facebookId,
                        ],
                    ]);
                }
            }

            // Final steps for all successful logins
            $user->last_login_at = now();
            $user->save();

            $user->tokens()->delete(); // Revoke old tokens
            $token = $user->createToken('auth_token')->plainTextToken;

            // Redirect to frontend with success
            $frontendUrl = config('app.frontend_url', 'http://localhost:3000');
            return redirect()->away(
                "{$frontendUrl}/auth/callback?token=" . urlencode($token) . 
                "&user_id={$user->id}&success=true&provider=facebook"
            );
            
        } catch (\Exception $e) {
            // Redirect to frontend with error
            $frontendUrl = config('app.frontend_url', 'http://localhost:3000');
            return redirect()->away(
                "{$frontendUrl}/auth/callback?error=" . urlencode($e->getMessage()) . "&success=false"
            );
        }
    }

    public function redirectToFacebookAds()
    {
        return Socialite::driver('facebook')->scopes(['email','public_profile','ads_read','business_management','pages_read_engagement'
            ,'pages_manage_ads','pages_show_list',])->stateless()->redirect();
    }

    public function handleFacebookAdsCallback()
    {
        try {
            $socialUser = Socialite::driver('facebook')->stateless()->user();

            $facebookId = $socialUser->getId();
            $email = $socialUser->getEmail();
            $name = $socialUser->getName();
            $accessToken = $socialUser->token;
            $adAccounts = Http::withToken($accessToken)->get('https://graph.facebook.com/v23.0/me/adaccounts')->json()['data'] ?? [];
            $metaAdAccount = $adAccounts[0]['id'] ?? null;
            // Fetch Page ID
            $pages = Http::withToken($accessToken)->get('https://graph.facebook.com/v23.0/me/accounts')->json()['data'] ?? [];
            $pageId = $pages[0]['id'] ?? null;
            $allAdAccountIds = array_column($adAccounts, 'id');
            $allPageIds = array_column($pages, 'id');
            // Try to find existing OAuth connection by provider_id
            $oauth = OauthConnection::where('provider', 'facebook')->where('provider_id', $facebookId)->first();
            if ($oauth) {
                // Case 3: Match found via provider ID → login user
                $user = $oauth->user;
                Auth::login($user);
            } 
            else {
                if ($email) {
                    // Email exists in Facebook data
                    $existingUser = User::where('email', $email)->first();
                    if ($existingUser) {
                        $token = PersonalAccessToken::where('tokenable_type', User::class)->where('tokenable_id', $existingUser->id)->latest()->get();
                        if ($token->isNotEmpty()) {
                            $existingUser->tokens()->delete();
                            Auth::login($existingUser);
                            $newToken = $existingUser->createToken('auth_token')->plainTextToken;
                            $oauth = OauthConnection::updateOrCreate([
                                'user_id' => $existingUser->id,
                                'provider' => 'facebook',
                                'provider_id' => $facebookId,
                                'access_token' => Crypt::encryptString($socialUser->token),
                                'refresh_token' =>  $socialUser->refreshToken ?? null,
                                'expires_at' => null,
                                'metadata' => [
                                    'email' => $email,
                                    'name' => $name,
                                    'avatar' => $socialUser->getAvatar(),
                                    'user_provider_id' => $facebookId,
                                    'meta_ad_account' => $metaAdAccount,
                                    'page_id' => $pageId,
                                    'all_ad_account_ids' => $allAdAccountIds,
                                    'all_page_ids' => $allPageIds,
                                ],
                            ]);
                            $frontendUrl = config('app.frontend_url', 'http://localhost:3000');
                            return redirect()->away(
                                "{$frontendUrl}/auth/callback?token=" . urlencode($newToken) . 
                                "&user_id={$existingUser->id}&success=true&provider=facebook"
                            );
                        }
                        else{
                            // Case 1: Email already registered, but no FB OAuth → block login
                            $frontendUrl = config('app.frontend_url', 'http://localhost:3000');
                            return redirect()->away(
                                "{$frontendUrl}/auth/callback?error=" . urlencode('This Email is already registered but not linked with Facebook. Please connect Facebook from your profile settings First.') . "&success=false"
                            );
                        }
                    } 
                    else {
                        // Case 2: Email not registered → create user and OAuth
                        $user = User::create([
                            'name' => $name,
                            'email' => $email,
                            'email_verified_at' => now(),
                            'role' => 'user',
                            'credits' => 5, // Default credits
                        ]);

                        Auth::login($user);

                        $oauth = OauthConnection::create([
                            'user_id' => $user->id,
                            'provider' => 'facebook',
                            'provider_id' => $facebookId,
                            'access_token' => Crypt::encryptString($socialUser->token),
                            'refresh_token' =>  $socialUser->refreshToken ?? null,
                            'expires_at' => null,
                            'metadata' => [
                                'email' => $email,
                                'name' => $name,
                                'avatar' => $socialUser->getAvatar(),
                                'user_provider_id' => $facebookId,
                                'meta_ad_account' => $metaAdAccount,
                                'page_id' => $pageId,
                                'all_ad_account_ids' => $allAdAccountIds,
                                'all_page_ids' => $allPageIds,
                            ],
                        ]);
                    }
                } 
                else {
                    // Case 4: No email + No provider match → create new user
                    $user = User::create([
                        'name' => $name,
                        'email' => null,
                        'email_verified_at' => null,
                        'role' => 'user',
                        'credits' => 5, // Default credits
                    ]);

                    Auth::login($user);

                    $oauth = OauthConnection::create([
                        'user_id' => $user->id,
                        'provider' => 'facebook',
                        'provider_id' => $facebookId,
                        'access_token' => Crypt::encryptString($socialUser->token),
                        'refresh_token' =>  $socialUser->refreshToken ?? null,
                        'expires_at' => null,
                        'metadata' => [
                            'email' => null,
                            'name' => $name,
                            'avatar' => $socialUser->getAvatar(),
                            'user_provider_id' => $facebookId,
                            'meta_ad_account' => $metaAdAccount,
                            'page_id' => $pageId,
                            'all_ad_account_ids' => $allAdAccountIds,
                            'all_page_ids' => $allPageIds,
                        ],
                    ]);
                }
            }

            // Final steps for all successful logins
            $user->last_login_at = now();
            $user->save();

            $user->tokens()->delete(); // Revoke old tokens
            $token = $user->createToken('auth_token')->plainTextToken;

            // Redirect to frontend with success
            $frontendUrl = config('app.frontend_url', 'http://localhost:3000');
            return redirect()->away(
                "{$frontendUrl}/auth/callback?token=" . urlencode($token) . 
                "&user_id={$user->id}&success=true&provider=facebook"
            );
            
        } catch (\Exception $e) {
            // Redirect to frontend with error
            $frontendUrl = config('app.frontend_url', 'http://localhost:3000');
            return redirect()->away(
                "{$frontendUrl}/auth/callback?error=" . urlencode($e->getMessage()) . "&success=false"
            );
        }
    }


    public function redirectToShopify(Request $request)
    {
        $request->validate([
            'shop' => 'required|string',
            'redirect_to' => 'required|string',
        ]);
        
        $shop = trim($request->shop);
        if (!$shop) {
            return response()->json(['error' => 'Missing shop parameter'], 422);
        }
        $user = auth()->user();
        if (!$user) {
            return response()->json(['error' => 'Invalid user'], 404);
        }
        $clientId = config('services.shopify.key');
        $scopes = 'read_products,write_products,read_orders';
        $redirectUri = route('api.shopify.callback');
        $statePayload = base64_encode(json_encode([
            'user_id' => $user->id,
            'token' => hash_hmac('sha256', $user->id, config('app.key')),
            'redirect_to' => trim($request->redirect_to),
        ]));

        $installUrl = "https://{$shop}/admin/oauth/authorize?" . http_build_query([
            'client_id' => $clientId,
            'scope' => $scopes,
            'redirect_uri' => $redirectUri,
            'state' => $statePayload
        ]);

        return response()->json([
            'install_url' => $installUrl,
        ]);
    }

    public function handleShopifyCallback(Request $request)
    {
        $shop = $request->query('shop');
        $code = $request->query('code');
        $hmac = $request->query('hmac');
        $state = $request->query('state');

        if (!$shop || !$code || !$hmac) {
            return response()->json(['error' => 'Missing required parameters'], 400);
        }
        // Validate HMAC
        $params = $request->query();
        $hmac = $params['hmac'];
        unset($params['hmac'], $params['signature']);
        ksort($params);
        $message = collect($params)->map(function ($value, $key) {
            return $key . '=' . $value;
        })->implode('&');
        $calculatedHmac = hash_hmac('sha256', $message, config('services.shopify.secret'));

        if (!hash_equals($hmac, $calculatedHmac)) {
            return response()->json(['error' => 'Invalid HMAC'], 403);
        }

        $stateData = json_decode(base64_decode($state), true);
        $redirectTo = $stateData['redirect_to'];
        $userId = $stateData['user_id'] ?? null;
        $token = $stateData['token'] ?? null;

         if (!$userId || !hash_equals(hash_hmac('sha256', $userId, config('app.key')), $token)) {
            return response()->json(['error' => 'Invalid or tampered state token'], 403);
        }

        $user = User::find($userId);
        if (!$user) {
            return response()->json(['error' => 'User not found'], 404);
        }
        // Exchange code for access token
        $response = Http::post("https://{$shop}/admin/oauth/access_token", [
            'client_id' => config('services.shopify.key'),
            'client_secret' => config('services.shopify.secret'),
            'code' => $code,
        ]);

        if (!$response->ok()) {
            return response()->json(['error' => 'Failed to get access token'], 500);
        }
        $accessToken = $response['access_token'];
        $scopes = $response['scope'];

        $existingConnection = OauthConnection::where('provider', 'shopify')->where('provider_id', $shop)->first();
    
        OauthConnection::updateOrCreate(
            [
                'user_id' => $user->id,
                'provider' => 'shopify',
                'provider_id' => $shop,
            ],
            [
                'access_token' => Crypt::encryptString($accessToken),
                'refresh_token' => null,
                'expires_at' => null,
                'metadata' => [
                    'scopes' => $scopes,
                    'shop_domain' => $shop,
                ],
            ]
        );
        $user->tokens()->delete();
        $newToken = $user->createToken('auth_token')->plainTextToken;
        return redirect()->away("{$redirectTo}?data=" .  urlencode(json_encode([
            'token'    => $newToken,
            'user_id'  => $user->id,
            'success'  => true,
            'provider' => 'shopify',
            'message'  => 'Shop connected successfully!',
        ])));
    }
} 