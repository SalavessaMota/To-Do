<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';

/**
 * Confirmação de eliminação de uma tarefa, usada nas páginas com listas.
 */
defineProps<{
    deleting?: boolean;
}>();

const open = defineModel<boolean>('open', { required: true });

defineEmits<{
    (e: 'confirm'): void;
    (e: 'cancel'): void;
}>();
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-w-sm">
            <DialogHeader>
                <DialogTitle>Confirmar eliminação</DialogTitle>
                <DialogDescription>Tem a certeza que deseja eliminar esta tarefa?</DialogDescription>
            </DialogHeader>
            <DialogFooter class="mt-4 flex justify-end space-x-2">
                <Button variant="outline" @click="$emit('cancel')">Cancelar</Button>
                <Button variant="destructive" :disabled="deleting" @click="$emit('confirm')">Eliminar</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
