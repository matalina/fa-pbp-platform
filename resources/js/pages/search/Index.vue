<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import PageLinks from '@/components/forums/PageLinks.vue';
import PageHead from '@/components/PageHead.vue';
import { Button } from '@/components/ui/button';
import { useDates } from '@/composables/useDates';

type Item = {
    title: string;
    url: string;
    excerpt: string;
    meta: string[];
    at: string | null;
};

type AreaResults = {
    key: string;
    label: string;
    items: Item[];
    total: number;
    current: number;
    last: number;
};

type Query = {
    q: string;
    area: string;
    forum: number | null;
    by: string;
    from: string | null;
    to: string | null;
};

const props = defineProps<{
    query: Query;
    byNotFound: boolean;
    areas: { key: string; label: string }[];
    forums: { id: number; name: string }[];
    results: AreaResults[];
    searched: boolean;
}>();

const { formatDate } = useDates();

const form = ref({
    q: props.query.q,
    forum: props.query.forum ? String(props.query.forum) : '',
    by: props.query.by,
    from: props.query.from ?? '',
    to: props.query.to ?? '',
});
const filtersOpen = ref(
    Boolean(
        props.query.forum ||
        props.query.by ||
        props.query.from ||
        props.query.to,
    ),
);

function params(area: string): Record<string, string> {
    const out: Record<string, string> = { q: form.value.q };

    if (area !== 'all') {
        out.area = area;
    }

    for (const key of ['forum', 'by', 'from', 'to'] as const) {
        if (form.value[key]) {
            out[key] = form.value[key];
        }
    }

    return out;
}

function submit(): void {
    router.get('/search', params(props.query.area), { preserveScroll: false });
}

function areaHref(area: string): string {
    return `/search?${new URLSearchParams(params(area)).toString()}`;
}

const totalFound = computed(() =>
    props.results.reduce((sum, r) => sum + r.total, 0),
);
</script>

<template>
    <PageHead
        :title="query.q ? `Search: ${query.q}` : 'Search'"
        description="Search the forums, characters and accounts."
    />

    <div class="flex flex-col gap-6">
        <h1 class="fa-heading m-0 text-[36px] leading-none sm:text-[44px]">
            Search
        </h1>

        <form
            role="search"
            class="flex flex-col gap-4 rounded border border-line bg-surface p-4 sm:p-5"
            @submit.prevent="submit"
        >
            <div class="flex flex-col gap-2 sm:flex-row">
                <label for="search-q" class="sr-only">Search for</label>
                <input
                    id="search-q"
                    v-model="form.q"
                    type="search"
                    maxlength="200"
                    placeholder="Words, or a “phrase in quotes”"
                    class="min-h-11 flex-1 rounded border border-line bg-ground px-3 text-base text-ink"
                />
                <Button type="submit" class="min-h-11">Search</Button>
            </div>

            <button
                type="button"
                class="self-start rounded text-sm font-semibold text-link"
                :aria-expanded="filtersOpen"
                aria-controls="search-filters"
                @click="filtersOpen = !filtersOpen"
            >
                {{ filtersOpen ? 'Hide filters' : 'Filters' }}
            </button>

            <div
                v-show="filtersOpen"
                id="search-filters"
                class="grid gap-4 sm:grid-cols-2"
            >
                <div class="flex flex-col gap-1">
                    <label for="search-forum" class="text-sm font-semibold"
                        >Forum</label
                    >
                    <select
                        id="search-forum"
                        v-model="form.forum"
                        class="min-h-11 rounded border border-line bg-ground px-3 text-ink"
                    >
                        <option value="">All forums</option>
                        <option
                            v-for="forum in forums"
                            :key="forum.id"
                            :value="String(forum.id)"
                        >
                            {{ forum.name }}
                        </option>
                    </select>
                </div>
                <div class="flex flex-col gap-1">
                    <label for="search-by" class="text-sm font-semibold"
                        >Posted as (character or account)</label
                    >
                    <input
                        id="search-by"
                        v-model="form.by"
                        type="text"
                        maxlength="80"
                        placeholder="Full name"
                        :aria-invalid="byNotFound ? 'true' : undefined"
                        aria-describedby="search-by-error"
                        class="min-h-11 rounded border border-line bg-ground px-3 text-ink"
                    />
                    <p
                        v-if="byNotFound"
                        id="search-by-error"
                        class="m-0 text-sm text-destructive"
                    >
                        No character or account is called that.
                    </p>
                </div>
                <div class="flex flex-col gap-1">
                    <label for="search-from" class="text-sm font-semibold"
                        >From</label
                    >
                    <input
                        id="search-from"
                        v-model="form.from"
                        type="date"
                        class="min-h-11 rounded border border-line bg-ground px-3 text-ink"
                    />
                </div>
                <div class="flex flex-col gap-1">
                    <label for="search-to" class="text-sm font-semibold"
                        >To</label
                    >
                    <input
                        id="search-to"
                        v-model="form.to"
                        type="date"
                        class="min-h-11 rounded border border-line bg-ground px-3 text-ink"
                    />
                </div>
            </div>
        </form>

        <nav
            v-if="searched"
            aria-label="Search areas"
            class="flex flex-wrap gap-1"
        >
            <Link
                v-for="area in [{ key: 'all', label: 'Everything' }, ...areas]"
                :key="area.key"
                :href="areaHref(area.key)"
                class="inline-flex min-h-11 items-center rounded px-3 font-semibold no-underline"
                :class="
                    query.area === area.key ? 'bg-chip text-ink' : 'text-link'
                "
                :aria-current="query.area === area.key ? 'page' : undefined"
                >{{ area.label }}</Link
            >
        </nav>

        <p v-if="searched" class="m-0 text-subtle" role="status">
            {{
                totalFound === 0
                    ? 'Nothing found. Try fewer or shorter words.'
                    : `${totalFound} found`
            }}
        </p>
        <p v-else class="m-0 text-subtle">
            Searches forum posts and thread titles, character profiles and
            account names. Chat isn’t searchable.
        </p>

        <section
            v-for="area in results"
            v-show="area.total > 0"
            :key="area.key"
            :aria-labelledby="`results-${area.key}`"
            class="flex flex-col gap-3"
        >
            <h2
                :id="`results-${area.key}`"
                class="m-0 font-display text-xl font-semibold tracking-[0.08em] uppercase"
            >
                {{ area.label }} ({{ area.total }})
            </h2>
            <ol class="m-0 flex list-none flex-col gap-3 p-0">
                <li
                    v-for="item in area.items"
                    :key="item.url"
                    class="rounded border border-line bg-surface p-4"
                >
                    <Link :href="item.url" class="text-[17px] font-semibold">{{
                        item.title
                    }}</Link>
                    <p
                        v-if="item.meta.length || item.at"
                        class="m-0 mt-1 text-sm text-subtle"
                    >
                        {{ item.meta.join(' · ')
                        }}<template v-if="item.at">
                            · {{ formatDate(item.at) }}</template
                        >
                    </p>
                    <p v-if="item.excerpt" class="m-0 mt-2 text-sm">
                        {{ item.excerpt }}
                    </p>
                </li>
            </ol>
            <Link
                v-if="query.area === 'all' && area.total > area.items.length"
                :href="areaHref(area.key)"
                class="self-start font-semibold"
                >See all {{ area.total }} in {{ area.label }}</Link
            >
            <PageLinks
                v-if="query.area !== 'all' && area.last > 1"
                :pagination="{
                    current: area.current,
                    last: area.last,
                    total: area.total,
                }"
                label="Pages of results"
            />
        </section>
    </div>
</template>
