import { useToast } from '@/components/ui/toast/use-toast';
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';

/**
 * Ações sobre tarefas partilhadas pelas páginas com listas (início e lista de tarefas):
 * concluir e eliminar com confirmação.
 */
export function useTaskActions() {
    const { toast } = useToast();

    const showDeleteModal = ref(false);
    const taskToDelete = ref<number | null>(null);
    const deleting = ref(false);

    function toggleTask(id: number) {
        router.patch(
            route('tasks.toggle', id),
            {},
            {
                preserveScroll: true,
                onError: () => toast({ title: 'Não foi possível atualizar a tarefa.', variant: 'destructive' }),
            },
        );
    }

    function openDeleteModal(id: number) {
        taskToDelete.value = id;
        showDeleteModal.value = true;
    }

    function cancelDelete() {
        taskToDelete.value = null;
        showDeleteModal.value = false;
    }

    function confirmDelete() {
        if (taskToDelete.value === null || deleting.value) return;

        router.delete(route('tasks.destroy', taskToDelete.value), {
            preserveScroll: true,
            onStart: () => (deleting.value = true),
            // O aviso só aparece depois de o servidor confirmar a eliminação
            onSuccess: () => toast({ title: 'Tarefa eliminada!', description: 'A tarefa foi removida da sua lista.' }),
            onError: () => toast({ title: 'Não foi possível eliminar a tarefa.', variant: 'destructive' }),
            onFinish: () => {
                deleting.value = false;
                cancelDelete();
            },
        });
    }

    return { toggleTask, showDeleteModal, deleting, openDeleteModal, cancelDelete, confirmDelete };
}
