<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

/**
 * One row of the import's matching list: what the import found, the
 * character it goes with, and staff's confirm / change / set aside.
 */
export type Match = {
    id: number;
    label: string;
    status: 'auto' | 'suggested' | 'unmatched' | 'confirmed' | 'ignored';
    character: {
        id: number;
        name: string;
        url: string;
        keepName?: boolean;
    } | null;
    data: Record<string, unknown> | null;
    isChosen?: boolean;
};

const props = defineProps<{
    match: Match;
    listId: string;
    characters: { id: number; name: string; former: string | null }[];
    detail?: string | null;
    link?: string | null;
    /** Statistics rows: offer "keep its current name" for titles like Ascendancy. */
    nameToggle?: boolean;
}>();

function toggleKeepName(): void {
    if (!props.match.character) {
        return;
    }

    router.post(
        `/staff/import-review/characters/${props.match.character.id}/keep-name`,
        { keep: !props.match.character.keepName },
        { preserveScroll: true },
    );
}

const picking = ref(false);
const choice = ref('');
const error = ref<string | null>(null);

const statusLabels: Record<Match['status'], string> = {
    auto: 'Automatic',
    suggested: 'Suggested',
    unmatched: 'Not matched',
    confirmed: 'Confirmed',
    ignored: 'Set aside',
};

const statusClass = computed(
    () =>
        ({
            auto: 'bg-chip text-ink',
            suggested: 'bg-amber-bg text-amber-ink',
            unmatched: 'bg-amber-bg text-amber-ink',
            confirmed: 'bg-brand text-white',
            ignored: 'bg-chip text-subtle',
        })[props.match.status],
);

function send(
    action: 'confirm' | 'ignore' | 'reset',
    characterId?: number,
): void {
    error.value = null;
    router.post(
        `/staff/import-review/matches/${props.match.id}`,
        { action, character_id: characterId ?? null },
        {
            preserveScroll: true,
            onError: (e) => (error.value = Object.values(e)[0] ?? null),
            onSuccess: () => (picking.value = false),
        },
    );
}

function confirmChoice(): void {
    const wanted = choice.value.trim().toLowerCase();
    const found = props.characters.find(
        (c) =>
            c.name.toLowerCase() === wanted ||
            (c.former ?? '').toLowerCase() === wanted ||
            String(c.id) === wanted,
    );

    if (!found) {
        error.value = 'Pick a character from the list.';

        return;
    }

    send('confirm', found.id);
}

const small =
    'min-h-10 rounded px-3 text-[13px] font-semibold text-link hover:text-link-hover';
</script>

<template>
    <li
        class="flex flex-col gap-2 border-t border-line px-4 py-3 first:border-t-0"
    >
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
            <span
                :class="[
                    'rounded-xs px-2 py-0.5 text-[11px] font-bold tracking-[0.06em] uppercase',
                    statusClass,
                ]"
                >{{ statusLabels[match.status] }}</span
            >
            <a v-if="link" :href="link" class="font-semibold">{{
                match.label
            }}</a>
            <span v-else class="font-semibold">{{ match.label }}</span>
            <span aria-hidden="true" class="text-subtle">→</span>
            <Link v-if="match.character" :href="match.character.url">{{
                match.character.name
            }}</Link>
            <span v-else class="text-subtle">no character</span>
            <span
                v-if="match.isChosen"
                class="text-[12px] font-semibold text-subtle"
                >(the linked bio thread)</span
            >
        </div>
        <p v-if="detail" class="m-0 text-[13px] text-subtle">{{ detail }}</p>

        <div class="flex flex-wrap items-center gap-1">
            <button
                v-if="match.character && match.status !== 'confirmed'"
                type="button"
                :class="small"
                @click="send('confirm')"
            >
                Confirm
            </button>
            <button
                type="button"
                :class="small"
                :aria-expanded="picking ? 'true' : 'false'"
                @click="picking = !picking"
            >
                {{
                    match.character ? 'Another character' : 'Choose a character'
                }}
            </button>
            <button
                v-if="nameToggle && match.character"
                type="button"
                :class="small"
                :aria-pressed="match.character.keepName ? 'true' : 'false'"
                @click="toggleKeepName"
            >
                {{
                    match.character.keepName
                        ? 'Keeps its own name (use the full name)'
                        : 'Keep its own name'
                }}
            </button>
            <button
                v-if="match.status !== 'ignored'"
                type="button"
                :class="small"
                @click="send('ignore')"
            >
                Set aside
            </button>
            <button
                v-if="
                    match.status === 'confirmed' || match.status === 'ignored'
                "
                type="button"
                :class="small"
                @click="send('reset')"
            >
                Let the import decide
            </button>
        </div>

        <form
            v-if="picking"
            class="flex flex-wrap items-end gap-2"
            @submit.prevent="confirmChoice"
        >
            <div class="flex min-w-0 flex-[1_1_240px] flex-col gap-1">
                <label
                    :for="`pick-${match.id}`"
                    class="text-[13px] font-semibold text-subtle"
                    >Character</label
                >
                <input
                    :id="`pick-${match.id}`"
                    v-model="choice"
                    :list="listId"
                    autocomplete="off"
                    class="min-h-11 rounded border border-line bg-ground px-3 text-ink"
                />
            </div>
            <button
                type="submit"
                class="min-h-11 rounded bg-action px-4 font-semibold text-white"
            >
                Confirm
            </button>
        </form>
        <p v-if="error" role="alert" class="m-0 text-sm text-destructive">
            {{ error }}
        </p>
    </li>
</template>
