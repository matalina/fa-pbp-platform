<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';

/**
 * One link on the "Who goes with whom" screen: a wiki page or past life,
 * how sure the import is, and staff's confirm, change or set aside.
 */
export type LinkMatch = {
    id: number;
    label: string;
    status: 'auto' | 'suggested' | 'unmatched' | 'confirmed' | 'ignored';
    url: string | null;
    why: string | null;
};

const props = defineProps<{
    item: LinkMatch;
    listId: string;
    characters: { id: number; name: string }[];
    canDecide: boolean;
    linked: boolean;
}>();

const labels: Record<LinkMatch['status'], string> = {
    auto: 'Automatic',
    suggested: 'Suggested',
    unmatched: 'Not matched',
    confirmed: 'Confirmed',
    ignored: 'Set aside',
};

const chip: Record<LinkMatch['status'], string> = {
    auto: 'bg-chip text-ink',
    suggested: 'bg-amber-bg text-amber-ink',
    unmatched: 'bg-amber-bg text-amber-ink',
    confirmed: 'bg-brand text-white',
    ignored: 'bg-chip text-subtle',
};

const picking = ref(false);
const choice = ref('');
const error = ref<string | null>(null);

function send(
    action: 'confirm' | 'ignore' | 'reset',
    characterId?: number,
): void {
    error.value = null;
    router.post(
        `/staff/import-review/matches/${props.item.id}`,
        { action, character_id: characterId ?? null },
        {
            preserveScroll: true,
            onError: (e) => (error.value = Object.values(e)[0] ?? null),
            onSuccess: () => (picking.value = false),
        },
    );
}

function pick(): void {
    const wanted = choice.value.trim().toLowerCase();
    const found = props.characters.find(
        (c) => c.name.toLowerCase() === wanted || String(c.id) === wanted,
    );

    if (found) {
        send('confirm', found.id);
    } else {
        error.value = 'Pick a character from the list.';
    }
}

const small =
    'min-h-9 rounded px-2 text-[13px] font-semibold text-link hover:text-link-hover';
</script>

<template>
    <li class="flex flex-col gap-1">
        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
            <span
                :class="[
                    'rounded-xs px-2 py-0.5 text-[11px] font-bold tracking-[0.06em] uppercase',
                    chip[item.status],
                ]"
                >{{ labels[item.status] }}</span
            >
            <a v-if="item.url" :href="item.url" class="font-semibold">{{
                item.label
            }}</a>
            <span v-else class="font-semibold">{{ item.label }}</span>
            <span v-if="item.why" class="text-[12px] text-subtle"
                >({{ item.why }})</span
            >
        </div>
        <div v-if="canDecide" class="flex flex-wrap items-center">
            <button
                v-if="linked && item.status !== 'confirmed'"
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
                {{ linked ? 'Another character' : 'Choose a character' }}
            </button>
            <button
                v-if="item.status !== 'ignored'"
                type="button"
                :class="small"
                @click="send('ignore')"
            >
                Set aside
            </button>
            <button
                v-if="item.status === 'confirmed' || item.status === 'ignored'"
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
            @submit.prevent="pick"
        >
            <label :for="`pick-${item.id}`" class="sr-only">Character</label>
            <input
                :id="`pick-${item.id}`"
                v-model="choice"
                :list="listId"
                placeholder="Character name"
                class="min-h-10 min-w-0 flex-[1_1_220px] rounded border border-line bg-ground px-3 text-sm text-ink"
            />
            <button
                type="submit"
                class="min-h-10 rounded bg-action px-3 text-sm font-semibold text-white"
            >
                Confirm
            </button>
        </form>
        <p v-if="error" class="m-0 text-sm text-destructive">{{ error }}</p>
    </li>
</template>
