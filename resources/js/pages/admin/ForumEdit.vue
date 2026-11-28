<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import PageHead from '@/components/PageHead.vue';

type Option = { id: number; name: string; depth: number; type: string };

const props = defineProps<{
    forum: {
        id: number | null;
        parent_id: number | null;
        type: 'category' | 'forum';
        kind: 'ic' | 'ooc';
        name: string;
        description: string;
        view_access: string;
        post_access: string;
        is_open: boolean;
        allows_past_lives: boolean;
        is_archived: boolean;
        threads: number;
        hasChildren: boolean;
        groups: { id: number; view: boolean; post: boolean }[];
        url: string | null;
    };
    parents: Option[];
    targets: Option[];
    groups: { id: number; name: string }[];
}>();

const isNew = props.forum.id === null;
const chosen = new Map(props.forum.groups.map((g) => [g.id, g]));

const form = useForm({
    type: props.forum.type,
    parent_id: props.forum.parent_id,
    kind: props.forum.kind,
    name: props.forum.name,
    description: props.forum.description,
    view_access: props.forum.view_access,
    post_access: props.forum.post_access,
    is_open: props.forum.is_open,
    allows_past_lives: props.forum.allows_past_lives,
    is_archived: props.forum.is_archived,
    groups: props.groups.map((g) => ({
        id: g.id,
        view: chosen.get(g.id)?.view ?? false,
        post: chosen.get(g.id)?.post ?? false,
    })),
});

const needsGroups = computed(
    () => form.view_access === 'groups' || form.post_access === 'groups',
);

function save(): void {
    if (isNew) {
        form.post('/admin/forums');
    } else {
        form.put(`/admin/forums/${props.forum.id}`);
    }
}

const removal = useForm({ target: props.targets[0]?.id ?? null });

function remove(): void {
    const moving =
        props.forum.threads > 0
            ? ` Its ${props.forum.threads} threads move to the forum you chose.`
            : '';

    if (window.confirm(`Delete ${props.forum.name}?${moving}`)) {
        removal.delete(`/admin/forums/${props.forum.id}`);
    }
}

const indent = (o: Option): string => `${'— '.repeat(o.depth)}${o.name}`;
const field =
    'min-h-11 w-full rounded border border-line bg-ground px-3 text-ink';
const button =
    'min-h-11 rounded border border-line bg-ground px-4 font-semibold disabled:opacity-50';
const card =
    'flex flex-col gap-4 rounded border border-line bg-surface p-5 sm:p-6';
</script>

