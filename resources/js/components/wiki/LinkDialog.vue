<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { finishLink, linkPicker } from '@/components/wiki/pickers';
import { requestJson } from '@/lib/http';

/**
 * Linking: find a wiki page or a character by name, or give any address.
 */
type Suggestion = { label: string; url: string; kind: string };

const dialog = ref<HTMLDialogElement | null>(null);
const query = ref(linkPicker.current || linkPicker.text);
const results = ref<Suggestion[]>([]);
let timer: number | undefined;

onMounted(() => dialog.value?.showModal());
onBeforeUnmount(() => window.clearTimeout(timer));

watch(
    query,
    (value) => {
        window.clearTimeout(timer);

        if (
            /^(https?:|mailto:|\/)/.test(value.trim()) ||
            value.trim().length < 2
        ) {
            results.value = [];

            return;
        }

        timer = window.setTimeout(async () => {
            try {
                results.value = await requestJson<Suggestion[]>(
                    'GET',
                    `/wiki/links?q=${encodeURIComponent(value.trim())}`,
                );
            } catch {
                results.value = [];
            }
        }, 250);
    },
    { immediate: true },
);

function done(href: string | null, label: string | null = null): void {
    dialog.value?.close();
    finishLink(href === null ? null : { href, label });
}

function submit(): void {
    const value = query.value.trim();

    if (/^(https?:|mailto:|\/)/.test(value)) {
        done(value);
    } else if (results.value[0]) {
        done(results.value[0].url, results.value[0].label);
    }
}
</script>

<template>
    <dialog
        ref="dialog"
        aria-labelledby="link-dialog-title"
        class="m-auto w-[min(520px,calc(100vw-24px))] rounded border border-line bg-surface p-0 text-ink backdrop:bg-black/60"
        @cancel.prevent="done(null)"
    >
        <form class="flex flex-col gap-3 p-5" @submit.prevent="submit">
            <h2 id="link-dialog-title" class="fa-heading m-0 text-[22px]">
                Link
            </h2>
            <label class="flex flex-col gap-1 text-[13px] font-semibold"
                >A page, a character or an address
                <input
                    v-model="query"
                    v-focus
                    autocomplete="off"
                    placeholder="Moscow, Nikolai Brandon or https://…"
                    class="min-h-11 w-full rounded border border-line bg-ground px-3 text-[15px] text-ink"
                />
            </label>
            <ul
                v-if="results.length"
                class="m-0 flex list-none flex-col rounded border border-line p-0"
            >
                <li
                    v-for="r in results"
                    :key="r.url"
                    class="border-t border-line first:border-t-0"
                >
                    <button
                        type="button"
                        class="flex min-h-11 w-full items-center justify-between gap-3 bg-transparent px-3 text-left text-sm hover:bg-chip"
                        @click="done(r.url, r.label)"
                    >
                        <span class="font-semibold">{{ r.label }}</span>
                        <span class="text-[12px] text-subtle">{{
                            r.kind
                        }}</span>
                    </button>
                </li>
            </ul>
            <div class="flex flex-wrap gap-2">
                <button
                    type="submit"
                    class="min-h-11 rounded bg-action px-4 text-sm font-semibold text-white"
                >
                    Link
                </button>
                <button
                    v-if="linkPicker.current"
                    type="button"
                    class="min-h-11 rounded border border-line px-4 text-sm font-semibold"
                    @click="done('')"
                >
                    Remove link
                </button>
                <button
                    type="button"
                    class="min-h-11 rounded px-4 text-sm font-semibold text-link"
                    @click="done(null)"
                >
                    Cancel
                </button>
            </div>
        </form>
    </dialog>
</template>
