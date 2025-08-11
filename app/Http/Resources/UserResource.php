<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {   
        $lastConnected = $this->oauthConnections()->latest('created_at')->first();
        return [
            'id' => $this->id,
            'name' => $this->name,
            'image' => $this->image ? Storage::url($this->image) : null,
            'email' => $this->email,
            'email_verified_at' => $this->email_verified_at,
            // 'role' => $this->role,
            'role' => $this->getRoleNames(),
            'language' => $this->default_language,
            'shopify_connected'  => $this->oauthConnections()->where('provider', 'shopify')->exists(),
            'google_connected'   => $this->oauthConnections()->where('provider', 'google')->exists(),
            'facebook_connected' => $this->oauthConnections()->where('provider', 'facebook')->exists(),
            'meta_connected'     => $this->oauthConnections()->where('provider', 'meta_ad')->exists(),
            // 'last_connected' => $lastConnected?->created_at,
            'credits' => $this->credits, 
            'trial_used' => $this->trial_used,
            'last_login_at' => $this->last_login_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
} 