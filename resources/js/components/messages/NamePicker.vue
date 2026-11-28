<script setup lang="ts">
import { computed, ref } from 'vue';
import type { Picked } from '@/types/messages';

/**
 * Pick people (or a character) by typing part of a name. Picked names show
 * as chips with a Remove button; arrow keys, Enter and Escape work in the
 * list. With max 1 it picks a single one.
 */
const props = withDefaults(
    defineProps<{
        id: string;
        label: string;
        search: (typed: string) => Promise<Picked[]>;
        max?: number;
        placeholder?: string;
        hint?: string;
        error?: string;
    }>(),
    { max: 20, placeholder: 'Start typing a name', hint: '', error: '' },
);
const picked = defineModel<Picked[]>({ default: () => [] });

const typed = ref('');
const results = ref<Picked[]>([]);
const active = ref(0);
const open = computed(() => results.value.length > 0);
const full = computed(() => picked.value.length >= props.max);
let timer: number | undefined;
let latest = 0;

function update(): void {
    window.clearTimeout(timer);

    if (typed.value.trim().length < 1) {
        results.value = [];

        return;
    }

    timer = window.setTimeout(() => void lookup(typed.value.trim()), 200);
}

async function lookup(text: string): Promise<void> {
    const request = ++latest;

    try {
        const found = await props.search(text);

        if (request === latest) {
            results.value = found.filter(
                (item) => !picked.value.some((p) => p.id === item.id),
            );
            active.value = 0;
        }
    } catch {
        results.value = [];
    }
}

function pick(item: Picked): void {
    picked.value = [...picked.value, item].slice(0, props.max);
    typed.value = '';
    results.value = [];
}

function remove(item: Picked): void {
    picked.value = picked.value.filter((p) => p.id !== item.id);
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
    <div class="flex flex-col gap-1.5">
        <label :for="id" class="text-[13px] font-semibold text-subtle">{{
            label
        }}</label>
        <ul
            v-if="picked.length"
            class="m-0 flex list-none flex-wrap gap-2 p-0"
            :aria-label="`${label}: picked`"
        >
            <li
                v-for="item in picked"
                :key="item.id"
                class="flex min-h-11 items-center gap-1 rounded border border-line bg-chip pl-3"
            >
                <span class="font-semibold">{{ item.name }}</span>
                <span
                    v-if="item.detail && item.detail !== 'Account'"
                    class="text-xs text-subtle"
                    >{{ item.detail }}</span
                >
                <button
                    type="button"
                    class="flex min-h-11 min-w-11 items-center justify-center text-lg font-semibold text-link"
                    :aria-label="`Remove ${item.name}`"
                    @click="remove(item)"
                >
                    <span aria-hidden="true">×</span>
                </button>
            </li>
        </ul>
        <div v-if="!full" class="relative">
            <input
                :id="id"
                v-model="typed"
                type="text"
                role="combobox"
                autocomplete="off"
                aria-autocomplete="list"
                :aria-expanded="open"
                :aria-controls="`${id}-list`"
                :aria-activedescendant="
                    open ? `${id}-opt-${active}` : undefined
                "
                :aria-describedby="hint ? `${id}-hint` : undefined"
                :aria-invalid="error ? 'true' : undefined"
                :placeholder="placeholder"
                class="min-h-11 w-full rounded border border-line bg-ground px-3 text-ink"
                @input="update"
                @keydown="keydown"
                @blur="results = []"
            />
            <ul
                v-show="open"
                :id="`${id}-list`"
                role="listbox"
                :aria-label="label"
                class="absolute inset-x-0 top-full z-40 m-0 mt-1 max-h-72 list-none overflow-y-auto rounded border border-line bg-surface p-1 shadow-lg"
            >
                <li
                    v-for="(item, index) in results"
                    :id="`${id}-opt-${index}`"
                    :key="item.id"
                    role="option"
                    :aria-selected="index === active"
                    class="flex min-h-11 cursor-pointer flex-col justify-center rounded px-3 py-1"
                    :class="index === active ? 'bg-chip' : 'hover:bg-chip'"
                    @mousedown.prevent="pick(item)"
                >
                    <span class="font-semibold">{{ item.name }}</span>
                    <span class="text-xs text-subtle">{{ item.detail }}</span>
                </li>
            </ul>
        </div>
        <p v-if="hint" :id="`${id}-hint`" class="m-0 text-xs text-subtle">
            {{ hint }}
        </p>
        <p v-if="error" class="m-0 text-sm text-destructive">{{ error }}</p>
    </div>
</template>
