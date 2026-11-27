<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import SiteFooter from '@/components/theme/SiteFooter.vue';
import SiteHeader from '@/components/theme/SiteHeader.vue';
import { Toaster } from '@/components/ui/sonner';
import type { User } from '@/types';

const page = usePage<{ auth: { user: User | null } }>();
const waiting = computed(
    () =>
        page.props.auth.user !== null &&
        page.props.auth.user.approval_status === 'pending',
);
</script>

<template>
    <div class="flex min-h-svh flex-col bg-ground text-ink">
        <SiteHeader />
        <div
            v-if="waiting"
            role="status"
            class="border-b border-line bg-amber-bg text-amber-ink"
        >
            <p class="mx-auto max-w-[1240px] px-4 py-3 text-sm sm:px-6">
                Your account is waiting for staff approval. Until then you can
                read members-only areas and start a character as a draft.
            </p>
        </div>
        <main
            id="main"
            tabindex="-1"
            class="mx-auto w-full max-w-[1240px] flex-1 px-4 pt-6 pb-16 focus:outline-none sm:px-6 sm:pt-8"
        >
            <slot />
        </main>
        <SiteFooter />
        <Toaster />
    </div>
</template>
