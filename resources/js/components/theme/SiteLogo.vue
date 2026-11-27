<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AscendancyMark from '@/components/theme/AscendancyMark.vue';

withDefaults(defineProps<{ size?: 'sm' | 'md' | 'lg' }>(), { size: 'md' });
</script>

<template>
    <Link
        href="/"
        aria-label="The First Age home"
        class="flex items-center gap-2 text-ink no-underline hover:text-ink"
    >
        <AscendancyMark
            :size="size === 'lg' ? 56 : 44"
            :class="{
                'size-9 sm:size-11': size === 'md',
                'size-8': size === 'sm',
                'size-14': size === 'lg',
            }"
        />
        <span
            class="font-wordmark leading-none tracking-[0.02em] whitespace-nowrap"
            :class="{
                'text-[22px] sm:text-[28px]': size === 'md',
                'text-xl': size === 'sm',
                'text-[32px] sm:text-[40px]': size === 'lg',
            }"
            >THE FIRST AGE</span
        >
    </Link>
</template>
