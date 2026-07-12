import type { ApiError } from '~/types';

export class ApiRequestError extends Error {
    status: number;
    errors?: Record<string, string[]>;

    constructor(status: number, payload: ApiError) {
        super(payload.message);
        this.status = status;
        this.errors = payload.errors;
    }
}

function getCookie(name: string): string | null {
    if (!import.meta.client) {
        return null;
    }

    const match = document.cookie.match(new RegExp(`(^|; )${name}=([^;]*)`));

    return match ? decodeURIComponent(match[2]) : null;
}

export const useApi = () => {
    const config = useRuntimeConfig();

    const ensureCsrfCookie = async (): Promise<void> => {
        await $fetch('/sanctum/csrf-cookie', {
            baseURL: config.public.apiBase,
            credentials: 'include',
        });
    };

    const request = async <T>(path: string, options: Parameters<typeof $fetch<T>>[1] = {}): Promise<T> => {
        const xsrfToken = getCookie('XSRF-TOKEN');

        try {
            return await $fetch<T>(path, {
                baseURL: config.public.apiBase,
                credentials: 'include',
                ...options,
                headers: {
                    Accept: 'application/json',
                    ...(xsrfToken ? { 'X-XSRF-TOKEN': xsrfToken } : {}),
                    ...(options.headers as Record<string, string> | undefined),
                },
            });
        } catch (error: unknown) {
            const fetchError = error as {
                statusCode?: number;
                status?: number;
                data?: ApiError;
            };

            const status = fetchError.statusCode ?? fetchError.status ?? 500;
            const payload = fetchError.data ?? { message: 'Request failed.' };

            if (status === 401 && import.meta.client) {
                const { user } = useAuth();
                user.value = null;

                const route = useRoute();

                if (route.path !== '/login' && !path.endsWith('/auth/logout')) {
                    await navigateTo('/login');
                }
            }

            throw new ApiRequestError(status, payload);
        }
    };

    return {
        ensureCsrfCookie,
        request,
    };
};
