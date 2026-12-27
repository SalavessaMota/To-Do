<script setup lang="ts">
import HeadingSmall from '@/components/HeadingSmall.vue';
import InputError from '@/components/InputError.vue';
import TagChip from '@/components/Tasks/TagChip.vue';
import TagColorPicker from '@/components/Tasks/TagColorPicker.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useToast } from '@/components/ui/toast/use-toast';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import type { BreadcrumbItem } from '@/types';
import type { Tag, TagColor } from '@/types/task';
import { Head, router, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';
import { computed, nextTick, ref } from 'vue';

const props = defineProps<{
    tags: Tag[];
    colors: TagColor[];
    maxTags: number;
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Etiquetas', href: '/settings/tags' }];

const { toast } = useToast();

const atLimit = computed(() => props.tags.length >= props.maxTags);

function taskCount(tag: Tag): string {
    const total = tag.tasks_count ?? 0;

    return total === 1 ? '1 tarefa' : `${total} tarefas`;
}

/**
 * Criar
 */
const createForm = useForm({ name: '', color: 'blue' as TagColor });

function createTag() {
    createForm.post(route('tags.store'), {
        preserveScroll: true,
        onSuccess: () => {
            toast({ title: 'Etiqueta criada.' });
            createForm.reset();
        },
    });
}

/**
 * Editar: uma etiqueta de cada vez, na própria linha
 */
const editingId = ref<number | null>(null);
const editForm = useForm({ name: '', color: 'gray' as TagColor });

function startEdit(tag: Tag) {
    editForm.clearErrors();
    editForm.name = tag.name;
    editForm.color = tag.color;
    editingId.value = tag.id;

    nextTick(() => document.getElementById(`tag-name-${tag.id}`)?.focus());
}

function cancelEdit(tag: Tag) {
    editingId.value = null;

    // O foco volta ao botão que abriu a edição
    nextTick(() => document.getElementById(`tag-edit-${tag.id}`)?.focus());
}

function saveEdit(tag: Tag) {
    editForm.patch(route('tags.update', tag.id), {
        preserveScroll: true,
        onSuccess: () => {
            toast({ title: 'Etiqueta atualizada.' });
            cancelEdit(tag);
        },
    });
}

/**
 * Eliminar, com confirmação: não há como anular
 */
const tagToDelete = ref<Tag | null>(null);
const deleting = ref(false);

// O nome fica guardado à parte: o diálogo ainda o mostra enquanto fecha, já sem etiqueta escolhida
const deleteName = ref('');

function askDelete(tag: Tag) {
    deleteName.value = tag.name;
    tagToDelete.value = tag;
}

// O botão que abriu o diálogo desaparece com a etiqueta: o foco vai para o campo de nova etiqueta
let deleted = false;

function onDeleteDialogClosed(event: Event) {
    if (!deleted) return;

    deleted = false;
    event.preventDefault();
    document.getElementById('tag-name-new')?.focus();
}

function deleteTag() {
    const tag = tagToDelete.value;

    if (!tag || deleting.value) return;

    deleting.value = true;

    router.delete(route('tags.destroy', tag.id), {
        preserveScroll: true,
        onSuccess: () => {
            toast({ title: 'Etiqueta eliminada.' });
            deleted = true;
            tagToDelete.value = null;
        },
        onError: () => toast({ title: 'Não foi possível eliminar a etiqueta.', variant: 'destructive' }),
        onFinish: () => {
            deleting.value = false;
        },
    });
}
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head title="Etiquetas" />

        <SettingsLayout>
            <div class="flex flex-col space-y-6">
                <HeadingSmall title="Etiquetas" description="Crie etiquetas para agrupar as suas tarefas e filtrar a lista" />

                <!-- Nova etiqueta -->
                <form class="space-y-4" @submit.prevent="createTag">
                    <div class="grid gap-2">
                        <Label for="tag-name-new">Nome da nova etiqueta</Label>
                        <Input id="tag-name-new" v-model="createForm.name" maxlength="30" required placeholder="Ex.: Trabalho" :disabled="atLimit" />
                        <InputError :message="createForm.errors.name" />
                    </div>

                    <div>
                        <TagColorPicker v-model="createForm.color" :colors="colors" name="tag-color-new" legend="Cor" />
                        <InputError class="mt-2" :message="createForm.errors.color" />
                    </div>

                    <div class="flex items-center gap-4">
                        <Button type="submit" :disabled="createForm.processing || atLimit">
                            <LoaderCircle v-if="createForm.processing" class="h-4 w-4 animate-spin" aria-hidden="true" />
                            Adicionar etiqueta
                        </Button>
                        <p v-if="atLimit" class="text-sm text-muted-foreground">Atingiu o limite de {{ maxTags }} etiquetas.</p>
                    </div>
                </form>

                <!-- Etiquetas existentes -->
                <p v-if="tags.length === 0" class="text-sm text-muted-foreground">Ainda não tem etiquetas.</p>

                <ul v-else class="divide-y rounded-md border">
                    <li v-for="tag in tags" :key="tag.id" class="p-3">
                        <form v-if="editingId === tag.id" class="space-y-4" @submit.prevent="saveEdit(tag)" @keydown.esc="cancelEdit(tag)">
                            <div class="grid gap-2">
                                <Label :for="`tag-name-${tag.id}`">Nome</Label>
                                <Input :id="`tag-name-${tag.id}`" v-model="editForm.name" maxlength="30" required />
                                <InputError :message="editForm.errors.name" />
                            </div>

                            <div>
                                <TagColorPicker v-model="editForm.color" :colors="colors" :name="`tag-color-${tag.id}`" legend="Cor" />
                                <InputError class="mt-2" :message="editForm.errors.color" />
                            </div>

                            <div class="flex gap-2">
                                <Button type="submit" size="sm" :disabled="editForm.processing">
                                    <LoaderCircle v-if="editForm.processing" class="h-4 w-4 animate-spin" aria-hidden="true" />
                                    Guardar
                                </Button>
                                <Button type="button" size="sm" variant="outline" @click="cancelEdit(tag)">Cancelar</Button>
                            </div>
                        </form>

                        <div v-else class="flex items-center justify-between gap-3">
                            <div class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1">
                                <TagChip :tag="tag" />
                                <span class="text-sm text-muted-foreground">{{ taskCount(tag) }}</span>
                            </div>
                            <div class="flex shrink-0 gap-1">
                                <Button
                                    :id="`tag-edit-${tag.id}`"
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    :aria-label="`Editar a etiqueta ${tag.name}`"
                                    @click="startEdit(tag)"
                                >
                                    Editar
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    class="text-red-600 hover:text-red-700 dark:text-red-400"
                                    :aria-label="`Eliminar a etiqueta ${tag.name}`"
                                    @click="askDelete(tag)"
                                >
                                    Eliminar
                                </Button>
                            </div>
                        </div>
                    </li>
                </ul>
            </div>
        </SettingsLayout>

        <!-- Confirmação de eliminação -->
        <Dialog :open="tagToDelete !== null" @update:open="(open) => !open && (tagToDelete = null)">
            <DialogContent class="max-w-sm" @close-auto-focus="onDeleteDialogClosed">
                <DialogHeader>
                    <DialogTitle>Eliminar a etiqueta "{{ deleteName }}"?</DialogTitle>
                    <DialogDescription>As tarefas que a têm continuam a existir, só deixam de ter esta etiqueta.</DialogDescription>
                </DialogHeader>
                <DialogFooter class="mt-4 flex justify-end gap-2">
                    <Button variant="outline" @click="tagToDelete = null">Cancelar</Button>
                    <Button variant="destructive" :disabled="deleting" @click="deleteTag">
                        <LoaderCircle v-if="deleting" class="h-4 w-4 animate-spin" aria-hidden="true" />
                        Eliminar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
