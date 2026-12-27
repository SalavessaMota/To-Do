<?php

namespace App\Http\Controllers;

use App\Http\Requests\Tasks\CalendarEventsRequest;
use App\Http\Requests\Tasks\RescheduleTaskRequest;
use App\Http\Requests\Tasks\StoreTaskRequest;
use App\Http\Requests\Tasks\TaskFilterRequest;
use App\Http\Requests\Tasks\UpdateTaskRequest;
use App\Models\Subtask;
use App\Models\Task;
use App\Models\TaskFile;
use App\Models\User;
use App\Support\IcsCalendar;
use App\Support\TaskSearch;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Tarefas do utilizador: lista, calendário, exportação, criação, edição, reciclagem, anexos e ações rápidas.
 * A autorização é feita pela TaskPolicy e pela TaskFilePolicy.
 */
class TaskController extends Controller
{
    /**
     * Máximo de tarefas num ficheiro exportado.
     */
    private const EXPORT_LIMIT = 5000;

    /**
     * Lista as tarefas pelos filtros do pedido (estado, prioridade, data, etiqueta e texto), até ao limite pedido.
     */
    public function index(TaskFilterRequest $request): Response
    {
        $filters = $request->filters();
        $limit = $request->limit();

        $query = $request->user()->tasks()
            ->when($filters['state'] !== 'all', fn ($query) => $query->where('completed', $filters['state'] === 'completed'))
            ->when($filters['priority'] !== 'all', fn ($query) => $query->where('priority', $filters['priority']))
            ->when($filters['due_date'], fn ($query, $date) => $query->dueOn($date))
            ->when($filters['tag'], fn ($query, $tag) => $query->whereHas('tags', fn ($tags) => $tags->whereKey($tag)))
            ->orderByRaw('due_date is null')
            ->orderBy('due_date')
            ->orderBy('start_time')
            ->orderBy('id');

        $terms = TaskSearch::terms($filters['q']);

        if ($terms !== []) {
            // O texto está cifrado: a pesquisa escolhe os ids em PHP (um a mais do que o limite, ver abaixo)
            // e a consulta fica só com esses
            $query->whereKey(TaskSearch::matchingIds($query, $terms, $limit + 1));
        }

        // Pede-se uma tarefa a mais do que o limite só para saber se ainda há mais por mostrar
        $tasks = $query->with(['tags', 'subtasks'])->withCount('files')->limit($limit + 1)->get();

        return Inertia::render('Tasks/Index', [
            'tasks' => $tasks->take($limit)->values(),
            'filters' => $filters,
            'tags' => $this->userTags($request),
            'limit' => $limit,
            // No limite máximo deixa de se oferecer "Carregar mais": o pedido seguinte seria recusado
            'hasMore' => $tasks->count() > $limit && $limit < TaskFilterRequest::MAX_LIMIT,
            'pageSize' => TaskFilterRequest::PAGE_SIZE,
        ]);
    }

    /**
     * Página do calendário. As tarefas são pedidas pelo próprio calendário, por intervalo (ver events()).
     */
    public function calendar(): Response
    {
        return Inertia::render('Tasks/Calendar');
    }

    /**
     * Tarefas com data dentro do intervalo visível no calendário.
     */
    public function events(CalendarEventsRequest $request): JsonResponse
    {
        [$from, $until] = $request->range();

        return response()->json([
            'tasks' => $request->user()->tasks()
                ->where('due_date', '>=', $from)
                ->where('due_date', '<', $until)
                ->with('files')
                ->orderBy('due_date')
                ->orderBy('start_time')
                ->get(),
        ]);
    }

