<?php

namespace App\Modules\CallTranscript\Services;

use App\Modules\Auth\Models\User;

class CallOwnerGate
{
    /**
     * Nobody is the owner while OWNER_EMAIL is empty.
     */
    public function isOwner(User $user): bool
    {
        $ownerEmail = trim((string) config('calls.owner_email'));

        return $ownerEmail !== '' && strcasecmp($ownerEmail, (string) $user->email) === 0;
    }
}
