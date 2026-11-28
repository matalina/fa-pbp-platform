<script setup lang="ts">
import { computed, ref } from 'vue';
import { requestJson } from '@/lib/http';

/**
 * Pick a thread by typing part of its title, or pasting its address or
 * number. Only threads the member can see are offered.
 */
type Found = { id: number; subject: string; forum: string };

const props = defineProps<{ id: string; label: string }>();
const picked = defineModel<Found | null>({ default: null });

const typed = ref('');
const results = ref<Found[]>([]);
const active = ref(0);
const open = computed(() => results.value.length > 0);
let timer: number | undefined;
let latest = 0;

function update(): void {
    window.clearTimeout(timer);

    if (typed.value.trim().length < 2) {
        results.value = [];

        return;
    }

    timer = window.setTimeout(() => void lookup(typed.value), 200);
}

async function lookup(text: string): Promise<void> {
    const request = ++latest;

    try {
        const data = await requestJson<{ results: Found[] }>(
            'GET',
            `/forums/threads/lookup?q=${encodeURIComponent(text)}`,
        );

        if (request === latest) {
            results.value = data.results;
            active.value = 0;
        }
    } catch {
        results.value = [];
    }
}

function pick(thread: Found): void {
    picked.value = thread;
    typed.value = '';
    results.value = [];
}

function keydown(event: KeyboardEvent): void {
    if (!open.value) {
        return;
    }

    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        const step = event.key === 'ArrowDown' ? 1 : -1;
        active.value =
            (active.value + step + results.value.length) % results.value.length;
    } else if (event.key === 'Enter') {
        event.preventDefault();
        pick(results.value[active.value]);
    } else if (event.key === 'Escape') {
        event.preventDefault();
        results.value = [];
    }
}
</script>

<template>
    <div class="flex flex-col gap-1">
        <label :for="props.id" class="text-[13px] font-semibold text-subtle">{{
            label
        }}</label>
        <p
            v-if="picked"
            class="m-0 flex min-h-11 flex-wrap items-center gap-2 rounded border border-line bg-ground px-3"
        >
            <span class="font-semibold">{{ picked.subject }}</span>
            <span class="text-sm text-subtle">in {{ picked.forum }}</span>
            <button
                type="button"
                class="ml-auto min-h-11 text-sm font-semibold text-link"
                :aria-label="`Remove ${picked.subject}`"
                @click="picked = null"
            >
                Remove
            </button>
        </p>
        <div v-else class="relative">
            <input
                :id="props.id"
                v-model="typed"
                type="text"
                role="combobox"
                autocomplete="off"
                aria-autocomplete="list"
                :aria-expanded="open"
                :aria-controls="`${props.id}-list`"
                :aria-activedescendant="
                    open ? `${props.id}-opt-${active}` : undefined
                "
                placeholder="Part of the title, or the thread’s address"
                class="min-h-11 w-full rounded border border-line bg-ground px-3 text-ink"
                @input="update"
                @keydown="keydown"
                @blur="results = []"
            />
            <ul
                v-show="open"
                :id="`${props.id}-list`"
                role="listbox"
                :aria-label="label"
                class="absolute inset-x-0 top-full z-40 m-0 mt-1 max-h-72 list-none overflow-y-auto rounded border border-line bg-surface p-1 shadow-lg"
            >
                <li
                    v-for="(thread, index) in results"
                    :id="`${props.id}-opt-${index}`"
                    :key="thread.id"
                    role="option"
                    :aria-selected="index === active"
                    class="flex min-h-11 cursor-pointer flex-col justify-center rounded px-3 py-1"
                    :class="index === active ? 'bg-chip' : 'hover:bg-chip'"
                    @mousedown.prevent="pick(thread)"
                >
                    <span class="font-semibold">{{ thread.subject }}</span>
                    <span class="text-xs text-subtle">{{ thread.forum }}</span>
                </li>
            </ul>
        </div>
    </div>
</template>
