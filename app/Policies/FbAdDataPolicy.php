<?php

namespace App\Policies;

use App\Models\FbAdData;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class FbAdDataPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->can('manage-fb-ad-data');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, FbAdData $fbAdData): bool
    {
        return $user->can('manage-fb-ad-data');
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->can('manage-fb-ad-data');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, FbAdData $fbAdData): bool
    {
        return $user->can('manage-fb-ad-data');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, FbAdData $fbAdData): bool
    {
        return $user->can('manage-fb-ad-data');
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, FbAdData $fbAdData): bool
    {
        return $user->hasRole(['Admin', 'Super Admin']);
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, FbAdData $fbAdData): bool
    {
        return false;
    }
}
