<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Models\UserDrop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use App\Models\OauthConnection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Sanctum\PersonalAccessToken;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Storage;
use Session;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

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
                'drop_expiry_date' => Carbon::now()->addDays(90),
            ]);
            $user->assignRole('User');
             // Record initial credits in UserDrop table
            UserDrop::create([
                'user_id' => $user->id,
                'transaction_id' => null,
                'transaction_type' => 'credit',
                'amount' => 5,
                'drops_balance' => 5,
                'remark' => 'Free Credits'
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

            // Log start
            Log::info('Forgot password request received', [
                'email' => $request->email,
                'ip' => $request->ip(),
                'agent' => $request->userAgent()
            ]);

            if (
                empty(config('mail.mailers.smtp.username')) ||
                empty(config('mail.mailers.smtp.password')) ||
                empty(config('mail.from.address'))
            ) {
                return $this->serverErrorResponse(
                    'Password reset failed: Please contact support.'
                );
            }
            $validated = $request->validate([
                'email' => 'required|email|exists:users,email'
            ]);

            $email = $validated['email'];
            $key = 'password-reset:' . Str::lower($email);
            $maxAttempts = 3;
            $decayMinutes = 60;

            if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
                $seconds = RateLimiter::availableIn($key);
                return $this->validationErrorResponse([
                    'email' => ["Too many reset attempts. Try again in {$seconds} seconds."],
                    'seconds' => "{$seconds}"
                ]);
            }

            RateLimiter::hit($key, $decayMinutes * 60);

            $status = Password::sendResetLink($request->only('email'));

            // Log status from Laravel
            Log::info('Password::sendResetLink result', [
                'email' => $email,
                'status' => $status
            ]);

            if ($status === Password::RESET_LINK_SENT) {
                return $this->successResponse(null, 'Password Reset Link Sent To Your Email');
            }
            return $this->validationErrorResponse([
                'email' => [__($status)]
            ]);
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e->errors());
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Password reset failed: ' . $e->getMessage());
        }
    }
    
    public function redirectToFrontend(Request $request)
    {
        $frontendUrl = config('app.frontend_url', 'http://localhost:3000');
        $token = urlencode($request->query('token'));
        $email = urlencode($request->query('email'));

        Log::info('Redirecting to frontend reset screen', [
            'token_received_from_laravel' => $token,
            'email' => $email,
            'redirect_url' => "{$frontendUrl}/reset-password?token={$token}&email={$email}"
        ]);
        return redirect()->away("{$frontendUrl}/reset-password?token={$token}&email={$email}");
    }

    /**
     * Reset password
     */
    public function resetPassword(Request $request)
    {
        try {

            Log::info('Password reset attempt', [
                'email' => $request->email,
                'token_sent_from_frontend' => $request->token
            ]);

            $request->validate([
                'token' => 'required',
                'email' => 'required|email|exists:users,email',
                'password' => 'required|min:8|confirmed'
            ]);

            $status = Password::reset(
                $request->only('email', 'password', 'password_confirmation', 'token'),
                function ($user, $password) {
                    $user->forceFill([
                        'password' => Hash::make($password),
                    ])->save();
                }
            );
            RateLimiter::clear('password-reset:' . Str::lower($request->email));

            Log::info('Password reset process result', [
                'email' => $request->email,
                'status' => $status
            ]);
            return $status === Password::PASSWORD_RESET
                ? $this->successResponse(null, 'Password Has Been Reset Successfully.')
                : $this->serverErrorResponse('Invalid Token or Email');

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
                        // $existingUser->tokens()->delete();
                        Auth::login($existingUser);
                        $newToken = $existingUser->createToken('auth_token')->plainTextToken;
                        $oauth = OauthConnection::updateOrCreate([
                            'user_id' => $existingUser->id,
                            'provider' => 'google',
                            'provider_id' => $googleId,
                            'access_token' => $socialUser->token,
                            'refresh_token' =>  $socialUser->refreshToken ?? null,
                            'expires_at' => null,
                            'metadata' => [
                                'email' => $email,
                                'name' => $name,
                                'avatar' => $socialUser->getAvatar(),
                                'user_provider_id' => $googleId,
                            ],
                        ]);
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
                    'drop_expiry_date' => Carbon::now()->addDays(90),
                ]);
                $user->assignRole('User');
                // Record initial credits in UserDrop table
                UserDrop::create([
                    'user_id' => $user->id,
                    'transaction_id' => null,
                    'transaction_type' => 'credit',
                    'amount' => 5,
                    'drops_balance' => 5,
                    'remark' => 'Free Credits'
                ]);
                Auth::login($user);

                // Save OAuth connection
                $oauth = OauthConnection::create([
                    'user_id' => $user->id,
                    'provider' => 'google',
                    'provider_id' => $googleId,
                    'access_token' => $socialUser->token,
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
            // $user->tokens()->delete();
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
        return Socialite::driver('facebook')->stateless()->scopes(['email','public_profile','ads_read','business_management','pages_read_engagement','pages_manage_ads','pages_show_list',
        ])->redirect();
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
                            // $existingUser->tokens()->delete();
                            Auth::login($existingUser);
                            $newToken = $existingUser->createToken('auth_token')->plainTextToken;
                            $oauth = OauthConnection::updateOrCreate([
                                'user_id' => $existingUser->id,
                                'provider' => 'facebook',
                                'provider_id' => $facebookId,
                                'access_token' => $socialUser->token,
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
                            'drop_expiry_date' => Carbon::now()->addDays(90),
                        ]);
                        $user->assignRole('User');
                        // Record initial credits in UserDrop table
                        UserDrop::create([
                            'user_id' => $user->id,
                            'transaction_id' => null,
                            'transaction_type' => 'credit',
                            'amount' => 5,
                            'drops_balance' => 5,
                            'remark' => 'Free Credits'
                        ]);
                        Auth::login($user);

                        $oauth = OauthConnection::create([
                            'user_id' => $user->id,
                            'provider' => 'facebook',
                            'provider_id' => $facebookId,
                            'access_token' => $socialUser->token,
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
                        'drop_expiry_date' => Carbon::now()->addDays(90),
                    ]);
                    $user->assignRole('User');
                    // Record initial credits in UserDrop table
                    UserDrop::create([
                        'user_id' => $user->id,
                        'transaction_id' => null,
                        'transaction_type' => 'credit',
                        'amount' => 5,
                        'drops_balance' => 5,
                        'remark' => 'Free Credits'
                    ]);
                    Auth::login($user);

                    $oauth = OauthConnection::create([
                        'user_id' => $user->id,
                        'provider' => 'facebook',
                        'provider_id' => $facebookId,
                        'access_token' => $socialUser->token,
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

            // $user->tokens()->delete(); 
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

    public function redirectToFacebookAds(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['error' => 'Invalid user'], 404);
        }

        $statePayload = base64_encode(json_encode([
            'user_id' => $user->id,
        ]));

        $callbackUrl = config('services.facebook.ads_redirect_uri', route('meta.ads.callback'));

        $facebookDriver = Socialite::driver('facebook')->stateless()->scopes(['email','public_profile','ads_read','business_management',
        'pages_read_engagement','pages_manage_ads','pages_show_list','ads_management']);

        // Facebook OAuth base URL with your redirect URI
        $baseAuthUrl = 'https://www.facebook.com/v23.0/dialog/oauth';

        // Build initial URL with redirect_uri and scopes
        $queryParams = [
            'client_id' => config('services.facebook.client_id'),
            'redirect_uri' => $callbackUrl,
            'response_type' => 'code',
            'scope' => implode(',', [
                'email',
                'public_profile',
                'ads_read',
                'ads_management',
                'business_management',
                'pages_read_engagement',
                'pages_manage_ads',
                'pages_show_list'
            ]),
            'state' => $statePayload,
        ];

        $oauthUrl = $baseAuthUrl . '?' . http_build_query($queryParams);

        return response()->json([
            'install_url' => $oauthUrl,
        ]);
    }


    public function handleFacebookAdsCallback(Request $request)
    {
        try 
        {
            // STEP 1: Validate OAuth state and user
            $state = $request->input('state');
            $decodedState = json_decode(base64_decode($state), true);

            if (!$decodedState || !isset($decodedState['user_id'])) {
                throw new \Exception('Invalid OAuth state parameter.');
            }

            $userId = $decodedState['user_id'];
            $user = User::findOrFail($userId);

            $callbackUrl = config('services.facebook.ads_redirect_uri', route('meta.ads.callback'));

            // STEP 2: Retrieve Facebook user data
            $socialUser = Socialite::driver('facebook')->stateless()->redirectUrl($callbackUrl)->user();
            $facebookId = $socialUser->getId();
            $email = $socialUser->getEmail();
            $name = $socialUser->getName();
            $accessToken = $socialUser->token;

            // STEP 3: Fetch all Ad Accounts (personal + business)
            $adAccountsResponse = Http::withToken($accessToken)
                ->get('https://graph.facebook.com/v23.0/me/adaccounts?fields=id,account_id,name,account_status,business')->json();
            $adAccounts = $adAccountsResponse['data'] ?? [];
            $adAccountsMap = collect($adAccounts)->keyBy('id')->toArray();

            // \Log::info('Meta ad account Response', [
            //     'user_id' => $user->id,
            //     'ad account response' => $adAccountsResponse
            // ]);

            // STEP 4: Fetch all Pages linked to user
            $pagesResponse = Http::withToken($accessToken)
                ->get('https://graph.facebook.com/v23.0/me/accounts?fields=id,name,category,access_token')->json();
            $pages = $pagesResponse['data'] ?? [];
            // Encode access_token for security before saving
            foreach ($pages as &$pg) {
                if (isset($pg['access_token'])) {
                    $pg['access_token'] = Crypt::encryptString($pg['access_token']);
                }
            }
            unset($pg); // break reference
            $pagesMap = collect($pages)->keyBy('id')->toArray();

            // \Log::info('Meta pages Response', [
            //     'user_id' => $user->id,
            //     'pages response' => $pagesResponse
            // ]);

            // STEP 5: Fetch all Businesses with owned Ad Accounts &  + Pixles
            $accountsWithPages = [];

            $businessesResponse = Http::withToken($accessToken)
                ->get('https://graph.facebook.com/v23.0/me/businesses?fields=id,name,owned_ad_accounts{id,account_id,name},owned_pages{id,name}')
                ->json();

            foreach ($businessesResponse['data'] ?? [] as $business) {

                $businessAdAccounts = []; // initialize

                foreach (($business['owned_ad_accounts']['data'] ?? []) as $acc) {

                    // Merge with full account details if available
                    $fullAccount = $adAccountsMap[$acc['id']] ?? $acc;

                    // Ensure ID is in act_ format
                    $accountId = $fullAccount['id'];
                    $businessPixels = [];
                    // 1 Fetch pixels assigned directly to ad account
                    $pixelsResponse = Http::withToken($accessToken)
                        ->get("https://graph.facebook.com/v23.0/{$accountId}/adspixels?fields=id,name&limit=25")
                        ->json();

                    $pixels = $pixelsResponse['data'] ?? [];

                     \Log::info('Pixel lookup result(ad account)', [
                        'user_id' => $user->id,
                        'business_id' => $business['id'],
                        'ad_account' => $accountId,
                        'pixels' => $pixels,
                        'pixelsResponse' => $pixelsResponse,
                    ]);

                    // 2️ If no pixels → fetch pixels owned at business level
                    // if (empty($pixels)) {
                        $businessPixelsResponse = Http::withToken($accessToken)
                            ->get("https://graph.facebook.com/v23.0/{$business['id']}/adspixels?fields=id,name&limit=25")
                            ->json();

                        $businessPixels = $businessPixelsResponse['data'] ?? [];
                        \Log::info('Pixel lookup result(bussiness)', [
                            'user_id' => $user->id,
                            'business_id' => $business['id'],
                            'ad_account' => $accountId,
                            'pixels' => $businessPixels,
                            'bPixleResponse' => $businessPixelsResponse,
                        ]);
                    // }

                    $accountPixels = collect($pixels)->merge($businessPixels)->unique('id')->values()->toArray();
                    
                    \Log::info("Pixels Total: " . json_encode($accountPixels));

                    $businessAdAccounts[] = [
                        'id'        => $accountId,
                        'name'      => $fullAccount['name'] ?? null,
                        'account_id'=> $fullAccount['account_id'] ?? null,
                        'pixels'    => $accountPixels
                    ];
                }

                // Collect business pages
                $businessPages = [];
                foreach (($business['owned_pages']['data'] ?? []) as $pg) {
                    $businessPages[] = $pagesMap[$pg['id']] ?? $pg;
                }

                $accountsWithPages[] = [
                    'business_id'   => $business['id'],
                    'business_name' => $business['name'],
                    'ad_accounts'   => $businessAdAccounts,
                    'pages'         => $businessPages,
                ];
            }


            // \Log::info('Businesses with Ad Accounts and Pages', [
            //     'user_id' => $user->id,
            //     'businesses' => $accountsWithPages,
            // ]);

            
            // STEP 6: Prepare Personal Accounts (ad accounts without a business)
            $personalAdAccounts = array_values(array_filter($adAccounts, function ($acc) {
                return !isset($acc['business']['id']); // only personal (not linked to business)
            }));

            // Filter personal pages (exclude pages that belong to a business)
            $businessPageIds = collect($accountsWithPages)
                ->flatMap(fn($b) => collect($b['pages'])->pluck('id'))
                ->unique()
                ->toArray();

            $personalPages = array_values(array_filter($pages, function ($pg) use ($businessPageIds) {
                return !in_array($pg['id'], $businessPageIds);
            }));

            $personalAccount = [
                'ad_accounts' => $personalAdAccounts,
                'pages' => $personalPages,
            ];

            // STEP 7: Build metadata structure
            $metaData = [
                'email' => $email,
                'name' => $name,
                'avatar' => $socialUser->getAvatar(),
                'user_provider_id' => $facebookId,
                'personal_account' => $personalAccount,    
                'businesses' => $accountsWithPages,
            ];

            OauthConnection::updateOrCreate(
                [
                    'provider' => 'meta_ad',
                    'provider_id' => $facebookId,
                    'user_id' => $user->id
                ],
                [
                    'access_token' => $accessToken,
                    'refresh_token' => $socialUser->refreshToken ?? null,
                    'expires_at' => null,
                    'metadata' => $metaData,
                ]
            );

            // $user->tokens()->delete(); // Revoke old tokens
            // $token = $user->createToken('auth_token')->plainTextToken;
            $frontendUrl = config('app.frontend_url', 'http://localhost:3000');
            return redirect()->away(
                "{$frontendUrl}/dashboard/settings/connected-accounts/facebook-callback?success=true&provider=meta_ads"
            );
                
        } catch (\Exception $e) {
            // Redirect to frontend with error
            \Log::error('Validation failed: ' . $e->getMessage());
            $frontendUrl = config('app.frontend_url', 'http://localhost:3000');
            return redirect()->away(
                "{$frontendUrl}/dashboard/settings/connected-accounts/facebook-callback?error=" . urlencode($e->getMessage()) . "&success=false"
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
        $user = $request->user(); 
        if (!$user) {
            return response()->json(['error' => 'Invalid user'], 404);
        }
        $clientId = config('services.shopify.key');
        $scopes = 'read_products,write_products,read_orders';
        $redirectUri = config('services.shopify.redirect_uri');
        $statePayload = base64_encode(json_encode([
            'user_id' => $user->id,
            'token' => hash_hmac('sha256', $user->id, config('services.shopify.secret')),
            'redirect_to' => trim($request->redirect_to),
        ]));

        $installUrl = "https://{$shop}/admin/oauth/authorize?" . http_build_query([
            'client_id' => $clientId,
            'scope' => $scopes,
            'redirect_uri' => $redirectUri,
            'state' => $statePayload,
            'grant_options[]' => 'per-user' 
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

         if (!$userId || !hash_equals(hash_hmac('sha256', $userId, config('services.shopify.secret')), $token)) {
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
        // \Log::info('response shopify', ['response' => $response]);
        $accessToken = $response['access_token'];
        $scopes = $response['scope'];
        $shopifyUser = $response['associated_user'] ?? null; 

        $existingConnection = OauthConnection::where('provider', 'shopify')->where('provider_id', $shop)->first();
    
        OauthConnection::updateOrCreate(
            [
                'user_id' => $user->id,
                'provider' => 'shopify',
                'provider_id' => $shop,
            ],
            [
                'access_token' => $accessToken,
                'refresh_token' => null,
                'expires_at' => null,
                'metadata' => [
                    'scopes' => $scopes,
                    'shop_domain' => $shop,
                    'shopify_user' => $shopifyUser
                ],
            ]
        );
        
        // Clean the redirectTo URL to remove any problematic characters
        $cleanRedirectTo = rtrim(trim($redirectTo), '\'"}/`');

        // Prepare the query data
        $data = [
            'user_id'  => $user->id,
            'success'  => true,
            'provider' => 'shopify',
            'message'  => 'Shop Connected Successfully!',
            'shop' => $shop,
        ];

        // Build the full redirect URL
        $finalRedirectUrl = $cleanRedirectTo . '?data=' . urlencode(json_encode($data));

        // \Log::info('Redirecting to Shopify connection callback URL:', [
        //     'url' => $finalRedirectUrl
        // ]);
        return redirect()->away($finalRedirectUrl);
    }

    public function destroyConnection(Request $request, $id)
    {
        $user = $request->user();

        $connection = OauthConnection::where('id', $id)->where('user_id', $user->id)->first();

        if (! $connection) {
            return response()->json([
                'error' => 'Connection not found or not authorized.'
            ], 404);
        }

        $connection->delete();

        return $this->successResponse([
            'user' => new UserResource($user),
        ], 'Connection Removed Successfully', 200);
    }

} 