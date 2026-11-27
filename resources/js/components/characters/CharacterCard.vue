<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { CharacterSummary } from '@/types/characters';
import { STATUS_LABELS } from '@/types/characters';

/**
 * A character in a list: avatar, name, occupation and, for members, owner.
 */
defineProps<{ character: CharacterSummary; showStatus?: boolean }>();
</script>

<template>
    <li class="flex gap-3 rounded border border-line bg-surface p-3">
        <img
            v-if="character.avatar"
            :src="character.avatar"
            alt=""
            width="48"
            height="72"
            class="aspect-[2/3] w-12 flex-none rounded bg-chip object-contain"
            loading="lazy"
        />
        <div
            v-else
            aria-hidden="true"
            class="flex aspect-[2/3] w-12 flex-none items-center justify-center rounded bg-brand font-display text-lg font-bold text-white"
        >
            {{ character.initials }}
        </div>
        <div class="flex min-w-0 flex-col gap-0.5">
            <Link
                :href="character.url"
                class="font-display text-lg leading-tight font-semibold tracking-[0.02em] break-words uppercase no-underline"
                >{{ character.name }}</Link
            >
            <span v-if="character.occupation" class="text-[13px] text-subtle">{{
                character.occupation
            }}</span>
            <span class="flex flex-wrap gap-1.5 text-xs text-subtle">
                <span v-if="showStatus || character.status === 'retired'">{{
                    STATUS_LABELS[character.status]
                }}</span>
                <span v-if="character.isDeceased">Deceased</span>
                <span v-if="character.isShared">Shared character</span>
                <span v-if="character.owner"
                    >Played by {{ character.owner.name }}</span
                >
            </span>
        </div>
    </li>
</template>
