<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import PageHead from '@/components/PageHead.vue';

type Row = {
    id: number;
    name: string;
    url: string;
    isDeceased: boolean;
    isRetired: boolean;
    potential: number | null;
    gods: string[];
    otherLives: string[];
    talents: string[];
    loyalties: string[];
    owner: string | null;
};

const props = defineProps<{ rows: Row[]; showOwners: boolean }>();

const filter = ref('');
const sort = ref<'name' | 'potential'>('name');
const descending = ref(false);

const shown = computed(() => {
    const q = filter.value.trim().toLowerCase();
    const rows = q
        ? props.rows.filter((r) =>
              [
                  r.name,
                  ...r.gods,
                  ...r.otherLives,
                  ...r.talents,
                  ...r.loyalties,
                  r.owner ?? '',
              ]
                  .join(' ')
                  .toLowerCase()
                  .includes(q),
          )
        : [...props.rows];

    if (sort.value === 'potential') {
        rows.sort((a, b) => (a.potential ?? -1) - (b.potential ?? -1));
    }

    return descending.value ? rows.reverse() : rows;
});

function sortBy(column: 'name' | 'potential'): void {
    if (sort.value === column) {
        descending.value = !descending.value;
    } else {
        sort.value = column;
        descending.value = column === 'potential';
    }
}

function ariaSort(
    column: 'name' | 'potential',
): 'ascending' | 'descending' | 'none' {
    if (sort.value !== column) {
        return 'none';
    }

    return descending.value ? 'descending' : 'ascending';
}

const dash = (list: string[]) => (list.length ? list.join(', ') : '—');
const th = 'px-3 py-2.5 text-left text-[13px] font-semibold text-subtle';
const td = 'px-3 py-2.5 align-top text-[15px]';
</script>

<template>
    <PageHead
        title="Character statistics"
        description="Every character in The First Age at a glance: power potential, reborn gods, other lives, talents and loyalty."
    />

    <div class="flex flex-col gap-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div class="flex flex-col gap-2">
                <p class="fa-kicker">
                    Characters at a glance, past and present
                </p>
                <h1
                    class="fa-heading m-0 text-[36px] leading-none sm:text-[44px]"
                >
                    Character statistics
                </h1>
                <p class="m-0 max-w-[70ch] text-subtle">
                    Built from approved profiles, so it is always up to date.
                    For claimed gods by pantheon, see
                    <Link href="/characters/gods">Claimed gods</Link>.
                </p>
            </div>
        </div>

        <div class="flex flex-col gap-1.5 sm:max-w-sm">
            <label
                for="stats-filter"
                class="text-[13px] font-semibold text-subtle"
                >Filter</label
            >
            <input
                id="stats-filter"
                v-model="filter"
                type="search"
                placeholder="Name, god, talent or loyalty"
                aria-describedby="stats-count"
                class="min-h-11 rounded border border-line bg-ground px-3 text-ink"
            />
            <p
                id="stats-count"
                aria-live="polite"
                class="m-0 text-[13px] text-subtle"
            >
                {{ shown.length }} of {{ rows.length }} characters
            </p>
        </div>

        <!-- Phones: one card per character. -->
        <ul class="m-0 flex list-none flex-col gap-3 p-0 md:hidden">
            <li
                v-for="row in shown"
                :key="row.id"
                class="flex flex-col gap-2 rounded border border-line bg-surface p-4"
            >
                <div
                    class="flex flex-wrap items-baseline justify-between gap-2"
                >
                    <Link :href="row.url" class="font-semibold no-underline"
                        >{{ row.name
                        }}<span
                            v-if="row.isDeceased"
                            class="font-normal text-subtle"
                        >
                            (deceased)</span
                        ></Link
                    >
                    <span class="font-mono text-sm">{{
                        row.potential ?? '—'
                    }}</span>
                </div>
                <dl
                    class="m-0 grid grid-cols-[7rem_1fr] gap-x-3 gap-y-1 text-[13px]"
                >
                    <dt class="text-subtle">Reborn god</dt>
                    <dd class="m-0">{{ dash(row.gods) }}</dd>
                    <dt class="text-subtle">Other lives</dt>
                    <dd class="m-0">{{ dash(row.otherLives) }}</dd>
                    <dt class="text-subtle">Talents</dt>
                    <dd class="m-0">{{ dash(row.talents) }}</dd>
                    <dt class="text-subtle">Loyalty</dt>
                    <dd class="m-0">{{ dash(row.loyalties) }}</dd>
                    <template v-if="showOwners">
                        <dt class="text-subtle">Played by</dt>
                        <dd class="m-0">{{ row.owner ?? '—' }}</dd>
                    </template>
                </dl>
            </li>
        </ul>

        <div
            class="hidden overflow-x-auto rounded border border-line bg-surface md:block"
        >
            <table class="w-full border-collapse">
                <caption class="sr-only">
                    Character statistics
                </caption>
                <thead class="border-b border-line">
                    <tr>
                        <th
                            scope="col"
                            :class="th"
                            :aria-sort="ariaSort('name')"
                        >
                            <button
                                type="button"
                                class="font-semibold text-subtle hover:text-ink"
                                @click="sortBy('name')"
                            >
                                Name
                            </button>
                        </th>
                        <th
                            scope="col"
                            :class="th"
                            class="text-center"
                            :aria-sort="ariaSort('potential')"
                        >
                            <button
                                type="button"
                                class="font-semibold text-subtle hover:text-ink"
                                @click="sortBy('potential')"
                            >
                                Power potential
                            </button>
                        </th>
                        <th scope="col" :class="th">Reborn god</th>
                        <th scope="col" :class="th">Other lives</th>
                        <th scope="col" :class="th">Talents and abilities</th>
                        <th scope="col" :class="th">Loyalty</th>
                        <th v-if="showOwners" scope="col" :class="th">
                            Played by
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="row in shown"
                        :key="row.id"
                        class="border-t border-line first:border-t-0 even:bg-chip/30"
                    >
                        <th
                            scope="row"
                            :class="td"
                            class="text-left font-semibold"
                        >
                            <Link :href="row.url" class="no-underline">{{
                                row.name
                            }}</Link>
                            <span
                                v-if="row.isDeceased"
                                class="font-normal text-subtle"
                            >
                                (deceased)</span
                            >
                        </th>
                        <td :class="td" class="text-center font-mono">
                            {{ row.potential ?? '—' }}
                        </td>
                        <td :class="td">{{ dash(row.gods) }}</td>
                        <td :class="td">{{ dash(row.otherLives) }}</td>
                        <td :class="td">{{ dash(row.talents) }}</td>
                        <td :class="td">{{ dash(row.loyalties) }}</td>
                        <td v-if="showOwners" :class="td" class="text-subtle">
                            {{ row.owner ?? '—' }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
