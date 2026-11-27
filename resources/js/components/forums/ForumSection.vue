<script setup lang="ts">
import ForumRowItem from '@/components/forums/ForumRowItem.vue';
import type { ForumKind, ForumRow } from '@/types/forums';

/**
 * A boxed list of forums under an orange header, as on the forum index.
 */
defineProps<{
    title: string;
    kind?: ForumKind | null;
    forums: ForumRow[];
    headingLevel?: 'h2' | 'h3';
}>();
</script>

<template>
    <section class="overflow-hidden rounded border border-line bg-surface">
        <div
            class="flex items-center justify-between gap-3 bg-brand px-4 py-3.5 text-white sm:px-5"
        >
            <component
                :is="headingLevel ?? 'h2'"
                class="m-0 font-display text-[22px] font-bold tracking-[0.06em] uppercase"
            >
                {{ title }}
            </component>
            <span
                v-if="kind"
                class="rounded-xs border border-white/70 px-2 py-[3px] text-[11px] font-bold tracking-[0.1em]"
                >{{ kind.toUpperCase() }}</span
            >
        </div>
        <ForumRowItem v-for="forum in forums" :key="forum.id" :forum="forum" />
    </section>
</template>
