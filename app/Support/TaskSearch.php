<?php

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use voku\helper\ASCII;

/**
 * Pesquisa de tarefas por texto.
 *
 * O título e as notas estão cifrados, por isso a base de dados não os consegue comparar: as tarefas
 * que passam nos outros filtros são lidas uma a uma, decifradas e comparadas aqui. Só se leem o id,
 * o título e as notas, e para-se assim que há resultados que cheguem. Serve bem até alguns milhares
 * de tarefas por utilizador.
 */
class TaskSearch
{
    /**
     * Palavras a procurar: sem maiúsculas nem acentos, e sem repetições.
     *
     * @return array<int, string>
     */
    public static function terms(?string $search): array
    {
        $words = preg_split('/\s+/u', self::normalize((string) $search), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique($words));
    }

    /**
     * Ids das primeiras $limit tarefas da consulta (pela ordem dela) cujo título ou notas contêm todas as palavras.
     *
     * @param  array<int, string>  $terms
     * @return array<int, int>
     */
    public static function matchingIds(Builder|Relation $query, array $terms, int $limit): array
    {
        $ids = [];

        $base = $query->clone()->toBase()->select(['tasks.id', 'tasks.title', 'tasks.notes']);

        // A leitura em blocos precisa de uma ordem estável
        if (empty($base->orders)) {
            $base->orderBy('tasks.id');
        }

        // Em blocos de 500: no MySQL um cursor traria todas as linhas para memória antes da primeira
        $rows = $base->lazy(500);

        foreach ($rows as $row) {
            $text = self::normalize(self::decrypt($row->title).' '.self::decrypt($row->notes));

            foreach ($terms as $term) {
                if (! str_contains($text, $term)) {
                    continue 2;
                }
            }

            $ids[] = (int) $row->id;

            if (count($ids) >= $limit) {
                break;
            }
        }

        return $ids;
    }

    /**
     * Texto em minúsculas e sem acentos, para comparar.
     */
    public static function normalize(string $text): string
    {
        // Tira os acentos mas mantém o que não tem equivalente em ASCII (emojis, outros alfabetos):
        // sem isso, uma pesquisa só com esses caracteres ficava vazia e devolvia todas as tarefas
        return Str::lower(ASCII::to_ascii($text, 'en', false, false));
    }

    private static function decrypt(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            // Um valor que não se consegue decifrar (chave antiga) não entra na pesquisa
            return '';
        }
    }
}
