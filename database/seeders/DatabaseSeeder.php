<?php

namespace Database\Seeders;

use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Cria a conta de demonstração e as suas tarefas de exemplo.
     */
    public function run(): void
    {
        // Conta de demonstração (palavra-passe "password"); não é recriada se já existir
        $user = User::where('email', 'demo@example.com')->first()
            ?? User::factory()->create([
                'name' => 'Demo',
                'email' => 'demo@example.com',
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
