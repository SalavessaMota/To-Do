<?php

use App\Models\Task;
use App\Models\User;
use App\Support\IcsCalendar;

beforeEach(function () {
    $this->travelTo('2026-06-17 12:00:00');

    $this->user = User::factory()->create(['timezone' => 'Europe/Lisbon']);
    $this->actingAs($this->user);
});

/** Conteúdo do ficheiro sem as dobras de linha, em linhas. */
function icsLines(string $ics): array
{
    return explode("\r\n", trim(str_replace("\r\n ", '', $ics)));
}

it('descarrega um ficheiro de calendário com as tarefas do utilizador', function () {
    $task = Task::factory()->for($this->user)->dueOn('2026-06-20')->create([
        'title' => 'Dentista',
        'notes' => null,
        'start_time' => '09:30',
        'end_time' => '10:15',
    ]);
    Task::factory()->dueOn('2026-06-20')->create(['title' => 'De outra pessoa']);
    Task::factory()->for($this->user)->withoutDate()->create(['title' => 'Sem data']);
    Task::factory()->for($this->user)->dueOn('2026-06-21')->create(['title' => 'Na reciclagem'])->delete();

    $response = $this->get(route('tasks.export.ics'))->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('text/calendar; charset=utf-8')
        ->and($response->headers->get('Content-Disposition'))->toBe('attachment; filename="tarefas.ics"')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');

    $lines = icsLines($response->getContent());

    expect($lines[0])->toBe('BEGIN:VCALENDAR')
        ->and(end($lines))->toBe('END:VCALENDAR')
        ->and($lines)->toContain('VERSION:2.0', 'SUMMARY:Dentista', 'UID:task-'.$task->id.'@'.parse_url(config('app.url'), PHP_URL_HOST))
        // Lisboa em junho é UTC+1
        ->and($lines)->toContain('DTSTART:20260620T083000Z', 'DTEND:20260620T091500Z')
        ->and(count(array_filter($lines, fn ($line) => $line === 'BEGIN:VEVENT')))->toBe(1);

    expect($response->getContent())->not->toContain('De outra pessoa')
        ->not->toContain('Sem data')
        ->not->toContain('Na reciclagem');
});

it('exporta tarefas sem hora como dia inteiro e só com início sem fim', function () {
    Task::factory()->for($this->user)->dueOn('2026-06-30')->allDay()->create(['title' => 'Dia inteiro']);
    Task::factory()->for($this->user)->dueOn('2026-07-01')->create(['title' => 'Só início', 'start_time' => '18:00', 'end_time' => null]);

    $lines = icsLines($this->get(route('tasks.export.ics'))->getContent());

    expect($lines)->toContain('DTSTART;VALUE=DATE:20260630', 'DTEND;VALUE=DATE:20260701', 'DTSTART:20260701T170000Z')
        ->and(count(array_filter($lines, fn ($line) => str_starts_with($line, 'DTEND'))))->toBe(1);
});

it('escapa o texto e inclui notas, etiquetas e o visto das concluídas', function () {
    $task = Task::factory()->for($this->user)->dueOn('2026-06-20')->allDay()->completed()->create([
        'title' => 'Compras; pão, leite \\ ovos',
        'notes' => "Linha um\r\nLinha dois",
    ]);
    $task->tags()->attach($this->user->tags()->create(['name' => 'Casa, jardim', 'color' => 'green']));
    $task->tags()->attach($this->user->tags()->create(['name' => 'Semana', 'color' => 'blue']));

    $lines = icsLines($this->get(route('tasks.export.ics'))->getContent());

    expect($lines)->toContain(
        'SUMMARY:✓ Compras\\; pão\\, leite \\\\ ovos',
        'DESCRIPTION:Linha um\\nLinha dois',
        'CATEGORIES:Casa\\, jardim,Semana',
    );
});

it('as tarefas que se repetem são eventos únicos, sem regra de repetição', function () {
    Task::factory()->for($this->user)->dueOn('2026-06-20')->create(['recurrence' => 'weekly', 'recurrence_until' => '2026-12-31']);
    Task::factory()->for($this->user)->dueOn('2026-06-10')->completed()->create(['recurrence' => 'daily']);

    $ics = $this->get(route('tasks.export.ics'))->getContent();

    expect($ics)->not->toContain('RRULE')
        ->and(substr_count($ics, 'BEGIN:VEVENT'))->toBe(2);
});

it('na mudança para a hora de verão, um fim que ficaria antes do início é omitido', function () {
    // Em Lisboa, a 28 de março de 2027 a 01:00 passa a 02:00: a 01:30 não existe
    Task::factory()->for($this->user)->dueOn('2027-03-28')->create(['title' => 'Madrugada', 'start_time' => '01:30', 'end_time' => '02:15']);

    $lines = icsLines($this->get(route('tasks.export.ics'))->getContent());
    $start = collect($lines)->first(fn ($line) => str_starts_with($line, 'DTSTART:'));
    $end = collect($lines)->first(fn ($line) => str_starts_with($line, 'DTEND:'));

    expect($start)->not->toBeNull()
        ->and($end === null || substr($end, 6) > substr($start, 8))->toBeTrue();
});

it('exporta das tarefas mais recentes para as mais antigas e usa o domínio configurado nos identificadores', function () {
    config(['app.url' => 'https://tarefas.example.pt']);
    $old = Task::factory()->for($this->user)->dueOn('2020-01-01')->allDay()->create(['title' => 'Antiga']);
    $new = Task::factory()->for($this->user)->dueOn('2026-06-20')->allDay()->create(['title' => 'Recente']);

    $ics = $this->get(route('tasks.export.ics'), ['Host' => 'outro.example.com'])->getContent();

    expect(strpos($ics, 'SUMMARY:Recente'))->toBeLessThan(strpos($ics, 'SUMMARY:Antiga'))
        ->and($ics)->toContain("UID:task-{$new->id}@tarefas.example.pt", "UID:task-{$old->id}@tarefas.example.pt")
        ->not->toContain('outro.example.com')
        ->not->toContain('METHOD');
});
it('dobra as linhas compridas aos 75 octetos sem partir caracteres', function () {
    Task::factory()->for($this->user)->dueOn('2026-06-20')->create(['title' => str_repeat('Reunião de coordenação ', 10)]);

    $ics = $this->get(route('tasks.export.ics'))->getContent();

    foreach (explode("\r\n", $ics) as $line) {
        expect(strlen($line))->toBeLessThanOrEqual(75);
        expect(mb_check_encoding($line, 'UTF-8'))->toBeTrue();
    }

    expect(icsLines($ics))->toContain('SUMMARY:'.str_repeat('Reunião de coordenação ', 10));
});

it('sem tarefas, o ficheiro é um calendário vazio válido', function () {
    $lines = icsLines($this->get(route('tasks.export.ics'))->assertOk()->getContent());

    expect($lines[0])->toBe('BEGIN:VCALENDAR')
        ->and(end($lines))->toBe('END:VCALENDAR')
        ->and($lines)->not->toContain('BEGIN:VEVENT');
});

it('remove caracteres de controlo do texto', function () {
    expect(IcsCalendar::escape("a\x00b\x07c\td"))->toBe('abc d');
});

it('exige sessão iniciada e email verificado', function () {
    auth()->logout();
    $this->get(route('tasks.export.ics'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->unverified()->create());
    $this->get(route('tasks.export.ics'))->assertRedirect(route('verification.notice'));
});
