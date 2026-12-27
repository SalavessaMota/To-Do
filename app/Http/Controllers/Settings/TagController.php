<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\TagRequest;
use App\Models\Tag;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Gestão das etiquetas do utilizador. As regras de validação estão no TagRequest e a autorização na TagPolicy.
 */
class TagController extends Controller
{
    /**
     * Página de gestão das etiquetas, com o número de tarefas de cada uma (sem contar as da reciclagem).
     */
    public function index(Request $request): Response
    {
        return Inertia::render('settings/Tags', [
            'tags' => $request->user()->tags()->withCount('tasks')->orderBy('name')->get(),
            'colors' => Tag::COLORS,
            'maxTags' => Tag::MAX_PER_USER,
        ]);
    }

    public function store(TagRequest $request): RedirectResponse
    {
        $this->saving(fn () => $request->user()->tags()->create($request->validated()));

        return redirect()->back();
    }

    public function update(TagRequest $request, Tag $tag): RedirectResponse
    {
        $this->authorize('update', $tag);

        $this->saving(fn () => $tag->update($request->validated()));

        return redirect()->back();
    }

    /**
     * Dois pedidos ao mesmo tempo (dois separadores) passam ambos a validação; o índice único trava o segundo.
     * Mostra-se o mesmo erro da validação em vez de um erro interno.
     */
    private function saving(Closure $save): void
    {
        try {
            $save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Já tem uma etiqueta com esse nome.']);
        }
    }

    /**
     * Apaga a etiqueta. As tarefas que a tinham continuam a existir, só deixam de a ter.
     */
    public function destroy(Tag $tag): RedirectResponse
    {
        $this->authorize('delete', $tag);

        $tag->delete();

        return redirect()->back();
    }
}
