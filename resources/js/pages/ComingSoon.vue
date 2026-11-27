<script setup lang="ts">
import PageHead from '@/components/PageHead.vue';
import AscendancyMark from '@/components/theme/AscendancyMark.vue';

defineProps<{ title: string; description: string }>();
</script>

<template>
    <PageHead :title="title" :description="description" />

    <div class="flex flex-col gap-4">
        <p class="fa-kicker">Coming soon</p>
        <h1
            class="font-display text-[44px] leading-none font-bold tracking-[0.03em] uppercase"
        >
            {{ title }}
        </h1>
        <div
            class="flex items-center gap-4 rounded border border-line bg-surface p-5"
        >
            <AscendancyMark state="grey" :size="40" />
            <p class="text-[17px]">{{ description }}</p>
        </div>
    </div>
</template>
