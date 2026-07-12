<template>
    <div v-if="open" class="modal-backdrop" @click.self="$emit('close')">
        <div class="modal">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem">
                <h2 style="margin: 0">{{ title }}</h2>
                <button class="btn btn-ghost" type="button" @click="$emit('close')">Закрыть</button>
            </div>

            <div v-if="errorMessage" class="alert alert-error">{{ errorMessage }}</div>

            <TaskForm
                :initial-values="initialValues"
                :submit-label="submitLabel"
                :show-cancel="true"
                :submitting="submitting"
                :server-errors="serverErrors"
                @submit="$emit('submit', $event)"
                @cancel="$emit('close')"
            />

            <div v-if="showDelete" style="margin-top: 1.5rem; border-top: 1px solid #e2e8f0; padding-top: 1rem">
                <button class="btn btn-danger" type="button" :disabled="deleting" @click="$emit('delete')">
                    <span v-if="deleting" class="spinner" />
                    <span>{{ deleting ? 'Удаление...' : 'Удалить' }}</span>
                </button>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import type { TaskFormData } from '~/types';

defineProps<{
    open: boolean;
    title: string;
    submitLabel?: string;
    initialValues?: Partial<TaskFormData>;
    submitting?: boolean;
    deleting?: boolean;
    showDelete?: boolean;
    errorMessage?: string;
    serverErrors?: Record<string, string[]>;
}>();

defineEmits<{
    close: [];
    submit: [payload: TaskFormData];
    delete: [];
}>();
</script>
