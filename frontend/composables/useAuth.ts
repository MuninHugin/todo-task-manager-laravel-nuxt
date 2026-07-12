import type { User } from '~/types';
import { ApiRequestError } from '~/composables/useApi';

export const useAuth = () => {
    const user = useState<User | null>('auth-user', () => null);
    const loading = useState('auth-loading', () => false);
    const { ensureCsrfCookie, request } = useApi();

    const fetchUser = async (): Promise<User | null> => {
        if (import.meta.server) {
            return null;
        }

        loading.value = true;

        try {
            const currentUser = await request<User>('/api/user');
            user.value = currentUser;

            return currentUser;
        } catch (error) {
            if (error instanceof ApiRequestError && error.status === 401) {
                user.value = null;

                return null;
            }

            throw error;
        } finally {
            loading.value = false;
        }
    };

    const login = async (email: string, password: string): Promise<void> => {
        loading.value = true;

        try {
            await ensureCsrfCookie();
            const response = await request<{ user: User }>('/api/auth/login', {
                method: 'POST',
                body: { email, password },
            });

            user.value = response.user;
        } finally {
            loading.value = false;
        }
    };

    const logout = async (): Promise<void> => {
        loading.value = true;

        try {
            await request('/api/auth/logout', { method: 'POST' });
        } catch (error) {
            if (!(error instanceof ApiRequestError) || error.status !== 401) {
                throw error;
            }
        } finally {
            user.value = null;
            loading.value = false;
        }
    };

    const isAuthenticated = computed(() => user.value !== null);

    return {
        user,
        loading,
        isAuthenticated,
        fetchUser,
        login,
        logout,
    };
};