    /**
     * Exporta as tarefas com data para um ficheiro de calendário (.ics).
     */
    public function exportIcs(Request $request): HttpResponse
    {
        $user = $request->user();

        // Das mais recentes para as mais antigas: se o limite cortar alguma coisa, corta o passado distante
        $tasks = $user->tasks()
            ->whereNotNull('due_date')
            ->with('tags')
            ->orderByDesc('due_date')
            ->orderByDesc('start_time')
            ->limit(self::EXPORT_LIMIT)
            ->get();

        // O domínio dos identificadores vem da configuração, não do pedido: exportar por dois endereços
        // do mesmo site (com e sem "www") não duplica os eventos ao importar de novo
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost';

        $ics = IcsCalendar::render($tasks, $user->timezone ?: User::DEFAULT_TIMEZONE, $host, config('app.name'));

        return response($ics, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="tarefas.ics"',
            // Tem dados pessoais: não fica guardado em caches partilhadas
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Formulário de criação de nova tarefa.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('Tasks/Create', [
            'tags' => $this->userTags($request),
        ]);
    }

    /**
     * Cria a tarefa com as etiquetas e as subtarefas; os anexos são guardados a seguir.
     */
    public function store(StoreTaskRequest $request): RedirectResponse
    {
        // Tudo ou nada: se as etiquetas ou as subtarefas falharem, a tarefa não fica criada a meio
        $task = DB::transaction(function () use ($request): Task {
            $task = $request->user()->tasks()->create($request->safe()->except(['attachments', 'tags', 'subtasks']));

            $task->tags()->sync($request->validated('tags') ?? []);
            $task->syncSubtasks($request->validated('subtasks') ?? []);

            return $task;
        });

        $this->storeAttachments($request, $task);

        return redirect()->back();
    }

    /**
     * Mostra os detalhes de uma tarefa específica.
     */
    public function show(Task $task): Response
    {
        $this->authorize('view', $task);

        return Inertia::render('Tasks/Show', [
            'task' => $task->load(['files', 'tags', 'subtasks']),
        ]);
    }

    /**
     * Formulário de edição de uma tarefa.
     */
    public function edit(Request $request, Task $task): Response
    {
        $this->authorize('update', $task);

        return Inertia::render('Tasks/Edit', [
            'task' => $task->load(['files', 'tags', 'subtasks']),
            'tags' => $this->userTags($request),
        ]);
    }

    /**
     * Atualiza os dados de uma tarefa, as etiquetas e as subtarefas.
     */
    public function update(UpdateTaskRequest $request, Task $task): RedirectResponse
    {
        $this->authorize('update', $task);

        DB::transaction(function () use ($request, $task): void {
            $wasCompleted = $task->completed;

            $task->update($request->safe()->except(['attachments', 'tags', 'subtasks']));

            // Um formulário com ficheiros não consegue enviar uma lista vazia: sem o campo, a tarefa fica sem etiquetas
            $changes = $task->tags()->sync($request->validated('tags') ?? []);

            // Mudar só as etiquetas também conta como alteração da tarefa: um rascunho antigo deixa de servir
            if ($changes['attached'] !== [] || $changes['detached'] !== []) {
                $task->touch();
            }

            // Tal como as etiquetas: sem o campo, a tarefa fica sem subtarefas
            $task->syncSubtasks($request->validated('subtasks') ?? []);

            // Só agora, com as etiquetas e subtarefas novas já gravadas, para a ocorrência seguinte as copiar
            $task->syncRecurrence($wasCompleted);
        });

        $this->storeAttachments($request, $task);

        return redirect()->back();
    }

    /**
     * Alterna o estado de conclusão de uma tarefa.
     */
    public function toggle(Request $request, Task $task): JsonResponse|RedirectResponse
    {
        $this->authorize('update', $task);

        // Concluir e criar a ocorrência seguinte (ou reabrir e retirá-la) é uma só operação
        DB::transaction(function () use ($task): void {
            $wasCompleted = $task->completed;

            $task->update(['completed' => ! $wasCompleted]);
            $task->syncRecurrence($wasCompleted);
        });

        return $this->done($request);
    }

    /**
     * Envia uma tarefa para a reciclagem. Os anexos mantêm-se até à eliminação definitiva.
     */
    public function destroy(Request $request, Task $task): JsonResponse|RedirectResponse
    {
        $this->authorize('delete', $task);

        $task->delete();

        // Uma tarefa por concluir que se repete é a única que transporta a série: a lista avisa que ela termina aqui
        return $this->done($request, $task->recurrence && ! $task->completed ? ['ended_series' => true] : []);
    }

    /**
     * Recupera uma tarefa da reciclagem.
     */
    public function restore(Request $request, Task $task): JsonResponse|RedirectResponse
    {
        $this->authorize('restore', $task);

        $task->restore();

        return $this->done($request);
    }

    /**
     * Alterna o estado de uma subtarefa (a rota garante que pertence à tarefa).
     */
    public function toggleSubtask(Request $request, Task $task, Subtask $subtask): JsonResponse|RedirectResponse
    {
        $this->authorize('update', $task);

        $subtask->update(['completed' => ! $subtask->completed]);

        return $this->done($request);
    }

    /**
     * Resposta das ações rápidas das listas (concluir, eliminar, recuperar). As listas pedem-nas em JSON
     * e recarregam os dados a seguir: um pedido destes não pode ser cancelado por outra navegação, ao
     * contrário de uma visita do Inertia. Os restantes pedidos voltam à página anterior.
     *
     * @param  array<string, mixed>  $extra  Campos a juntar à resposta JSON.
     */
    private function done(Request $request, array $extra = []): JsonResponse|RedirectResponse
    {
        return $request->wantsJson()
            ? response()->json(['success' => true, ...$extra])
            : redirect()->back();
    }

    /**
     * Descarrega um anexo. É sempre enviado como download, nunca aberto no browser.
     */
    public function downloadFile(TaskFile $file): StreamedResponse
    {
        $this->authorize('view', $file);

        abort_unless(Storage::disk(TaskFile::DISK)->exists($file->path), 404);

        return Storage::disk(TaskFile::DISK)->download($file->path, TaskFile::safeName($file->filename));
    }

    /**
     * Elimina um ficheiro associado à tarefa (o modelo apaga-o também do disco).
     */
    public function deleteFile(TaskFile $file): RedirectResponse
    {
        $this->authorize('delete', $file);

        $file->delete();

        return redirect()->route('tasks.edit', $file->task_id);
    }

    /**
     * Reagenda uma tarefa (data e/ou horas).
     */
    public function reschedule(RescheduleTaskRequest $request, Task $task): JsonResponse
    {
        $this->authorize('update', $task);

        $validated = $request->validated();

        $task->moveTo($validated['due_date'], [
            'start_time' => $validated['start_time'] ?? null,
            'end_time' => $validated['end_time'] ?? null,
        ]);

        return response()->json(['success' => true]);
    }

    /**
     * Passa para hoje uma tarefa atrasada por concluir. As horas mantêm-se.
     */
    public function moveToToday(Request $request, Task $task): JsonResponse|RedirectResponse
    {
        $this->authorize('update', $task);

        $today = $request->user()->today();

        // Só faz sentido para o que ficou para trás: uma tarefa futura ou já concluída não é puxada para hoje
        abort_unless(! $task->completed && $task->due_date && substr((string) $task->due_date, 0, 10) < $today, 422);

        $task->postponeTo($today);

        return $this->done($request, ['moved' => 1]);
    }

    /**
     * Passa para hoje todas as tarefas atrasadas por concluir do utilizador.
     */
    public function moveOverdueToToday(Request $request): JsonResponse|RedirectResponse
    {
        $today = $request->user()->today();

        // Uma a uma, pelo modelo: as tarefas que se repetem acertam a série ao mudar de dia
        $moved = DB::transaction(function () use ($request, $today): int {
            // Com bloqueio: uma tarefa concluída noutro pedido neste instante já não é movida
            $tasks = $request->user()->tasks()->overdue($today)->lockForUpdate()->get();

            $tasks->each->postponeTo($today);

            return $tasks->count();
        });

        return $this->done($request, ['moved' => $moved]);
    }

    /**
     * Etiquetas do utilizador, para os formulários e para o filtro da lista.
     */
    private function userTags(Request $request): Collection
    {
        return $request->user()->tags()->orderBy('name')->get();
    }

    /**
     * Guarda os anexos enviados. Corre fora da transação: os ficheiros só vão para o disco
     * depois de a tarefa estar gravada.
     */
    private function storeAttachments(Request $request, Task $task): void
    {
        foreach ($request->file('attachments', []) as $file) {
            $task->files()->create([
                'filename' => TaskFile::safeName($file->getClientOriginalName(), $file->extension()),
                'path' => $file->store('attachments', TaskFile::DISK),
            ]);
        }
    }
}
