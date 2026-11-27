<script setup lang="ts">
import { Form, router } from '@inertiajs/vue3';
import PageHead from '@/components/PageHead.vue';
import { ref } from 'vue';
import PageLinks from '@/components/forums/PageLinks.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { useDates } from '@/composables/useDates';
import type { Pagination, UploadCard } from '@/types/forums';

type Row = UploadCard & {
    by: string;
    source: string;
    addedAt: string | null;
    downloads: number;
};

const props = defineProps<{
    uploads: Row[];
    pagination: Pagination;
    filters: { q: string; source: string };
    limits: { maxKb: number; types: string };
    totalSize: number;
}>();

const { formatDate } = useDates();
const q = ref(props.filters.q);
const source = ref(props.filters.source);

const sources = [
    { value: '', label: 'Everything' },
    { value: 'upload', label: 'Uploaded here' },
    { value: 'mybb-attachment', label: 'MyBB attachments' },
    { value: 'mybb-avatar', label: 'MyBB avatars' },
    { value: 'remote-image', label: 'Images fetched from other sites' },
];

function search(): void {
    router.get(
        '/staff/uploads',
        { q: q.value || undefined, source: source.value || undefined },
        { preserveState: true },
    );
}

function remove(row: Row): void {
    if (
        window.confirm(
            `Remove ${row.name} from the library? Posts that use it will show it as unavailable.`,
        )
    ) {
        router.delete(`/staff/uploads/${row.id}`, { preserveScroll: true });
    }
}

const mb = (bytes: number): string => `${(bytes / 1048576).toFixed(1)} MB`;
</script>

<template>
    <PageHead title="Uploads library" />

    <div class="flex flex-col gap-6">
        <div>
            <p class="fa-kicker">Staff</p>
            <h1 class="fa-heading m-0 text-[36px] leading-none sm:text-[44px]">
                Uploads library
            </h1>
            <p class="mt-2 text-subtle">
                Every file added anywhere on the site,
                {{ pagination.total.toLocaleString('en-GB') }} in all ({{
                    mb(totalSize)
                }}).
            </p>
        </div>

        <Form
            action="/staff/uploads/limits"
            method="put"
            class="flex flex-col gap-4 rounded border border-line bg-surface p-5"
            v-slot="{ errors, processing }"
        >
            <h2
                class="m-0 font-display text-xl font-bold tracking-[0.04em] uppercase"
            >
                Limits
            </h2>
            <div class="grid gap-4 sm:grid-cols-[200px_1fr]">
                <div class="grid gap-1.5">
                    <label for="max_kb" class="text-sm font-semibold"
                        >Maximum size (KB)</label
                    >
                    <input
                        id="max_kb"
                        name="max_kb"
                        type="number"
                        min="100"
                        max="102400"
                        :value="limits.maxKb"
                        class="min-h-11 rounded border border-line bg-ground px-3 font-mono text-ink"
                    />
                    <InputError :message="errors.max_kb" />
                </div>
                <div class="grid gap-1.5">
                    <label for="types" class="text-sm font-semibold"
                        >Allowed file types</label
                    >
                    <input
                        id="types"
                        name="types"
                        :value="limits.types"
                        aria-describedby="types-help"
                        class="min-h-11 rounded border border-line bg-ground px-3 font-mono text-ink"
                    />
                    <p id="types-help" class="m-0 text-xs text-subtle">
                        File extensions, separated by commas. SVG, HTML and
                        scripts are never allowed.
                    </p>
                    <InputError :message="errors.types" />
                </div>
            </div>
            <div>
                <Button type="submit" class="min-h-11" :disabled="processing"
                    >Save limits</Button
                >
            </div>
        </Form>

        <form
            class="flex flex-wrap items-end gap-3"
            role="search"
            @submit.prevent="search"
        >
            <div class="grid gap-1.5">
                <label for="q" class="text-sm font-semibold">File name</label>
                <input
                    id="q"
                    v-model="q"
                    class="min-h-11 rounded border border-line bg-ground px-3 text-ink"
                />
            </div>
            <div class="grid gap-1.5">
                <label for="source" class="text-sm font-semibold"
                    >Where from</label
                >
                <select
                    id="source"
                    v-model="source"
                    class="min-h-11 rounded border border-line bg-ground px-3 text-ink"
                >
                    <option
                        v-for="s in sources"
                        :key="s.value"
                        :value="s.value"
                    >
                        {{ s.label }}
                    </option>
                </select>
            </div>
            <Button type="submit" class="min-h-11">Find</Button>
        </form>

        <ul
            class="m-0 grid list-none grid-cols-1 gap-3 p-0 sm:grid-cols-2 lg:grid-cols-3"
        >
            <li
                v-for="row in uploads"
                :key="row.id"
                class="flex gap-3 rounded border border-line bg-surface p-3"
            >
                <a
                    :href="row.url"
                    class="size-20 flex-none overflow-hidden rounded bg-chip"
                >
                    <img
                        v-if="row.isImage"
                        :src="row.url"
                        alt=""
                        class="size-full object-cover"
                        loading="lazy"
                    />
                    <span
                        v-else
                        class="flex size-full items-center justify-center font-mono text-xs text-subtle"
                        >FILE</span
                    >
                </a>
                <div class="flex min-w-0 flex-1 flex-col gap-0.5 text-sm">
                    <a :href="row.pageUrl" class="truncate font-semibold">{{
                        row.name
                    }}</a>
                    <span class="text-xs text-subtle">
                        #{{ row.id }} · {{ row.size
                        }}<template v-if="row.width">
                            · {{ row.width }}×{{ row.height }}</template
                        >
                    </span>
                    <span class="text-xs text-subtle"
                        >{{ row.by }} · {{ formatDate(row.addedAt) }}</span
                    >
                    <button
                        type="button"
                        class="mt-auto self-start rounded border-0 bg-transparent p-0 text-xs font-semibold text-link"
                        @click="remove(row)"
                    >
                        Remove
                    </button>
                </div>
            </li>
        </ul>
        <p v-if="uploads.length === 0" class="m-0 text-subtle">
            No files match.
        </p>

        <PageLinks :pagination="pagination" />
    </div>
</template>
