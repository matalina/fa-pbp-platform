<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import CharacterCard from '@/components/characters/CharacterCard.vue';
import PageLinks from '@/components/forums/PageLinks.vue';
import PageHead from '@/components/PageHead.vue';
import type { CharacterSummary } from '@/types/characters';
import type { Pagination } from '@/types/forums';

const props = defineProps<{
    characters: CharacterSummary[];
    pagination: Pagination;
    filters: { q: string; show: 'active' | 'retired' | 'all' };
    canCreate: boolean;
}>();

const q = ref(props.filters.q);
const show = ref(props.filters.show);

function search(): void {
    router.get(
        '/characters',
        {
            q: q.value || undefined,
            show: show.value === 'active' ? undefined : show.value,
        },
        { preserveState: true, preserveScroll: true },
    );
}

const links = [
    { href: '/characters/statistics', label: 'Character statistics' },
    { href: '/characters/gods', label: 'Claimed gods' },
];
</script>

<template>
    <PageHead
        title="Characters"
        description="Every character in The First Age, with their profiles and stories."
    />

    <div class="flex flex-col gap-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div class="flex flex-col gap-2">
                <h1
                    class="fa-heading m-0 text-[36px] leading-none sm:text-[44px]"
                >
                    Characters
                </h1>
                <p class="m-0 text-subtle">
                    {{ pagination.total.toLocaleString() }}
                    {{ pagination.total === 1 ? 'character' : 'characters' }}
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Link
                    v-for="link in links"
                    :key="link.href"
                    :href="link.href"
                    class="flex min-h-11 items-center rounded border border-line bg-surface px-4 text-sm font-semibold text-ink no-underline"
                    >{{ link.label }}</Link
                >
                <Link
                    v-if="canCreate"
                    href="/characters/mine"
                    class="flex min-h-11 items-center rounded border border-line bg-surface px-4 text-sm font-semibold text-ink no-underline"
                    >Your characters</Link
                >
                <Link
                    v-if="canCreate"
                    href="/characters/new"
                    class="flex min-h-11 items-center rounded bg-action px-4 text-sm font-semibold text-white no-underline hover:text-white"
                    >New character</Link
                >
            </div>
        </div>

        <form
            role="search"
            class="flex flex-wrap items-end gap-3"
            @submit.prevent="search"
        >
            <div class="flex min-w-0 flex-[1_1_240px] flex-col gap-1.5">
                <label
                    for="character-search"
                    class="text-[13px] font-semibold text-subtle"
                    >Find a character</label
                >
                <input
                    id="character-search"
                    v-model="q"
                    type="search"
                    class="min-h-11 rounded border border-line bg-ground px-3 text-ink"
                />
            </div>
            <div class="flex flex-col gap-1.5">
                <label
                    for="character-show"
                    class="text-[13px] font-semibold text-subtle"
                    >Show</label
                >
                <select
                    id="character-show"
                    v-model="show"
                    class="min-h-11 rounded border border-line bg-ground px-3 text-ink"
                    @change="search"
                >
                    <option value="active">In play</option>
                    <option value="retired">Retired and deceased</option>
                    <option value="all">Everyone</option>
                </select>
            </div>
            <button
                type="submit"
                class="min-h-11 rounded border border-line bg-surface px-4 font-semibold"
            >
                Search
            </button>
        </form>

        <p
            v-if="characters.length === 0"
            class="m-0 rounded border border-line bg-surface p-5 text-subtle"
        >
            No characters match.
        </p>
        <ul
            v-else
            class="m-0 grid list-none gap-3 p-0 sm:grid-cols-2 lg:grid-cols-3"
        >
            <CharacterCard v-for="c in characters" :key="c.id" :character="c" />
        </ul>

        <PageLinks :pagination="pagination" label="Pages of characters" />
    </div>
</template>
