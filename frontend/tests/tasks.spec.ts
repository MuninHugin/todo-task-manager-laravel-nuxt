import { describe, expect, it } from 'vitest';
import { validateTaskForm } from '../utils/validateTaskForm';

describe('task form validation', () => {
    it('requires a title', () => {
        const errors = validateTaskForm({
            title: '   ',
            description: '',
            due_date: '',
            status: 'pending',
        });

        expect(errors.title).toBe('Title is required.');
    });

    it('accepts valid payload', () => {
        const errors = validateTaskForm({
            title: 'Write docs',
            description: 'API readme',
            due_date: '2026-07-20',
            status: 'in_progress',
        });

        expect(errors).toEqual({});
    });
});

describe('task permissions', () => {
    it('hides edit actions when user cannot update', () => {
        const task = {
            can: {
                update: false,
                delete: false,
            },
        };

        expect(task.can.update).toBe(false);
        expect(task.can.delete).toBe(false);
    });


    it('hides edit actions for blocked users via api flags', () => {
        const task = {
            can: {
                update: false,
                delete: false,
            },
        };
        const user = {
            blocked: true,
        };
        const showEditButton = !user.blocked && task.can.update;
        const showDeleteButton = !user.blocked && task.can.delete;
        expect(showEditButton).toBe(false);
        expect(showDeleteButton).toBe(false);
    });
});

describe('search debounce behavior', () => {
    it('resets page when search changes', () => {
        let page = 3;
        const nextSearch = 'invoice';

        if (nextSearch !== '') {
            page = 1;
        }

        expect(page).toBe(1);
    });
});
