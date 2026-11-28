<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import PageHead from '@/components/PageHead.vue';
import type { FlatCategory } from '@/types/wiki';

/** Wiki editors' category list: add, rename, move under another, or remove. */
const props = defineProps<{ flat: FlatCategory[] }>();

const create = useForm({ name: '', parent_id: null as number | null });
const editing = ref<number | null>(null);
const edit = useForm({
    name: '',
    parent_id: null as number | null,
    description: '',
});

function add(): void {
    create.post('/wiki/categories', {
        preserveScroll: true,
        onSuccess: () => create.reset(),
    });
}

function start(c: FlatCategory): void {
    editing.value = c.id;
    edit.name = c.name;
    edit.parent_id = c.parentId;
    edit.description = '';
}

function save(id: number): void {
    edit.put(`/wiki/categories/${id}`, {
        preserveScroll: true,
        onSuccess: () => (editing.value = null),
    });
}

function remove(c: FlatCategory): void {
    if (window.confirm(`Remove the category “${c.name}”? Its pages stay.`)) {
        router.delete(`/wiki/categories/${c.id}`, { preserveScroll: true });
    }
}

const input =
    'min-h-11 rounded border border-line bg-ground px-3 text-[15px] text-ink';
const small =
    'min-h-10 rounded px-3 text-[13px] font-semibold text-link hover:text-link-hover';
</script>

<template>
    <PageHead title="Wiki categories" noindex />

    <div class="flex max-w-[860px] flex-col gap-6">
        <div class="flex flex-col gap-2 border-b-2 border-brand pb-4">
            <nav aria-label="Breadcrumb" class="text-[13px] text-subtle">
                <Link href="/wiki">Wiki</Link> › Categories
            </nav>
            <h1 class="fa-heading m-0 text-[40px] leading-none">Categories</h1>
        </div>

        <form class="flex flex-wrap items-end gap-2" @submit.prevent="add">
            <label class="flex flex-col gap-1 text-[13px] font-semibold"
                >New category
                <input v-model="create.name" required :class="input" />
            </label>
            <label class="flex flex-col gap-1 text-[13px] font-semibold"
                >Inside
                <select v-model="create.parent_id" :class="input">
                    <option :value="null">Nothing (top level)</option>
                    <option v-for="c in props.flat" :key="c.id" :value="c.id">
                        {{ '— '.repeat(c.depth) }}{{ c.name }}
                    </option>
                </select>
            </label>
            <button
                type="submit"
                class="min-h-11 rounded bg-action px-4 text-sm font-semibold text-white"
            >
                Add
            </button>
            <p
                v-if="create.errors.name"
                class="m-0 w-full text-sm text-destructive"
            >
                {{ create.errors.name }}
            </p>
        </form>

        <ul class="m-0 list-none rounded border border-line bg-surface p-0">
            <li
                v-for="c in props.flat"
                :key="c.id"
                class="flex flex-col gap-2 border-t border-line px-4 py-2 first:border-t-0"
                :style="{ paddingLeft: `${16 + c.depth * 20}px` }"
            >
                <div
                    v-if="editing !== c.id"
                    class="flex flex-wrap items-center gap-2"
                >
                    <span class="font-semibold">{{ c.name }}</span>
                    <button type="button" :class="small" @click="start(c)">
                        Rename or move
                    </button>
                    <button type="button" :class="small" @click="remove(c)">
                        Remove
                    </button>
                </div>
                <form
                    v-else
                    class="flex flex-wrap items-end gap-2"
                    @submit.prevent="save(c.id)"
                >
                    <label class="flex flex-col gap-1 text-[13px] font-semibold"
                        >Name
                        <input v-model="edit.name" required :class="input"
                    /></label>
                    <label class="flex flex-col gap-1 text-[13px] font-semibold"
                        >Inside
                        <select v-model="edit.parent_id" :class="input">
                            <option :value="null">Nothing (top level)</option>
                            <option
                                v-for="o in props.flat.filter(
                                    (o) => o.id !== c.id,
                                )"
                                :key="o.id"
                                :value="o.id"
                            >
                                {{ '— '.repeat(o.depth) }}{{ o.name }}
                            </option>
                        </select>
                    </label>
                    <button
                        type="submit"
                        class="min-h-11 rounded bg-action px-4 text-sm font-semibold text-white"
                    >
                        Save
                    </button>
                    <button
                        type="button"
                        :class="small"
                        @click="editing = null"
                    >
                        Cancel
                    </button>
                    <p
                        v-if="edit.errors.name || edit.errors.parent_id"
                        class="m-0 w-full text-sm text-destructive"
                    >
                        {{ edit.errors.name ?? edit.errors.parent_id }}
                    </p>
                </form>
            </li>
        </ul>
    </div>
</template>
