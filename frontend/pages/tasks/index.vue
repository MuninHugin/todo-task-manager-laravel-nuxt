<template>
    <div class="container">
        <header style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem">
            <div>
                <h1 style="margin: 0">Задачи</h1>
                <p v-if="user" style="margin: 0.25rem 0 0; color: #64748b">
                    Вы авторизованы как {{ user.name }}
                    <span v-if="user.role === 'admin'">(admin)</span>
                    <span v-if="user.blocked">(blocked)</span>
                </p>
            </div>
            <button class="btn btn-secondary" type="button" :disabled="authLoading" @click="handleLogout">
                Выйти
            </button>
        </header>

        <div v-if="user?.blocked" class="alert alert-error" style="margin-bottom: 1.5rem">
            У вас ограниченный доступ. Вы можете просматривать задачи, но без редактирования и удаления.
        </div>

        <div class="card" style="margin-bottom: 1.5rem">
            <h2 style="margin-top: 0">Создать задачу</h2>
            <div v-if="createError" class="alert alert-error">{{ createError }}</div>
            <TaskForm
                submit-label="Создать задачу"
                :submitting="creating"
                :server-errors="createFieldErrors"
                @submit="handleCreate"
            />
        </div>

        <div class="card">
            <div class="toolbar form-group">
                <input
                    v-model="searchInput"
                    class="flex-1"
                    type="search"
                    placeholder="Поиск по задачам..."
                    style="min-width: 220px"
                />

                <select v-model="filters.status" class="flex-1">
                    <option value="">Все статусы</option>
                    <option value="pending">В ожидании</option>
                    <option value="in_progress">В процессе</option>
                    <option value="completed">Завершенные</option>
                </select>

                <select v-model="filters.sort_by" class="flex-1">
                    <option value="created_at">Сортировка по дате создания</option>
                    <option value="due_date">Сортировка по дате окончания</option>
                    <option value="status">Сортировка по статусу</option>
                    <option value="title">Сортировка по заголовку</option>
                </select>

                <select v-model="filters.sort_dir" class="flex-1">
                    <option value="desc">По убыванию</option>
                    <option value="asc">По возрастанию</option>
                </select>
            </div>

            <div v-if="listError" class="alert alert-error">{{ listError }}</div>

            <div v-if="loading" style="display: flex; justify-content: center; padding: 2rem">
                <span class="spinner" />
            </div>

            <div v-else-if="tasks.length === 0" class="empty-state">
                <p>Задач не найдено.</p>
                <p>Попробуйте настроить фильтры или создать новую задачу.</p>
            </div>

            <div v-else>
                <article v-for="task in tasks" :key="task.id" class="task-item">
                    <div>
                        <h3 style="margin: 0">{{ task.title }}</h3>
                        <p v-if="task.description" style="margin: 0.5rem 0 0; color: #475569">{{ task.description }}</p>
                        <div class="task-meta">
                            <span :class="['badge', `badge-${task.status}`]">{{ task.status.replace('_', ' ') }}</span>
                            <span v-if="task.due_date">до: {{ task.due_date }}</span>
                            <span v-if="user?.role === 'admin' && task.user">Пользователь: {{ task.user.name }}</span>
                        </div>
                    </div>

                    <div style="display: flex; gap: 0.5rem; align-items: flex-start">
                        <button
                            v-if="task.can.update"
                            class="btn btn-secondary"
                            type="button"
                            @click="openEdit(task)"
                        >
                            Редактировать
                        </button>
                    </div>
                </article>
            </div>

            <div v-if="pagination.last_page > 1" class="pagination">
                <button
                    class="btn btn-secondary"
                    type="button"
                    :disabled="pagination.current_page <= 1 || loading"
                    @click="goToPage(pagination.current_page - 1)"
                >&larr;</button>
                <span>Страница {{ pagination.current_page }} из {{ pagination.last_page }}</span>
                <button
                    class="btn btn-secondary"
                    type="button"
                    :disabled="pagination.current_page >= pagination.last_page || loading"
                    @click="goToPage(pagination.current_page + 1)"
                >&rarr;</button>
            </div>
        </div>

        <TaskModal
            :open="editModalOpen"
            title="Редактировать задачу"
            submit-label="Сохранить"
            :initial-values="editingTask ?? undefined"
            :submitting="updating"
            :deleting="deleting"
            :show-delete="editingTaskCanDelete"
            :error-message="editError"
            :server-errors="editFieldErrors"
            @close="closeEdit"
            @submit="handleUpdate"
            @delete="handleDelete"
        />
    </div>
</template>

<script setup lang="ts">
import { ApiRequestError } from '~/composables/useApi';
import type { Task, TaskFilters, TaskFormData } from '~/types';

definePageMeta({
    middleware: 'auth',
});

const route = useRoute();
const router = useRouter();
const { user, loading: authLoading, logout } = useAuth();
const { list, create, update, remove } = useTasks();

