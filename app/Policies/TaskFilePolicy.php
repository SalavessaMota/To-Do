<?php

namespace App\Policies;

use App\Models\TaskFile;
use App\Models\User;

class TaskFilePolicy
{
    public function view(User $user, TaskFile $file): bool
    {
        return $this->owns($user, $file);
    }

    public function delete(User $user, TaskFile $file): bool
    {
        return $this->owns($user, $file);
    }

    private function owns(User $user, TaskFile $file): bool
    {
        return $file->task !== null && (int) $file->task->user_id === (int) $user->id;
    }
}
