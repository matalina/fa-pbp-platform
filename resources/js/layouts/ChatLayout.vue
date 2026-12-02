<script setup lang="ts">
import PreviewBanner from '@/components/theme/PreviewBanner.vue';
import SiteHeader from '@/components/theme/SiteHeader.vue';
import { Toaster } from '@/components/ui/sonner';

/**
 * Chat fills the window under the header: no footer, no page width
 * limit, so the message list scrolls on its own.
 */
</script>

<template>
    <div class="flex h-svh flex-col bg-ground text-ink">
        <SiteHeader />
        <PreviewBanner />
        <main
            id="main"
            tabindex="-1"
            class="flex min-h-0 flex-1 flex-col focus:outline-none"
        >
            <slot />
        </main>
        <Toaster />
    </div>
</template>
