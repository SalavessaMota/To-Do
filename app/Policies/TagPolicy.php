<?php

namespace App\Policies;

use App\Models\Tag;
use App\Models\User;

/**
 * Só o dono pode alterar ou apagar uma etiqueta.
 */
class TagPolicy
{
    public function update(User $user, Tag $tag): bool
    {
        return $this->owns($user, $tag);
    }

    public function delete(User $user, Tag $tag): bool
    {
        return $this->owns($user, $tag);
    }

    private function owns(User $user, Tag $tag): bool
    {
        return (int) $tag->user_id === (int) $user->id;
    }
}
