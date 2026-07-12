<template>
    <form @submit.prevent="handleSubmit">
        <div class="form-group flex-col">
            <label for="title">Заголовок</label>
            <input id="title" v-model="form.title" />
            <span v-if="errors.title" class="error-text">{{ errors.title }}</span>
        </div>

        <div class="form-group flex-col">
            <label for="description">Описание</label>
            <textarea id="description" v-model="form.description" rows="3" maxlength="5000" />
            <span v-if="errors.description" class="error-text">{{ errors.description }}</span>
        </div>

        <div class="form-group flex-col">
            <label for="due_date">Срок до</label>
            <input id="due_date" v-model="form.due_date" type="date" />
            <span v-if="errors.due_date" class="error-text">{{ errors.due_date }}</span>
        </div>

        <div class="form-group flex-col">
            <label for="status">Статус</label>
            <select id="status" v-model="form.status" required>
                <option value="pending">В ожидании</option>
                <option value="in_progress">В процессе</option>
                <option value="completed">Завершено</option>
            </select>
            <span v-if="errors.status" class="error-text">{{ errors.status }}</span>
        </div>

        <div style="display: flex; gap: 0.75rem; justify-content: flex-end">
            <button v-if="showCancel" class="btn btn-secondary" type="button" @click="$emit('cancel')">
                Отмена
            </button>
            <button class="btn btn-primary" type="submit" :disabled="submitting">
                <span v-if="submitting" class="spinner" />
                <span>{{ submitting ? 'Сохранение...' : submitLabel }}</span>
            </button>
        </div>
    </form>
</template>

<script setup lang="ts">
import type { TaskFormData, TaskStatus } from '~/types';

const props = withDefaults(
    defineProps<{
        initialValues?: Partial<TaskFormData>;
        submitLabel?: string;
        showCancel?: boolean;
        submitting?: boolean;
        serverErrors?: Record<string, string[]>;
    }>(),
    {
        initialValues: () => ({}),
        submitLabel: 'Сохранить изменения',
        showCancel: false,
        submitting: false,
        serverErrors: () => ({}),
    },
);

const emit = defineEmits<{
    submit: [payload: TaskFormData];
    cancel: [];
}>();

const form = reactive<TaskFormData>({
    title: props.initialValues.title ?? '',
    description: props.initialValues.description ?? '',
    due_date: props.initialValues.due_date ?? '',
    status: (props.initialValues.status ?? 'pending') as TaskStatus,
});

const errors = computed(() => {
    const merged: Record<string, string> = {};

    for (const [key, messages] of Object.entries(props.serverErrors)) {
        merged[key] = messages[0] ?? '';
    }

    return merged;
});

watch(
    () => props.initialValues,
    (values) => {
        form.title = values.title ?? '';
        form.description = values.description ?? '';
        form.due_date = values.due_date ?? '';
        form.status = (values.status ?? 'pending') as TaskStatus;
    },
    { deep: true },
);

const handleSubmit = (): void => {
    emit('submit', {
        title: form.title.trim(),
        description: form.description.trim(),
        due_date: form.due_date,
        status: form.status,
    });
};
</script>
