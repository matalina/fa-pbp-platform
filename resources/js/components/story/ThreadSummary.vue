<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { SummaryEvent } from '@/types/characters';

defineProps<{ events: SummaryEvent[]; subject: string }>();
</script>

<template>
    <details class="group w-full text-[14px]">
        <summary
            class="inline-flex min-h-9 cursor-pointer items-center text-[13px] font-semibold text-link"
            :aria-label="`What happens in ${subject}`"
        >
            What happens ({{ events.length }})
        </summary>
        <ul class="m-0 mt-1 flex flex-col gap-1 pl-5">
            <li v-for="(e, i) in events" :key="i">
                {{ e.text }}
                <Link
                    v-if="e.url"
                    :href="e.url"
                    class="text-[13px] whitespace-nowrap"
                    :aria-label="`Read the post: ${e.text}`"
                    >Read</Link
                >
            </li>
        </ul>
        <p class="m-0 mt-1 text-[12px] text-subtle">
            Summarised by AI from the posts; the posts are the real story.
        </p>
    </details>
</template>
