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
        ]);

        $user->name = $validated['name'];
        $user->default_language = $validated['default_language'];

        if ($request->hasFile('image')) {
            // Remove old image if it exists
            if (!empty($user->image)) {
                Storage::disk('public')->delete($user->image);
            }
            // Store new image
            $path = $request->file('image')->store('user_images', 'public');
            $user->image = $path;
        }

        $user->save();

        return $this->successResponse([
            'user' => new UserResource($user),  
        ],'User Details Updated Successfully', 200);
    }

    public function fetchShopifyAccounts(Request $request)
    {
        $user = $request->user();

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
}
