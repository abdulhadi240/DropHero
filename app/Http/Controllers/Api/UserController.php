<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use App\Models\User;
use App\Http\Resources\UserResource;
use App\Models\OauthConnection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\URL;

class UserController extends BaseController
{
    public function updateDetails(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'default_language' => 'required|string|max:10',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp,jfif|max:2048',
            'password' => 'nullable|string|min:8|confirmed',
        ]);

        $user->name = $validated['name'];
        $user->default_language = $validated['default_language'];

        if ($request->hasFile('image')) {

            // Log file received
            // \Log::info('User updating profile image', [
            //     'user_id' => $user->id,
            //     'original_filename' => $request->file('image')->getClientOriginalName(),
            //     'mime_type' => $request->file('image')->getMimeType(),
            // ]);
            // Remove old image if it exists
            if (!empty($user->image)) {
                Storage::disk('public')->delete($user->image);
            }
            // Store new image
            $path = $request->file('image')->store('user_images', 'public');
            $user->image = $path;

            // \Log::info('New image uploaded', [
            //     'user_id' => $user->id,
            //     'stored_path' => $path,
            //     'public_url' => asset('storage/'.$path),
            //     'disk_root' => Storage::disk('public')->path(''),
            // ]);
        }

        // Handle password update (only if provided)
        if (!empty($validated['password'])) {
            $user->password = bcrypt($validated['password']);
        }

        $user->save();

        return $this->successResponse([
            'user' => new UserResource($user),  
        ],'User Details Updated Successfully', 200);
    }

    public function fetchShopifyAccounts(Request $request)
    {
        // $user = $request->user();
        $user = auth()->user(); 

        // Fetch Shopify connections for this user
        $stores = OAuthConnection::where('user_id', $user->id)->where('provider', 'shopify')->paginate(15);

        if ($stores->isEmpty()) {
            return response()->json([
                'message' => 'No Shopify stores connected yet.'
            ], 404);
        }

        return $this->successResponse([
            'stores' => $stores,  
        ],'User Shopify Stores Fetched Successfully', 200);
    }

    public function fetchMetaPages(Request $request)
    {
        $user = $request->user();

        // Prefer meta_ad token, fallback to facebook token
        $facebookToken = OAuthConnection::where('user_id', $user->id)->whereIn('provider', ['meta_ad', 'facebook'])
            ->orderByRaw("FIELD(provider, 'meta_ad', 'facebook')") // prefer meta_ad
            ->value('access_token');

        if (!$facebookToken) {
            return response()->json([
                'error' => 'Meta Account Not Connected.'
            ], 400);
        }

        try {
            // STEP 1: Fetch Ad Accounts
            $accountsResponse = Http::get('https://graph.facebook.com/v23.0/me/adaccounts', [
                'fields' => 'id,account_id,name,business',
                'access_token' => $facebookToken,
            ]);

            if ($accountsResponse->failed()) {
                return response()->json([
                    'error' => 'Failed to fetch Ad Accounts.',
                    'details' => $accountsResponse->json()
                ], 500);
            }

            $adAccounts = $accountsResponse->json()['data'] ?? [];

            // STEP 2: Fetch Pages
            $pagesResponse = Http::get('https://graph.facebook.com/v23.0/me/accounts', [
                'fields' => 'id,name,business',
                'access_token' => $facebookToken,
            ]);

            if ($pagesResponse->failed()) {
                return response()->json([
                    'error' => 'Failed to fetch Facebook Pages.',
                    'details' => $pagesResponse->json()
                ], 500);
            }

            $pages = $pagesResponse->json()['data'] ?? [];

            // STEP 3: Group pages by business (if they belong to a business)
            $businessPages = [];
            $personalPages = [];

            foreach ($pages as $page) {
                // Business pages (linked to a business)
                if (isset($page['business']['id'])) {
                    $businessPages[$page['business']['id']][] = [
                        'id' => $page['id'],
                        'name' => $page['name'],
                    ];
                } else {
                    // Personal page
                    $personalPages[] = [
                        'id' => $page['id'],
                        'name' => $page['name'],
                    ];
                }
            }

            // STEP 4: Attach pages to each ad account
            $structuredAccounts = [];

            foreach ($adAccounts as $acc) {
                $businessId = $acc['business']['id'] ?? null;

                $pagesForAccount = $businessId && isset($businessPages[$businessId])
                    ? $businessPages[$businessId]
                    : ($businessId ? [] : $personalPages);

                // === FETCH PIXELS HERE ===
                $pixelResponse1 = Http::withToken($facebookToken)
                    ->get("https://graph.facebook.com/v23.0/{$acc['id']}/adspixels?fields=id,name")->json();

                $adPixels = $pixelResponse1['data'] ?? [];

                $pixelResponse2 = [];
                $businessPixels = [];

                if ($businessId) {
                    $pixelResponse2 = Http::withToken($facebookToken)
                        ->get("https://graph.facebook.com/v23.0/{$businessId}/adspixels?fields=id,name")->json();

                    $businessPixels = $pixelResponse2['data'] ?? [];
                }

                // REMOVE duplicates
                $finalPixels = collect($adPixels)->merge($businessPixels)->unique('id')->values()->toArray();

                // Only include accounts that have pages
                if (!empty($pagesForAccount)) {
                    $structuredAccounts[] = [
                        'account_id' => $acc['account_id'],
                        'account_name' => $acc['name'],
                        'pages' => $pagesForAccount,
                        'pixels'       => $finalPixels
                    ];
                }
            }

            // STEP 5: Add fallback if user has only personal pages and no ad accounts
            if (empty($structuredAccounts) && !empty($personalPages)) {
                $structuredAccounts[] = [
                    'account_id' => 'personal',
                    'account_name' => 'Personal Account',
                    'pages' => $personalPages,
                    'pixels'       => $finalPixels
                ];
            }

            return $this->successResponse($structuredAccounts, 'User Meta Pages, Pixels and Ad Accounts fetched successfully', 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something Went Wrong.',
                'message' => $e->getMessage()
            ], 500);
        }
    }
}