<template>
    <PageHead :title="isNew ? 'New forum' : forum.name" />

    <div class="flex max-w-3xl flex-col gap-6">
        <div>
            <p class="fa-kicker">
                <Link href="/admin/forums">Forum setup</Link>
            </p>
            <h1 class="fa-heading m-0 text-[36px] leading-none sm:text-[44px]">
                {{
                    isNew
                        ? form.type === 'category'
                            ? 'New category'
                            : 'New forum'
                        : forum.name
                }}
            </h1>
            <p v-if="forum.url" class="mt-2 text-sm">
                <Link :href="forum.url">Open the forum</Link>
            </p>
        </div>

        <form :class="card" @submit.prevent="save">
            <fieldset class="m-0 flex flex-wrap gap-4 border-0 p-0">
                <legend class="mb-2 text-[13px] font-semibold">This is</legend>
                <label class="flex min-h-11 items-center gap-2">
                    <input v-model="form.type" type="radio" value="category" />
                    A category (top level)
                </label>
                <label class="flex min-h-11 items-center gap-2">
                    <input v-model="form.type" type="radio" value="forum" />
                    A forum
                </label>
            </fieldset>

            <div v-if="form.type === 'forum'" class="flex flex-col gap-1.5">
                <label for="parent" class="text-[13px] font-semibold"
                    >Sits under</label
                >
                <select id="parent" v-model="form.parent_id" :class="field">
                    <option v-for="p in parents" :key="p.id" :value="p.id">
                        {{ indent(p) }}
                    </option>
                </select>
                <InputError :message="form.errors.parent_id" />
            </div>

            <div class="flex flex-col gap-1.5">
                <label for="name" class="text-[13px] font-semibold">Name</label>
                <input
                    id="name"
                    v-model="form.name"
                    maxlength="120"
                    required
                    :class="field"
                />
                <InputError :message="form.errors.name" />
            </div>

            <div class="flex flex-col gap-1.5">
                <label for="description" class="text-[13px] font-semibold"
                    >Description</label
                >
                <textarea
                    id="description"
                    v-model="form.description"
                    rows="3"
                    maxlength="1000"
                    class="rounded border border-line bg-ground p-3 text-ink"
                />
                <InputError :message="form.errors.description" />
            </div>

            <fieldset class="m-0 flex flex-wrap gap-4 border-0 p-0">
                <legend class="mb-2 text-[13px] font-semibold">Type</legend>
                <label class="flex min-h-11 items-center gap-2">
                    <input v-model="form.kind" type="radio" value="ic" />
                    IC (in character)
                </label>
                <label class="flex min-h-11 items-center gap-2">
                    <input v-model="form.kind" type="radio" value="ooc" />
                    OOC (out of character)
                </label>
            </fieldset>

            <div class="grid gap-4 sm:grid-cols-2">
                <div class="flex flex-col gap-1.5">
                    <label for="view" class="text-[13px] font-semibold"
                        >Who can view</label
                    >
                    <select id="view" v-model="form.view_access" :class="field">
                        <option value="everyone">Everyone</option>
                        <option value="members">Signed-in members</option>
                        <option value="groups">Chosen groups</option>
                    </select>
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="post" class="text-[13px] font-semibold"
                        >Who can post</label
                    >
                    <select id="post" v-model="form.post_access" :class="field">
                        <option value="members">Members</option>
                        <option value="groups">Chosen groups</option>
                    </select>
                </div>
            </div>
            <p class="m-0 text-sm text-subtle">
                Staff see and post everywhere. A forum hidden from someone hides
                its sub-forums too.
            </p>

            <fieldset
                v-if="needsGroups"
                class="m-0 flex flex-col gap-1 border-0 p-0"
            >
                <legend class="mb-2 text-[13px] font-semibold">
                    Chosen groups
                </legend>
                <div
                    v-for="g in form.groups"
                    :key="g.id"
                    class="flex flex-wrap items-center gap-4"
                >
                    <span class="min-w-40">{{
                        groups.find((x) => x.id === g.id)?.name
                    }}</span>
                    <label class="flex min-h-11 items-center gap-2">
                        <input v-model="g.view" type="checkbox" /> View
                    </label>
                    <label class="flex min-h-11 items-center gap-2">
                        <input v-model="g.post" type="checkbox" /> Post
                    </label>
                </div>
            </fieldset>

            <label class="flex min-h-11 items-center gap-3">
                <input v-model="form.is_open" type="checkbox" class="size-4" />
                Open to new threads and replies
            </label>
            <label
                v-if="form.type === 'forum'"
                class="flex min-h-11 items-center gap-3"
            >
                <input
                    v-model="form.allows_past_lives"
                    type="checkbox"
                    class="size-4"
                />
                Members can post as their characters’ past lives
            </label>
            <label class="flex min-h-11 items-center gap-3">
                <input
                    v-model="form.is_archived"
                    type="checkbox"
                    class="size-4"
                />
                Archived (staff only)
            </label>

            <div>
                <button
                    type="submit"
                    :class="button"
                    :disabled="form.processing"
                >
                    {{ isNew ? 'Create' : 'Save' }}
                </button>
            </div>
        </form>

        <section v-if="!isNew" :class="card" aria-labelledby="delete-h">
            <h2 id="delete-h" class="m-0 text-lg font-semibold">
                Delete {{ forum.type === 'category' ? 'category' : 'forum' }}
            </h2>
            <p v-if="forum.hasChildren" class="m-0 text-sm text-subtle">
                Move or delete what’s under it first.
            </p>
            <template v-else>
                <div v-if="forum.threads > 0" class="flex flex-col gap-1.5">
                    <label for="target" class="text-[13px] font-semibold"
                        >Move its {{ forum.threads }} threads to</label
                    >
                    <select id="target" v-model="removal.target" :class="field">
                        <option v-for="t in targets" :key="t.id" :value="t.id">
                            {{ indent(t) }}
                        </option>
                    </select>
                </div>
                <InputError :message="removal.errors.target" />
                <div>
                    <button
                        type="button"
                        :class="button"
                        :disabled="removal.processing"
                        @click="remove"
                    >
                        Delete
                    </button>
                </div>
            </template>
        </section>
    </div>
</template>
