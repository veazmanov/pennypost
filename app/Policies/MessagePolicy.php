<?php

namespace App\Policies;

use App\Models\Message;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class MessagePolicy
{
    // Do not reveal whether someone else's private letter exists.
    public function view(User $user, Message $message): Response
    {
        if ($message->journal_date !== null) {
            return $user->can('journal') && $user->journalEntries()->whereKey($message)->exists()
                ? Response::allow()
                : Response::denyAsNotFound();
        }

        if ($message->is_draft) {
            return $this->update($user, $message);
        }

        return Message::visibleTo($user)->whereKey($message)->exists()
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function download(User $user, Message $message): Response
    {
        return $this->view($user, $message);
    }

    public function update(User $user, Message $message): Response
    {
        return $message->is_draft && $message->sender_id === $user->id && $message->journal_date === null
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function delete(User $user, Message $message): Response
    {
        return $this->update($user, $message);
    }
}
