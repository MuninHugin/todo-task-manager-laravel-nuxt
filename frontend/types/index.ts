export type UserRole = 'admin' | 'user';

export type TaskStatus = 'pending' | 'in_progress' | 'completed';

export interface User {
    id: number;
    name: string;
    email: string;
    role: UserRole;
    blocked: boolean;
    created_at: string;
    updated_at: string;
}

export interface TaskPermissions {
    update: boolean;
    delete: boolean;
}

export interface Task {
    id: number;
    title: string;
    description: string | null;
    due_date: string | null;
    status: TaskStatus;
    user_id: number;
    user?: User;
    can: TaskPermissions;
    created_at: string;
    updated_at: string;
}

export interface PaginatedResponse<T> {
    data: T[];
    meta: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
    links: {
        first: string | null;
        last: string | null;
        prev: string | null;
        next: string | null;
    };
}

export interface ApiError {
    message: string;
    errors?: Record<string, string[]>;
}

export interface TaskFilters {
    search?: string;
    status?: TaskStatus | '';
    sort_by?: 'due_date' | 'status' | 'created_at' | 'title';
    sort_dir?: 'asc' | 'desc';
    page?: number;
    per_page?: number;
}

export interface TaskFormData {
    title: string;
    description: string;
    due_date: string;
    status: TaskStatus;
}
