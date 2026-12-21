<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';

const props = defineProps({
    status: { type: Number, default: 500 },
});

const messages = {
    403: { title: 'Access denied', text: "You don't have permission to view this page." },
    404: { title: 'Page not found', text: "The page you're looking for doesn't exist or has been moved." },
    500: { title: 'Something went wrong', text: 'We hit an unexpected error on our side. Please try again in a moment.' },
    503: { title: 'Back in a moment', text: 'SmartBooking is briefly down for maintenance. Please try again shortly.' },
};

const copy = computed(() => messages[props.status] ?? messages[500]);

const goBack = () => window.history.back();
</script>

<template>
    <Head :title="`${status} - ${copy.title}`" />

    <div class="min-h-screen bg-slate-50 flex items-center justify-center px-4 py-12 relative overflow-hidden">
        <div class="fixed inset-0 z-0 pointer-events-none bg-dot-grid opacity-60"></div>

        <div class="relative z-10 w-full max-w-md text-center">
            <Link href="/" class="inline-flex w-14 h-14 rounded-2xl bg-gradient-to-tr from-brand-600 to-indigo-500 items-center justify-center text-white shadow-lg shadow-brand-500/25 mb-8" aria-label="SmartBooking home">
                <ApplicationLogo class="w-7 h-7 text-white" />
            </Link>

            <p class="text-7xl sm:text-8xl font-display font-extrabold tracking-tight text-transparent bg-clip-text bg-gradient-to-r from-brand-600 to-indigo-500">
                {{ status }}
            </p>
            <h1 class="mt-4 text-2xl font-display font-bold text-slate-900 tracking-tight">{{ copy.title }}</h1>
            <p class="mt-2 text-sm text-slate-500 leading-relaxed">{{ copy.text }}</p>

            <div class="mt-8 flex flex-col sm:flex-row items-center justify-center gap-3">
                <Link
                    href="/"
                    class="w-full sm:w-auto px-6 py-2.5 rounded-xl bg-slate-900 text-white text-sm font-semibold hover:bg-brand-600 shadow-md shadow-slate-900/10 transition-colors"
                >
                    Back to home
                </Link>
                <button
                    type="button"
                    @click="goBack"
                    class="w-full sm:w-auto px-6 py-2.5 rounded-xl bg-white border border-slate-200 text-slate-700 text-sm font-semibold hover:bg-slate-50 transition-colors"
                >
                    Go back
                </button>
            </div>
        </div>
    </div>
</template>
