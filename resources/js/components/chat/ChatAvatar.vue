<script setup lang="ts">
import type { ChatSpeaker } from '@/types/chat';

/**
 * A small 2:3 avatar (the site's avatar shape), or initials in the
 * speaker's colour.
 */
withDefaults(defineProps<{ who: ChatSpeaker; size?: 'sm' | 'md' }>(), {
    size: 'md',
});
</script>

<template>
    <span
        class="flex flex-none items-center justify-center overflow-hidden rounded font-display font-bold"
        :class="[
            size === 'sm' ? 'h-12 w-8 text-sm' : 'h-15 w-10 text-base',
            who.kind === 'account' || who.kind === 'bot'
                ? 'bg-brand text-white'
                : 'fa-ct bg-chip',
        ]"
        :style="who.style"
        aria-hidden="true"
    >
        <img
            v-if="who.avatar"
            :src="who.avatar"
            alt=""
            class="h-full w-full object-contain"
            loading="lazy"
        />
        <template v-else>{{ who.initials }}</template>
    </span>
</template>
