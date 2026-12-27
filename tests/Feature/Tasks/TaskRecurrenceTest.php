<?php

use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    // Quarta-feira ao meio-dia: "hoje" é o mesmo dia em UTC e em Lisboa
    $this->travelTo('2026-06-17 12:00:00');

    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

function recurring(User $user, string $recurrence, string $dueDate, array $attributes = []): Task
{
    return Task::factory()->for($user)->dueOn($dueDate)->create(['recurrence' => $recurrence, ...$attributes]);
}

it('calcula a data da ocorrência seguinte', function (string $recurrence, string $dueDate, string $expected) {
    $task = recurring($this->user, $recurrence, $dueDate);

    expect($task->nextOccurrenceDate('2026-06-17'))->toBe($expected);
})->with([
    'diária' => ['daily', '2026-06-17', '2026-06-18'],
    'dias úteis, a meio da semana' => ['weekdays', '2026-06-17', '2026-06-18'],
    'dias úteis, à sexta' => ['weekdays', '2026-06-19', '2026-06-22'],
    'semanal' => ['weekly', '2026-06-17', '2026-06-24'],
    'mensal' => ['monthly', '2026-06-17', '2026-07-17'],
    'mensal, dia 31' => ['monthly', '2026-08-31', '2026-09-30'],
    'anual' => ['yearly', '2026-06-17', '2027-06-17'],
    'anual, 29 de fevereiro' => ['yearly', '2028-02-29', '2029-02-28'],
    // Concluída com atraso: salta as datas que já passaram
    'diária atrasada' => ['daily', '2026-06-10', '2026-06-17'],
    'semanal atrasada' => ['weekly', '2026-06-01', '2026-06-22'],
    'mensal atrasada mantém o dia' => ['monthly', '2026-01-31', '2026-06-30'],
]);

it('a repetição mensal volta ao dia original depois de um mês curto', function () {
    $task = recurring($this->user, 'monthly', '2027-01-31');

    expect($task->nextOccurrenceDate('2027-03-01'))->toBe('2027-03-31');
});

it('não há ocorrência seguinte sem repetição, sem data ou depois do fim', function () {
    expect(Task::factory()->for($this->user)->dueOn('2026-06-17')->create()->nextOccurrenceDate('2026-06-17'))->toBeNull()
        ->and(recurring($this->user, 'weekly', '2026-06-17', ['recurrence_until' => '2026-06-23'])->nextOccurrenceDate('2026-06-17'))->toBeNull()
        ->and(recurring($this->user, 'weekly', '2026-06-17', ['recurrence_until' => '2026-06-24'])->nextOccurrenceDate('2026-06-17'))->toBe('2026-06-24');
});

it('concluir uma tarefa que se repete cria a ocorrência seguinte', function () {
    Storage::fake('local');

    $task = recurring($this->user, 'weekly', '2026-06-17', [
        'title' => 'Regar as plantas',
        'notes' => 'As da varanda',
        'start_time' => '09:00',
        'end_time' => '09:30',
        'priority' => 'high',
        'recurrence_until' => '2026-12-31',
    ]);
    $tag = $this->user->tags()->create(['name' => 'Casa', 'color' => 'green']);
    $task->tags()->attach($tag);
    $task->subtasks()->create(['title' => 'Encher o regador', 'position' => 0, 'completed' => true]);
    $task->files()->create(['filename' => 'nota.txt', 'path' => 'attachments/nota.txt']);

    $this->patchJson(route('tasks.toggle', $task))->assertOk();

    $next = $this->user->tasks()->whereKeyNot($task->id)->sole();

    expect($next->title)->toBe('Regar as plantas')
        ->and($next->notes)->toBe('As da varanda')
        ->and($next->due_date)->toStartWith('2026-06-24')
        ->and($next->start_time)->toBe('09:00:00')
        ->and($next->end_time)->toBe('09:30:00')
        ->and($next->priority)->toBe('high')
        ->and($next->completed)->toBeFalse()
        ->and($next->recurrence)->toBe('weekly')
        ->and($next->recurrence_until)->toStartWith('2026-12-31')
        ->and($next->tags->pluck('id')->all())->toBe([$tag->id])
        // As subtarefas vêm por fazer; os anexos não são copiados
        ->and($next->subtasks->pluck('title')->all())->toBe(['Encher o regador'])
        ->and($next->subtasks->first()->completed)->toBeFalse()
        ->and($next->files()->count())->toBe(0)
        ->and($task->fresh()->completed)->toBeTrue();
});

