import type { TaskFormData } from '~/types';

export function validateTaskForm(form: TaskFormData): Record<string, string> {
    const errors: Record<string, string> = {};

    if (!form.title.trim()) {
        errors.title = 'Title is required.';
    }

    if (form.title.length > 255) {
        errors.title = 'Title must be 255 characters or less.';
    }

    return errors;
}
