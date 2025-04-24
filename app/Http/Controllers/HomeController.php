<?php

namespace App\Http\Controllers;

use App\Models\Task;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class HomeController extends Controller
{
    public function index()
    {
        // Obter a data actual no formato YYYY-MM-DD
        $today = now()->toDateString();
        $userId = Auth::id();

        // Tarefas marcadas para hoje, do utilizador autenticado
        $todayTasks = Task::where('user_id', Auth::id())
            ->whereDate('due_date', $today)
            ->withCount('files') // Conta o número de ficheiros associados a cada tarefa
            ->get();

        // Tarefas de datas anteriores, ainda por concluir
        $uncompletedPastTasks = Task::where('user_id', Auth::id())
            ->whereDate('due_date', '<', $today)
            ->withCount('files') // Conta o número de ficheiros associados a cada tarefa
            ->where('completed', false)
            ->get();

        // Tarefas agendadas para datas futuras
        $futureTasks = Task::where('user_id', Auth::id())
            ->whereDate('due_date', '>', $today)
            ->withCount('files') // Conta o número de ficheiros associados a cada tarefa
            ->get();

        // Início e fim da semana atual
        $startOfWeek = now()->startOfWeek();
        $endOfWeek = now()->endOfWeek();

        // Inicializa os dias da semana com 0
        $weekDays = collect();
        for ($date = $startOfWeek->copy(); $date->lte($endOfWeek); $date->addDay()) {
            $weekDays->put($date->toDateString(), [
                'date' => $date->toDateString(),
                'high' => 0,
                'medium' => 0,
                'low' => 0,
            ]);
        }

        // Busca as tarefas da semana agrupadas por data e prioridade
        $tasksGrouped = Task::select(
            DB::raw('DATE(due_date) as date'),
            DB::raw('priority'),
            DB::raw('count(*) as total')
        )
            ->where('user_id', $userId)
            ->whereNotNull('due_date')
            ->whereBetween('due_date', [$startOfWeek, $endOfWeek])
            ->groupBy('date', 'priority')
            ->get();

        // Atualiza os dias com os totais reais
        foreach ($tasksGrouped as $task) {
            if ($weekDays->has($task->date)) {
                $day = $weekDays->get($task->date);
                $day[$task->priority] = $task->total;
                $weekDays->put($task->date, $day);
            }
        }

        // Recolhe os dados prontos para o chart
        $chartData = $weekDays->values();

        // Renderiza a view "Dashboard" com as listas de tarefas organizadas
        return Inertia::render('Dashboard', [
            'todayTasks' => $todayTasks,
            'uncompletedPastTasks' => $uncompletedPastTasks,
            'futureTasks' => $futureTasks,
            'chartData' => $chartData,
        ]);
    }
}
