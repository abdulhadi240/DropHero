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
        $connections = $this->oauthConnections()->orderBy('created_at', 'asc')->get()->groupBy('provider')
                            ->map(fn ($group) => $group->first());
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
            'shopify_connection_id'=> $connections['shopify']->id ?? null,
            'google_connected'   => $this->oauthConnections()->where('provider', 'google')->exists(),
            'google_connection_id' => $connections['google']->id ?? null,
            'facebook_connected' => $this->oauthConnections()->where('provider', 'facebook')->exists(),
             'facebook_connection_id'=> $connections['facebook']->id ?? null,
            'meta_connected'     => $this->oauthConnections()->where('provider', 'meta_ad')->exists(),
            'meta_connection_id'   => $connections['meta_ad']->id ?? null,
            // 'last_connected' => $lastConnected?->created_at,
            'credits' => $this->credits,
            'drop_expiry_date' => $this->drop_expiry_date,
            // 'one_time_plan' => $this->one_time_plan,
            'last_login_at' => $this->last_login_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
} 