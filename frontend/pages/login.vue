<template>
    <div class="container">
        <div class="card" style="max-width: 420px; margin: 4rem auto">
            <h1 style="margin-top: 0">Вход</h1>
            <p style="color: #64748b; margin-bottom: 1.5rem">Авторизуйтесь для просмотра и управления задачами</p>

            <div v-if="generalError" class="alert alert-error">{{ generalError }}</div>

            <form @submit.prevent="handleSubmit">
                <div class="form-group  flex-col">
                    <label for="email">Email</label>
                    <input
                        id="email"
                        v-model="email"
                        type="email"
                        autocomplete="email"
                        required
                    />
                    <span v-if="fieldErrors.email" class="error-text">{{ fieldErrors.email[0] }}</span>
                </div>

                <div class="form-group  flex-col">
                    <label for="password">Пароль</label>
                    <input
                        id="password"
                        v-model="password"
                        type="password"
                        autocomplete="current-password"
                        required
                    />
                    <span v-if="fieldErrors.password" class="error-text">{{ fieldErrors.password[0] }}</span>
                </div>

                <button class="btn btn-primary" type="submit" :disabled="loading" style="width: 100%">
                    <span v-if="loading" class="spinner" />
                    <span>{{ loading ? 'Авторизация...' : 'Вход' }}</span>
                </button>
            </form>

            <p style="margin-top: 1.5rem; font-size: 0.875rem; color: #64748b">
                Тестовые аккаунты: admin@example.com / user@example.com (пароль: password) / user2@example.com (пароль: password)
            </p>
        </div>
    </div>
</template>

<script setup lang="ts">
import { ApiRequestError } from '~/composables/useApi';

definePageMeta({
    middleware: 'guest',
});

const email = ref('user@example.com');
const password = ref('password');
const loading = ref(false);
const generalError = ref('');
const fieldErrors = ref<Record<string, string[]>>({});

const { login } = useAuth();
const router = useRouter();

const handleSubmit = async (): Promise<void> => {
    loading.value = true;
    generalError.value = '';
    fieldErrors.value = {};

    try {
        await login(email.value, password.value);
        await router.push('/tasks');
    } catch (error) {
        if (error instanceof ApiRequestError) {
            if (error.errors) {
                fieldErrors.value = error.errors;
            } else {
                generalError.value = error.message;
            }
        } else {
            generalError.value = 'Не удалось авторизоваться. Попробуйте ещё раз.';
        }
    } finally {
        loading.value = false;
    }
};
</script>
