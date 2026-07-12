export default defineNuxtPlugin(() => {
    const router = useRouter();
    const { logout } = useAuth();

    const handleUnauthorized = async (): Promise<void> => {
        await logout();
        await router.push('/login');
    };

    return {
        provide: {
            handleUnauthorized,
        },
    };
});