it('reabrir e voltar a concluir não cria outra ocorrência', function () {
    $task = recurring($this->user, 'daily', '2026-06-17');

    $this->patchJson(route('tasks.toggle', $task));
    $this->patchJson(route('tasks.toggle', $task));
    $this->patchJson(route('tasks.toggle', $task));

    expect($this->user->tasks()->count())->toBe(2);
});

it('também cria a ocorrência seguinte ao concluir pelo formulário de edição', function () {
    $task = recurring($this->user, 'daily', '2026-06-17', ['start_time' => null, 'end_time' => null]);

    $this->put(route('tasks.update', $task), [
        'title' => 'Editada',
        'due_date' => '2026-06-17',
        'priority' => 'low',
        'recurrence' => 'daily',
        'completed' => '1',
    ])->assertSessionHasNoErrors();

    expect($this->user->tasks()->count())->toBe(2)
        ->and($this->user->tasks()->whereKeyNot($task->id)->sole()->title)->toBe('Editada');
});

it('não cria ocorrência seguinte quando a repetição já acabou ou a tarefa não se repete', function () {
    $ended = recurring($this->user, 'weekly', '2026-06-17', ['recurrence_until' => '2026-06-20']);
    $plain = Task::factory()->for($this->user)->dueOn('2026-06-17')->create();

    $this->patchJson(route('tasks.toggle', $ended));
    $this->patchJson(route('tasks.toggle', $plain));

    expect($this->user->tasks()->count())->toBe(2);
});

it('a ocorrência seguinte na reciclagem não é recriada, mas depois de apagada de vez pode ser', function () {
    $task = recurring($this->user, 'daily', '2026-06-17');

    $this->patchJson(route('tasks.toggle', $task));
    $next = $this->user->tasks()->whereKeyNot($task->id)->sole();

    $next->delete();
    $this->patchJson(route('tasks.toggle', $task));
    $this->patchJson(route('tasks.toggle', $task));
    expect($this->user->tasks()->withTrashed()->count())->toBe(2);

    $next->forceDelete();
    $this->patchJson(route('tasks.toggle', $task));
    $this->patchJson(route('tasks.toggle', $task));
    expect($this->user->tasks()->count())->toBe(2);
});

it('usa o hoje do fuso horário do utilizador para saltar datas passadas', function () {
    // 23:30 UTC de dia 17 já é dia 18 em Tóquio
    $this->travelTo('2026-06-17 23:30:00');
    $user = User::factory()->create(['timezone' => 'Asia/Tokyo']);
    $task = recurring($user, 'daily', '2026-06-10');

    $this->actingAs($user)->patchJson(route('tasks.toggle', $task));

    expect($user->tasks()->whereKeyNot($task->id)->sole()->due_date)->toStartWith('2026-06-18');
});

it('guarda e valida a repetição no formulário', function () {
    $data = ['title' => 'Ginásio', 'due_date' => '2026-06-18', 'priority' => 'medium'];

    $this->post(route('tasks.store'), [...$data, 'recurrence' => 'weekdays', 'recurrence_until' => '2026-07-31'])
        ->assertSessionHasNoErrors();

    $task = $this->user->tasks()->sole();
    expect($task->recurrence)->toBe('weekdays')
        ->and($task->recurrence_until)->toStartWith('2026-07-31');

    $this->post(route('tasks.store'), [...$data, 'recurrence' => 'hourly'])->assertSessionHasErrors('recurrence');
    $this->post(route('tasks.store'), [...$data, 'recurrence' => 'daily', 'recurrence_until' => '2026-06-17'])
        ->assertSessionHasErrors(['recurrence_until' => 'A repetição não pode acabar antes da data da tarefa.']);
    $this->post(route('tasks.store'), [...$data, 'recurrence' => 'daily', 'recurrence_until' => 'amanhã'])
        ->assertSessionHasErrors('recurrence_until');

    // Na edição a data pode ficar vazia, mas não numa tarefa que se repete
    $this->put(route('tasks.update', $task), ['title' => 'Ginásio', 'due_date' => '', 'priority' => 'medium', 'recurrence' => 'daily'])
        ->assertSessionHasErrors(['recurrence' => 'Para a tarefa se repetir, escolha uma data.']);

    expect($this->user->tasks()->count())->toBe(1);
});

