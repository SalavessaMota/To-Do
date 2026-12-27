<?php

namespace App\Support;

use App\Models\Task;
use Carbon\CarbonImmutable;

/**
 * Gera um ficheiro iCalendar (.ics, RFC 5545) com tarefas, para importar noutra aplicação de calendário.
 *
 * - Tarefas sem hora são eventos de dia inteiro; com hora, o início e o fim vão em UTC,
 *   convertidos a partir do fuso horário do utilizador.
 * - Cada tarefa é um evento único, sem regra de repetição. Numa tarefa que se repete, a aplicação cria a
 *   ocorrência seguinte quando a atual é concluída, com regras próprias (salta datas passadas, mantém o dia
 *   da série); uma regra de calendário não as reproduz e mostraria datas que a aplicação nunca cria.
 * - Os anexos e as subtarefas não são exportados.
 */
class IcsCalendar
{

    /**
     * @param  iterable<Task>  $tasks  Com a relação "tags" carregada
     */
    public static function render(iterable $tasks, string $timezone, string $host, string $name): string
    {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//'.self::escape($name).'//Tarefas//PT',
            'CALSCALE:GREGORIAN',
            'X-WR-CALNAME:'.self::escape($name),
        ];

        $stamp = CarbonImmutable::now('UTC')->format('Ymd\THis\Z');

        foreach ($tasks as $task) {
            if (! $task->due_date) {
                continue;
            }

            array_push($lines, ...self::event($task, $timezone, $host, $stamp));
        }

        $lines[] = 'END:VCALENDAR';

        // As linhas terminam em CRLF e não passam dos 75 octetos
        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
    }

    /**
     * @return array<int, string>
     */
    private static function event(Task $task, string $timezone, string $host, string $stamp): array
    {
        $date = substr((string) $task->due_date, 0, 10);

        $lines = [
            'BEGIN:VEVENT',
            'UID:task-'.$task->id.'@'.$host,
            'DTSTAMP:'.$stamp,
        ];

        if ($task->start_time) {
            $start = CarbonImmutable::parse($date.' '.$task->start_time, $timezone);
            $lines[] = 'DTSTART:'.$start->utc()->format('Ymd\THis\Z');

            if ($task->end_time) {
                $end = CarbonImmutable::parse($date.' '.$task->end_time, $timezone);

                // Na mudança para a hora de verão, uma hora que não existe pode pôr o fim antes do início: fica sem fim
                if ($end->gt($start)) {
                    $lines[] = 'DTEND:'.$end->utc()->format('Ymd\THis\Z');
                }
            }
        } else {
            // Dia inteiro: o fim é o dia seguinte (exclusivo)
            $day = CarbonImmutable::parse($date);
            $lines[] = 'DTSTART;VALUE=DATE:'.$day->format('Ymd');
            $lines[] = 'DTEND;VALUE=DATE:'.$day->addDay()->format('Ymd');
        }

        $lines[] = 'SUMMARY:'.self::escape(($task->completed ? '✓ ' : '').$task->title);

        if ($task->notes) {
            $lines[] = 'DESCRIPTION:'.self::escape($task->notes);
        }

        if ($task->relationLoaded('tags') && $task->tags->isNotEmpty()) {
            $lines[] = 'CATEGORIES:'.$task->tags->map(fn ($tag) => self::escape($tag->name))->implode(',');
        }


        $lines[] = 'END:VEVENT';

        return $lines;
    }

    /**
     * Texto livre: barras, vírgulas, pontos e vírgulas e mudanças de linha têm de ser escapados.
     */
    public static function escape(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = str_replace(['\\', ';', ','], ['\\\\', '\\;', '\\,'], $text);
        // Uma tabulação passa a espaço (para não colar palavras); os outros caracteres de controlo saem
        $text = str_replace("\t", ' ', $text);
        $text = preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/u', '', $text) ?? $text;

        return str_replace("\n", '\\n', $text);
    }

    /**
     * Parte uma linha em pedaços de 75 octetos no máximo, sem cortar um carácter a meio;
     * as continuações começam por um espaço.
     */
    public static function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }

        $chunks = [];
        $current = '';
        $limit = 75;

        foreach (mb_str_split($line) as $char) {
            if (strlen($current) + strlen($char) > $limit) {
                $chunks[] = $current;
                $current = '';
                // As linhas de continuação gastam um octeto com o espaço inicial
                $limit = 74;
            }

            $current .= $char;
        }

        $chunks[] = $current;

        return implode("\r\n ", $chunks);
    }
}