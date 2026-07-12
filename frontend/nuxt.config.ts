export default defineNuxtConfig({
    ssr: false,
    devtools: { enabled: true },
    runtimeConfig: {
        public: {
            apiBase: process.env.NUXT_PUBLIC_API_BASE || 'http://localhost:8000',
        },
    },
    css: ['~/assets/css/main.css'],
    compatibilityDate: '2025-07-11',
});