it('tirar a repetição apaga também a data de fim', function () {
    $task = recurring($this->user, 'weekly', '2026-06-18', ['recurrence_until' => '2026-12-31', 'start_time' => null, 'end_time' => null]);

    $this->put(route('tasks.update', $task), [
        'title' => 'Sem repetição',
        'due_date' => '2026-06-18',
        'priority' => 'medium',
        'recurrence' => '',
        'recurrence_until' => '2026-12-31',
    ])->assertSessionHasNoErrors();

    $task->refresh();

    expect($task->recurrence)->toBeNull()
        ->and($task->recurrence_until)->toBeNull();
});

it('não expõe a ligação à ocorrência seguinte', function () {
    $task = recurring($this->user, 'daily', '2026-06-17');

    $this->patchJson(route('tasks.toggle', $task));

    $this->get(route('tasks.show', $task))->assertInertia(fn ($page) => $page
        ->where('task.recurrence', 'daily')
        ->missing('task.next_occurrence_id'));
});

it('a série mensal não encolhe ao longo de várias ocorrências', function () {
    $this->travelTo('2027-01-31 12:00:00');
    $task = recurring($this->user, 'monthly', '2027-01-31');
    $dates = [];

    foreach (range(1, 3) as $ignored) {
        $this->patchJson(route('tasks.toggle', $task))->assertOk();
        $task = $this->user->tasks()->where('completed', false)->sole();
        $dates[] = substr($task->due_date, 0, 10);
    }

    expect($dates)->toBe(['2027-02-28', '2027-03-31', '2027-04-30']);
});

it('a série anual de 29 de fevereiro volta ao dia 29 no ano bissexto seguinte', function () {
    $this->travelTo('2028-02-29 12:00:00');
    $task = recurring($this->user, 'yearly', '2028-02-29');
    $dates = [];

    foreach (range(1, 4) as $ignored) {
        $this->patchJson(route('tasks.toggle', $task))->assertOk();
        $task = $this->user->tasks()->where('completed', false)->sole();
        $dates[] = substr($task->due_date, 0, 10);
    }

    expect($dates)->toBe(['2029-02-28', '2030-02-28', '2031-02-28', '2032-02-29']);
});

it('mudar a data de uma tarefa que se repete recomeça a série nessa data', function () {
    $this->travelTo('2027-01-31 12:00:00');
    $task = recurring($this->user, 'monthly', '2027-01-31', ['start_time' => null, 'end_time' => null]);

    $this->putJson(route('tasks.reschedule', $task), ['due_date' => '2027-02-15'])->assertOk();
    $this->patchJson(route('tasks.toggle', $task))->assertOk();

    expect(substr($this->user->tasks()->where('completed', false)->sole()->due_date, 0, 10))->toBe('2027-03-15');
});

it('dias úteis concluída com atraso num fim de semana passa para segunda-feira', function () {
    // Sábado
    $this->travelTo('2026-06-20 12:00:00');
    $task = recurring($this->user, 'weekdays', '2026-06-16');

    expect($task->nextOccurrenceDate('2026-06-20'))->toBe('2026-06-22');
});

it('uma tarefa diária muito antiga continua a partir de hoje', function () {
    $task = recurring($this->user, 'daily', '2001-01-01');

    expect($task->nextOccurrenceDate('2026-06-17'))->toBe('2026-06-17');
});

