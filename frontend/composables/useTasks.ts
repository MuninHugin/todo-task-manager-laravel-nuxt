import type { PaginatedResponse, Task, TaskFilters, TaskFormData } from '~/types';

export const useTasks = () => {
    const { request } = useApi();

    const list = async (filters: TaskFilters = {}): Promise<PaginatedResponse<Task>> => {
        const query = Object.fromEntries(
            Object.entries(filters).filter(([, value]) => value !== undefined && value !== ''),
        );

        return request<PaginatedResponse<Task>>('/api/tasks', { query });
    };

    const create = async (payload: TaskFormData): Promise<Task> => {
        return request<Task>('/api/tasks', {
            method: 'POST',
            body: payload,
        });
    };

    const update = async (id: number, payload: Partial<TaskFormData>): Promise<Task> => {
        return request<Task>(`/api/tasks/${id}`, {
            method: 'PUT',
            body: payload,
        });
    };

    const remove = async (id: number): Promise<void> => {
        await request(`/api/tasks/${id}`, { method: 'DELETE' });
    };

    return {
        list,
        create,
        update,
        remove,
    };
};