const tasks = ref<Task[]>([]);
const loading = ref(false);
const creating = ref(false);
const updating = ref(false);
const deleting = ref(false);
const listError = ref('');
const createError = ref('');
const editError = ref('');
const createFieldErrors = ref<Record<string, string[]>>({});
const editFieldErrors = ref<Record<string, string[]>>({});

const searchInput = ref(String(route.query.search ?? ''));
const filters = reactive<TaskFilters>({
    search: String(route.query.search ?? ''),
    status: (route.query.status as TaskFilters['status']) ?? '',
    sort_by: (route.query.sort_by as TaskFilters['sort_by']) ?? 'created_at',
    sort_dir: (route.query.sort_dir as TaskFilters['sort_dir']) ?? 'desc',
    page: Number(route.query.page ?? 1),
    per_page: 10,
});

const pagination = reactive({
    current_page: 1,
    last_page: 1,
    per_page: 10,
    total: 0,
});

const editModalOpen = ref(false);
const editingTask = ref<Task | null>(null);
const editingTaskCanDelete = computed(() => editingTask.value?.can.delete ?? false);

let searchDebounceTimer: ReturnType<typeof setTimeout> | null = null;

const syncQueryToUrl = async (): Promise<void> => {
    const query: Record<string, string> = {};

    if (filters.search) {
        query.search = filters.search;
    }

    if (filters.status) {
        query.status = filters.status;
    }

    if (filters.sort_by && filters.sort_by !== 'created_at') {
        query.sort_by = filters.sort_by;
    }

    if (filters.sort_dir && filters.sort_dir !== 'desc') {
        query.sort_dir = filters.sort_dir;
    }

    if (filters.page && filters.page > 1) {
        query.page = String(filters.page);
    }

    await router.replace({ query });
};

const fetchTasks = async (): Promise<void> => {
    loading.value = true;
    listError.value = '';

    try {
        const response = await list(filters);
        tasks.value = response.data;
        pagination.current_page = response.meta.current_page;
        pagination.last_page = response.meta.last_page;
        pagination.per_page = response.meta.per_page;
        pagination.total = response.meta.total;
    } catch (error) {
        if (error instanceof ApiRequestError && error.status === 401) {
            await router.push('/login');

            return;
        }

        listError.value = error instanceof ApiRequestError ? error.message : 'Failed to load tasks.';
    } finally {
        loading.value = false;
    }
};

watch(searchInput, (value) => {
    if (searchDebounceTimer) {
        clearTimeout(searchDebounceTimer);
    }

    searchDebounceTimer = setTimeout(async () => {
        filters.search = value;
        filters.page = 1;
        await syncQueryToUrl();
        await fetchTasks();
    }, 300);
});

watch(
    () => [filters.status, filters.sort_by, filters.sort_dir],
    async () => {
        filters.page = 1;
        await syncQueryToUrl();
        await fetchTasks();
    },
);

const goToPage = async (page: number): Promise<void> => {
    filters.page = page;
    await syncQueryToUrl();
    await fetchTasks();
};

const handleCreate = async (payload: TaskFormData): Promise<void> => {
    creating.value = true;
    createError.value = '';
    createFieldErrors.value = {};

    try {
        await create(payload);
        await fetchTasks();
    } catch (error) {
        if (error instanceof ApiRequestError) {
            createFieldErrors.value = error.errors ?? {};
            createError.value = error.message;
        } else {
            createError.value = 'Ошибка при создании задачи.';
        }
    } finally {
        creating.value = false;
    }
};

const openEdit = (task: Task): void => {
    editingTask.value = {
        ...task,
        description: task.description ?? '',
        due_date: task.due_date ?? '',
    };
    editError.value = '';
    editFieldErrors.value = {};
    editModalOpen.value = true;
};

const closeEdit = (): void => {
    editModalOpen.value = false;
    editingTask.value = null;
};

const handleUpdate = async (payload: TaskFormData): Promise<void> => {
    if (!editingTask.value) {
        return;
    }

    updating.value = true;
    editError.value = '';
    editFieldErrors.value = {};

    try {
        await update(editingTask.value.id, payload);
        closeEdit();
        await fetchTasks();
    } catch (error) {
        if (error instanceof ApiRequestError) {
            editFieldErrors.value = error.errors ?? {};
            editError.value = error.message;
        } else {
            editError.value = 'Failed to update task.';
        }
    } finally {
        updating.value = false;
    }
};

const handleDelete = async (): Promise<void> => {
    if (!editingTask.value) {
        return;
    }

    deleting.value = true;
    editError.value = '';

    try {
        await remove(editingTask.value.id);
        closeEdit();
        await fetchTasks();
    } catch (error) {
        editError.value = error instanceof ApiRequestError ? error.message : 'Ошибка в процессе удаления.';
    } finally {
        deleting.value = false;
    }
};

const handleLogout = async (): Promise<void> => {
    await logout();
    await router.push('/login');
};

onMounted(fetchTasks);
</script>
