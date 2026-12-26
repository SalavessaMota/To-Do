<?php

namespace Database\Seeders;

use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $user = User::where('email', 'nunosalavessa@hotmail.com')->first()
            ?? User::factory()->create([
                'name' => 'Nuno',
                'email' => 'nunosalavessa@hotmail.com',
            ]);

        // Tarefas de exemplo, só na primeira vez
        if ($user->tasks()->exists()) {
            return;
        }

        $tasks = Task::factory()->for($user);
        $today = $user->today();

        $tasks->today($today)->count(3)->create();
        $tasks->today($today)->allDay()->completed()->create();
        $tasks->overdue($today)->count(2)->create();
        $tasks->future($today)->count(4)->create();
        $tasks->withoutDate()->create();
    }
}
