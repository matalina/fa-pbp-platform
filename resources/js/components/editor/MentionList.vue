<script setup lang="ts">
import type { Mentions } from '@/composables/useMentions';

/**
 * The @mention suggestions under a text box (see useMentions).
 */
defineProps<{ mentions: Mentions }>();
</script>

<template>
    <div class="relative">
        <ul
            v-show="mentions.open.value"
            :id="mentions.listId"
            role="listbox"
            aria-label="People to mention"
            class="absolute inset-x-0 top-1 z-40 m-0 max-h-72 list-none overflow-y-auto rounded border border-line bg-surface p-1 shadow-lg sm:right-auto sm:w-96"
        >
            <li
                v-for="(item, index) in mentions.results.value"
                :id="mentions.optionId(index)"
                :key="`${item.kind}${item.id}`"
                role="option"
                :aria-selected="index === mentions.active.value"
                class="flex min-h-11 cursor-pointer flex-col justify-center rounded px-3 py-1"
                :class="
                    index === mentions.active.value
                        ? 'bg-chip text-ink'
                        : 'text-ink hover:bg-chip'
                "
                @mousedown.prevent="mentions.pick(item)"
            >
                <span class="font-semibold">{{ item.name }}</span>
                <span class="text-xs text-subtle">{{ item.detail }}</span>
            </li>
        </ul>
    </div>
</template>
