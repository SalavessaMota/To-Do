<?php

namespace App\Http\Controllers;

use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Página inicial: tarefas atrasadas, de hoje e futuras, e o gráfico da semana por prioridade.
 */
class HomeController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $now = $user->localNow();
        $today = $now->toDateString();

        // Semana atual, de segunda a domingo, no fuso horário do utilizador
        $weekStart = $now->startOfWeek(CarbonInterface::MONDAY);
        $weekEnd = $weekStart->addDays(6);

        $chart = [];
        for ($day = $weekStart; $day->lte($weekEnd); $day = $day->addDay()) {
            $chart[$day->toDateString()] = [
                'date' => $day->toDateString(),
                'high' => 0,
                'medium' => 0,
                'low' => 0,
            ];
        }

        // Totais da semana agrupados por dia e prioridade
        $totals = $user->tasks()
            ->dueBetween($weekStart->toDateString(), $weekEnd->toDateString())
            ->selectRaw('due_date, priority, count(*) as total')
            ->groupBy('due_date', 'priority')
            ->toBase()
            ->get();

        foreach ($totals as $row) {
            $date = substr((string) $row->due_date, 0, 10);

            if (isset($chart[$date][$row->priority])) {
                $chart[$date][$row->priority] = (int) $row->total;
            }
        }

        return Inertia::render('Dashboard', [
            'todayTasks' => $user->tasks()->dueOn($today)->with(['tags', 'subtasks'])->withCount('files')->get(),
            'uncompletedPastTasks' => $user->tasks()->overdue($today)->with(['tags', 'subtasks'])->withCount('files')->get(),
            'futureTasks' => $user->tasks()->upcoming($today)->with(['tags', 'subtasks'])->withCount('files')->get(),
            'chartData' => array_values($chart),
            // Última cidade e interesses usados, para o formulário de sugestões vir preenchido
            'suggestionDefaults' => [
                'city' => $user->suggestion_city ?? '',
                'interests' => $user->suggestion_interests ?? '',
            ],
        ]);
    }
}