it('ao concluir e editar no mesmo pedido, a ocorrência seguinte leva as etiquetas e subtarefas novas', function () {
    $task = recurring($this->user, 'daily', '2026-06-17', ['start_time' => null, 'end_time' => null]);
    $old = $this->user->tags()->create(['name' => 'Antiga', 'color' => 'gray']);
    $new = $this->user->tags()->create(['name' => 'Nova', 'color' => 'blue']);
    $task->tags()->attach($old);
    $task->subtasks()->create(['title' => 'Passo antigo', 'position' => 0]);

    $this->put(route('tasks.update', $task), [
        'title' => 'Editada',
        'due_date' => '2026-06-17',
        'priority' => 'low',
        'recurrence' => 'daily',
        'completed' => '1',
        'tags' => [$new->id],
        'subtasks' => [['title' => 'Passo novo', 'completed' => '1']],
    ])->assertSessionHasNoErrors();

    $next = $this->user->tasks()->whereKeyNot($task->id)->sole();

    expect($next->tags->pluck('id')->all())->toBe([$new->id])
        ->and($next->subtasks->pluck('title')->all())->toBe(['Passo novo'])
        ->and($next->subtasks->first()->completed)->toBeFalse();
});

it('reabrir uma tarefa concluída por engano retira a ocorrência seguinte ainda intacta', function () {
    $task = recurring($this->user, 'daily', '2026-06-17');
    $task->subtasks()->create(['title' => 'Passo', 'position' => 0]);

    $this->patchJson(route('tasks.toggle', $task));
    expect($this->user->tasks()->count())->toBe(2);

    $this->patchJson(route('tasks.toggle', $task));

    expect($this->user->tasks()->withTrashed()->count())->toBe(1)
        ->and($task->fresh()->next_occurrence_id)->toBeNull();
    $this->assertDatabaseCount('subtasks', 1);
});

it('reabrir não retira uma ocorrência seguinte que já foi alterada ou concluída', function (Closure $change) {
    $task = recurring($this->user, 'daily', '2026-06-17');

    $this->patchJson(route('tasks.toggle', $task));
    $next = $this->user->tasks()->whereKeyNot($task->id)->sole();

    $this->travel(1)->minutes();
    $change($next);

    $this->patchJson(route('tasks.toggle', $task));
    $this->patchJson(route('tasks.toggle', $task));

    // A ocorrência fica e não é criada outra
    expect($this->user->tasks()->count())->toBe(2);
})->with([
    'título mudado' => [fn (Task $next) => $next->update(['title' => 'Mexida'])],
    'concluída' => [fn (Task $next) => $next->update(['completed' => true])],
]);

it('arrastar uma tarefa para depois do fim da repetição faz a série acabar nessa ocorrência', function () {
    $task = recurring($this->user, 'daily', '2026-06-17', ['recurrence_until' => '2026-06-20', 'start_time' => null, 'end_time' => null]);

    $this->putJson(route('tasks.reschedule', $task), ['due_date' => '2026-06-25'])->assertOk();

    expect($task->fresh()->recurrence_until)->toStartWith('2026-06-25');

    $this->patchJson(route('tasks.toggle', $task));

    expect($this->user->tasks()->count())->toBe(1);
});

it('uma tarefa que se repete na reciclagem não pode ser concluída nem gera ocorrências', function () {
    $task = recurring($this->user, 'daily', '2026-06-17');
    $task->delete();

    $this->patchJson(route('tasks.toggle', $task))->assertNotFound();

    expect($this->user->tasks()->withTrashed()->count())->toBe(1);
});

it('não expõe a data de partida da série', function () {
    $task = recurring($this->user, 'monthly', '2026-06-17');

    expect($task->fresh()->recurrence_anchor)->toStartWith('2026-06-17');

    $this->get(route('tasks.show', $task))->assertInertia(fn ($page) => $page->missing('task.recurrence_anchor'));
});

it('ao eliminar uma tarefa por concluir que se repete, a resposta avisa que a série termina', function () {
    $pending = recurring($this->user, 'daily', '2026-06-17');
    $done = recurring($this->user, 'daily', '2026-06-17', ['completed' => true]);
    $plain = Task::factory()->for($this->user)->dueOn('2026-06-17')->create();

    $this->deleteJson(route('tasks.destroy', $pending))->assertOk()->assertExactJson(['success' => true, 'ended_series' => true]);
    $this->deleteJson(route('tasks.destroy', $done))->assertOk()->assertExactJson(['success' => true]);
    $this->deleteJson(route('tasks.destroy', $plain))->assertOk()->assertExactJson(['success' => true]);
});
