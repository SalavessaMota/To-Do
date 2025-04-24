<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Models\TaskFile;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class TaskController extends Controller
{
    /**
     * Lista as tarefas com base nos filtros fornecidos (estado, prioridade, data).
     */
    public function index(Request $request)
    {
        $filters = $request->only(['state', 'priority', 'due_date']);

        if (!$request->hasAny(['state', 'priority', 'due_date'])) {
            $filters['due_date'] = now()->toDateString();
        }

        $query = Task::where('user_id', Auth::id());

        if (!empty($filters['state']) && $filters['state'] !== 'all') {
            $query->where('completed', $filters['state'] === 'completed');
        }

        if (!empty($filters['priority']) && $filters['priority'] !== 'all') {
            $query->where('priority', $filters['priority']);
        }

        if (!empty($filters['due_date'])) {
            $query->where('due_date', $filters['due_date']);
        }

        $tasks = $query->withCount('files')->orderBy('due_date', 'desc')->get();

        return Inertia::render('Tasks/Index', [
            'tasks' => $tasks,
            'filters' => $filters,
        ]);
    }

    /**
     * Mostra todas as tarefas num formato de calendário.
     */
    public function calendar()
    {
        $tasks = Task::with('files')->where('user_id', Auth::id())->get();

        return Inertia::render('Tasks/Calendar', [
            'tasks' => $tasks,
        ]);
    }

    /**
     * Formulário de criação de nova tarefa.
     */
    public function create()
    {
        return Inertia::render('Tasks/Create');
    }

    /**
     * Armazena uma nova tarefa.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'title'         => 'required|string|max:255',
            'notes'         => 'nullable|string',
            'due_date'      => 'date|after_or_equal:today',
            'start_time'    => [
                'nullable',
                'date_format:H:i',
                function ($attribute, $value, $fail) use ($request) {
                    $dueDate = $request->input('due_date');
                    if ($dueDate === now()->toDateString() && $value) {
                        $currentTime = now()->format('H:i');
                        if ($value < $currentTime) {
                            $fail('A hora de início não pode ser no passado.');
                        }
                    }
                },
            ],
            'end_time'      => [
                'nullable',
                'date_format:H:i',
                function ($attribute, $value, $fail) use ($request) {
                    $startTime = $request->input('start_time');
                    if ($startTime && $value && strtotime($value) <= strtotime($startTime)) {
                        $fail('A hora de término deve ser depois da hora de início.');
                    }
                },
            ],
            'priority'      => 'required|in:high,medium,low',
            'attachments.*' => 'file|max:10240',
        ], [
            'due_date' => 'Selecione uma data.',
        ]);

        $validated['user_id'] = Auth::id();

        if (!empty($validated['start_time']) && !empty($validated['end_time'])) {
            $start = strtotime($validated['start_time']);
            $end = strtotime($validated['end_time']);
            if ($end < $start) {
                $end += 24 * 60 * 60;
            }
            $validated['duration'] = ($end - $start) / 60;
        }

        $task = Task::create($validated);

        if ($request->hasFile('attachments')) {
            foreach ($request->file('attachments') as $file) {
                $path = $file->store('attachments', 'public');

                $task->files()->create([
                    'filename' => $file->getClientOriginalName(),
                    'path'     => $path,
                ]);
            }
        }

        return redirect()->back();
    }

    /**
     * Mostra os detalhes de uma tarefa específica.
     */
    public function show($id)
    {
        $task = Task::with('files')->where('user_id', Auth::id())->findOrFail($id);

        return Inertia::render('Tasks/Show', [
            'task' => $task,
        ]);
    }

    /**
     * Formulário de edição de uma tarefa.
     */
    public function edit($id)
    {
        $task = Task::where('user_id', Auth::id())->findOrFail($id);

        return Inertia::render('Tasks/Edit', [
            'task' => $task->load('files'),
        ]);
    }

    /**
     * Actualiza os dados de uma tarefa.
     */
    public function update(Request $request, $id)
    {
        $task = Task::where('user_id', Auth::id())->findOrFail($id);

        foreach (['start_time', 'end_time'] as $field) {
            $value = $request->input($field);
            if ($value && preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $value)) {
                $request->merge([$field => substr($value, 0, 5)]);
            }
        }

        $today = now()->toDateString();

        $validated = $request->validate([
            'title'       => 'required|string|max:255',
            'notes'       => 'nullable|string',
            'due_date'    => ['nullable', 'date'],
            'start_time'  => 'nullable|date_format:H:i',
            'end_time'    => [
                'nullable',
                'date_format:H:i',
                function ($attribute, $value, $fail) use ($request) {
                    $start = $request->input('start_time');
                    if ($start && $value && strtotime($value) <= strtotime($start)) {
                        $fail('A hora de término deve ser após a hora de início.');
                    }
                },
            ],
            'priority'    => 'required|in:high,medium,low',
            'completed'   => [
                'nullable',
                'boolean',
                function ($attribute, $value, $fail) use ($request, $today) {
                    $dueDate = $request->input('due_date');
                    if ($value && $dueDate && $dueDate > $today) {
                        $fail('Não é possível marcar como concluída uma tarefa com data futura.');
                    }
                },
            ],
        ], [
            'due_date.after_or_equal' => 'A data para realização deve ser hoje ou no futuro.',
            'end_time.date_format'    => 'A hora de término deve ter o formato HH:MM.',
            'end_time.*'              => 'A hora de término deve ser após a hora de início.',
            'completed.*'             => 'Não é possível marcar como concluída uma tarefa com data futura.',
            'attachments.*'           => 'file|max:10240',
        ]);

        $task->update($validated);

        if ($request->hasFile('attachments')) {
            foreach ($request->file('attachments') as $file) {
                $path = $file->store('attachments', 'public');

                $task->files()->create([
                    'filename' => $file->getClientOriginalName(),
                    'path'     => $path,
                ]);
            }
        }

        return redirect()->back();
    }

    /**
     * Alterna o estado de conclusão de uma tarefa.
     */
    public function toggle(int $id)
    {
        $task = Task::where('user_id', Auth::id())->findOrFail($id);
        $task->completed = !$task->completed;
        $task->save();

        return redirect()->back();
    }

    /**
     * Remove uma tarefa específica.
     */
    public function destroy($id)
    {
        $task = Task::findOrFail($id);

        if ($task->user_id !== Auth::id()) {
            abort(403);
        }

        $task->delete();
    }

    /**
     * Elimina um ficheiro associado à tarefa.
     */
    public function deleteFile($id)
    {
        $file = TaskFile::findOrFail($id);

        if ($file->task->user_id !== Auth::id()) {
            abort(403);
        }

        $taskId = $file->task_id;

        Storage::disk('public')->delete($file->path);
        $file->delete();

        return redirect()->route('tasks.edit', $taskId);
    }

    /**
     * Reagenda uma tarefa (data e/ou horas).
     */
    public function reschedule(Request $request, Task $task)
    {
        if ($task->user_id !== Auth::id()) {
            return response()->json([
                'message' => 'Não tem permissão para alterar esta tarefa.'
            ], Response::HTTP_FORBIDDEN);
        }

        $task->update([
            'due_date'   => $request->due_date,
            'start_time' => $request->start_time,
            'end_time'   => $request->end_time,
        ]);

        return response()->json(['success' => true]);
    }
}
