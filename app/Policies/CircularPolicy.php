<?php

namespace App\Policies;

use App\Models\Circular;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class CircularPolicy
{
    // Do not reveal to anyone else that a circular exists.
    public function view(User $user, Circular $circular): Response
    {
        return $circular->members()->whereKey($user->id)->exists()
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
