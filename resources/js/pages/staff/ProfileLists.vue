<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { reactive } from 'vue';
import PageHead from '@/components/PageHead.vue';

type Item = { id: number; name: string; used: number };

const props = defineProps<{ lists: { loyalty: Item[]; talent: Item[] } }>();

const titles = { loyalty: 'Loyalty', talent: 'Talents and abilities' } as const;
const kinds = ['loyalty', 'talent'] as const;

const adding = {
    loyalty: useForm({ kind: 'loyalty', name: '' }),
    talent: useForm({ kind: 'talent', name: '' }),
};

const names = reactive<Record<number, string>>(
    Object.fromEntries(
        [...props.lists.loyalty, ...props.lists.talent].map((i) => [
            i.id,
            i.name,
        ]),
    ),
);

function add(kind: (typeof kinds)[number]): void {
    adding[kind].post('/staff/profile-lists', {
        preserveScroll: true,
        onSuccess: () => adding[kind].reset('name'),
    });
}

function rename(item: Item): void {
    if (names[item.id] && names[item.id] !== item.name) {
        router.put(
            `/staff/profile-lists/${item.id}`,
            { name: names[item.id] },
            { preserveScroll: true },
        );
    }
}

function move(item: Item, direction: 'up' | 'down'): void {
    router.post(
        `/staff/profile-lists/${item.id}/move`,
        { direction },
        { preserveScroll: true },
    );
}

function remove(item: Item): void {
    const warning = item.used
        ? `Remove ${item.name}? It comes off the ${item.used} profiles that chose it.`
        : `Remove ${item.name}?`;

    if (window.confirm(warning)) {
        router.delete(`/staff/profile-lists/${item.id}`, {
            preserveScroll: true,
        });
    }
}

const small =
    'min-h-10 rounded px-2 text-[13px] font-semibold text-link disabled:opacity-40';
</script>

<template>
    <PageHead title="Profile lists" />

    <div class="flex flex-col gap-6">
        <div>
            <p class="fa-kicker">Staff</p>
            <h1 class="fa-heading m-0 text-[36px] leading-none sm:text-[44px]">
                Profile lists
            </h1>
            <p class="mt-2 max-w-[70ch] text-subtle">
                The choices the character profile offers for Loyalty and for
                Talents and abilities. Renaming a value renames it on every
                profile.
            </p>
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            <section
                v-for="kind in kinds"
                :key="kind"
                :aria-labelledby="`list-${kind}`"
                class="flex flex-col gap-3 rounded border border-line bg-surface p-5"
            >
                <h2
                    :id="`list-${kind}`"
                    class="m-0 font-display text-xl font-semibold tracking-[0.12em] text-subtle uppercase"
                >
                    {{ titles[kind] }}
                </h2>
                <ul class="m-0 flex list-none flex-col gap-1 p-0">
                    <li
                        v-for="(item, i) in lists[kind]"
                        :key="item.id"
                        class="flex flex-wrap items-center gap-2"
                    >
                        <label :for="`option-${item.id}`" class="sr-only"
                            >Name for {{ item.name }}</label
                        >
                        <input
                            :id="`option-${item.id}`"
                            v-model="names[item.id]"
                            maxlength="80"
                            class="min-h-10 min-w-0 flex-1 rounded border border-line bg-ground px-3 text-ink"
                            @keydown.enter.prevent="rename(item)"
                            @blur="rename(item)"
                        />
                        <span class="w-16 text-xs text-subtle"
                            >{{ item.used }} used</span
                        >
                        <button
                            type="button"
                            :class="small"
                            :disabled="i === 0"
                            :aria-label="`Move ${item.name} up`"
                            @click="move(item, 'up')"
                        >
                            ↑
                        </button>
                        <button
                            type="button"
                            :class="small"
                            :disabled="i === lists[kind].length - 1"
                            :aria-label="`Move ${item.name} down`"
                            @click="move(item, 'down')"
                        >
                            ↓
                        </button>
                        <button
                            type="button"
                            :class="small"
                            @click="remove(item)"
                        >
                            Remove
                        </button>
                    </li>
                </ul>
                <form
                    class="flex flex-wrap items-end gap-2"
                    @submit.prevent="add(kind)"
                >
                    <div class="flex min-w-0 flex-1 flex-col gap-1.5">
                        <label
                            :for="`add-${kind}`"
                            class="text-[13px] font-semibold text-subtle"
                            >Add a value</label
                        >
                        <input
                            :id="`add-${kind}`"
                            v-model="adding[kind].name"
                            maxlength="80"
                            class="min-h-11 rounded border border-line bg-ground px-3 text-ink"
                        />
                    </div>
                    <button
                        type="submit"
                        :disabled="adding[kind].processing"
                        class="min-h-11 rounded bg-action px-4 font-semibold text-white"
                    >
                        Add
                    </button>
                    <p
                        v-if="adding[kind].errors.name"
                        class="m-0 w-full text-sm text-destructive"
                    >
                        {{ adding[kind].errors.name }}
                    </p>
                </form>
            </section>
        </div>
    </div>
</template>
