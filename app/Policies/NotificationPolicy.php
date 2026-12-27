<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;

class NotificationPolicy
{
    /**
     * 所有者による通知の既読処理を認可する。
     */
    public function read(
        User $user,
        DatabaseNotification $notification
    ): bool {
        return $notification->notifiable_type === $user->getMorphClass()
            && $notification->notifiable_id === $user->id;
    }
}
