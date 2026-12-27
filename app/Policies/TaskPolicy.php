<?php

namespace App\Policies;

use App\Models\Task;
use App\Models\User;

/**
 * Só o dono pode ver, alterar, eliminar ou recuperar uma tarefa.
 */
class TaskPolicy
{
    public function view(User $user, Task $task): bool
    {
        return $this->owns($user, $task);
    }

    public function update(User $user, Task $task): bool
    {
        return $this->owns($user, $task);
    }

    public function delete(User $user, Task $task): bool
    {
        return $this->owns($user, $task);
    }

    public function restore(User $user, Task $task): bool
    {
        return $this->owns($user, $task);
    }

    private function owns(User $user, Task $task): bool
    {
        return (int) $task->user_id === (int) $user->id;
    }
}
