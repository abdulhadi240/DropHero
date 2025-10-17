<?php

namespace App\Policies;

use App\Models\OauthConnection;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class OauthConnectionPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->can('manage-oauth-connection');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, OauthConnection $oauthConnection): bool
    {
        return $user->can('manage-oauth-connection');
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
       return $user->can('manage-oauth-connection');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, OauthConnection $oauthConnection): bool
    {
       return $user->can('manage-oauth-connection');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, OauthConnection $oauthConnection): bool
    {
        return $user->can('manage-oauth-connection');
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, OauthConnection $oauthConnection): bool
    {
        return $user->hasRole(['Admin', 'Super Admin']);
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, OauthConnection $oauthConnection): bool
    {
        return false;
    }
}
