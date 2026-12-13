<?php

namespace App\Modules\CallTranscript\Services;

use App\Modules\Auth\Models\User;

class CallOwnerGate
{
    /**
     * The owner is one account id, never an email: registration is public, so anyone could sign up
     * with the owner's email first. Nobody is the owner while OWNER_USER_ID is empty.
     */
    public function isOwner(User $user): bool
    {
        $ownerId = trim((string) config('calls.owner_user_id'));

        return $ownerId !== '' && $ownerId === (string) $user->getKey();
    }
}
