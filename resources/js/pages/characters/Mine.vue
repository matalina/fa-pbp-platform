<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import CharacterCard from '@/components/characters/CharacterCard.vue';
import PageHead from '@/components/PageHead.vue';
import type { CharacterSummary } from '@/types/characters';

defineProps<{ characters: CharacterSummary[]; canSubmit: boolean }>();
</script>

<template>
    <PageHead title="Your characters" />

    <div class="flex flex-col gap-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div class="flex flex-col gap-2">
                <h1
                    class="fa-heading m-0 text-[36px] leading-none sm:text-[44px]"
                >
                    Your characters
                </h1>
                <p class="m-0 max-w-[70ch] text-subtle">
                    Drafts and characters waiting for approval show only to you
                    and staff.
                    <template v-if="!canSubmit"
                        >You can start a draft now and submit it once staff
                        approve your account.</template
                    >
                </p>
            </div>
            <Link
                href="/characters/new"
                class="flex min-h-11 items-center rounded bg-action px-4 text-sm font-semibold text-white no-underline hover:text-white"
                >New character</Link
            >
        </div>

        <p
            v-if="characters.length === 0"
            class="m-0 rounded border border-line bg-surface p-5 text-subtle"
        >
            You have no characters yet.
        </p>
        <ul
            v-else
            class="m-0 grid list-none gap-3 p-0 sm:grid-cols-2 lg:grid-cols-3"
        >
            <CharacterCard
                v-for="c in characters"
                :key="c.id"
                :character="c"
                show-status
            />
        </ul>
    </div>
</template>
