<?php

namespace Database\Factories;

use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Tag>
 */
class TagFactory extends Factory
{
    protected $model = Tag::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            // Sufixo numérico: o nome é único por utilizador
            'name' => ucfirst(fake()->word()).' '.fake()->unique()->numberBetween(1, 99999),
            'color' => fake()->randomElement(Tag::COLORS),
        ];
    }
}
