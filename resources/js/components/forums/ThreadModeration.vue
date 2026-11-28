<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

/**
 * A moderator's tools for a thread: lock, pin, rename, move, merge, split,
 * hide or restore, and delete for good.
 */
const props = defineProps<{
    thread: {
        id: number;
        subject: string;
        isClosed: boolean;
        isSticky: boolean;
        isHidden: boolean;
    };
    forumId: number;
    forums: { id: number; name: string }[];
    selected: number[];
}>();

const splitting = defineModel<boolean>('splitting', { required: true });

type Panel = 'rename' | 'move' | 'merge' | 'split' | 'hide' | 'delete' | null;
const panel = ref<Panel>(null);

const rename = useForm({ subject: props.thread.subject, reason: '' });
const move = useForm({ forum_id: props.forumId, reason: '' });
const merge = useForm({ into: '' as string | number, reason: '' });
const split = useForm({
    subject: '',
    forum_id: props.forumId,
    reason: '',
    posts: [] as number[],
});
const reason = ref('');

const base = `/forums/t/${props.thread.id}`;
const keep = { preserveScroll: true };

function show(which: Panel): void {
    panel.value = panel.value === which ? null : which;
    splitting.value = panel.value === 'split';
}

function lock(): void {
    router.post(`${base}/lock`, { closed: !props.thread.isClosed }, keep);
}

function pin(): void {
    router.post(`${base}/pin`, { sticky: !props.thread.isSticky }, keep);
}

function restore(): void {
    router.post(`${base}/restore`, {}, keep);
}

function hide(): void {
    router.post(
        `${base}/hide`,
        { reason: reason.value },
        { ...keep, onSuccess: () => show(null) },
    );
}

function destroy(): void {
    if (
        window.confirm(
            `Delete “${props.thread.subject}” and every post in it, for good?`,
        )
    ) {
        router.delete(base, { data: { reason: reason.value } });
    }
}

function doSplit(): void {
    split
        .transform((d) => ({ ...d, posts: props.selected }))
        .post(`${base}/split`);
}

const tool =
    'min-h-10 rounded border border-line bg-surface px-3 text-[13px] font-semibold text-ink hover:bg-chip';
const input =
    'min-h-11 w-full rounded border border-line bg-ground px-3 text-ink';
const label = 'text-[13px] font-semibold text-subtle';
const go =
    'min-h-11 rounded bg-action px-4 font-semibold text-white disabled:opacity-60';
</script>

<template>
    <section
        aria-label="Moderate this thread"
        class="flex flex-col gap-3 rounded border border-dashed border-line p-3"
    >
        <div class="flex flex-wrap items-center gap-2">
            <span
                class="text-xs font-semibold tracking-[0.08em] text-subtle uppercase"
                >Moderate</span
            >
            <button type="button" :class="tool" @click="lock">
                {{ thread.isClosed ? 'Unlock' : 'Lock' }}
            </button>
            <button type="button" :class="tool" @click="pin">
                {{ thread.isSticky ? 'Unpin' : 'Pin' }}
            </button>
            <button
                v-for="p in ['rename', 'move', 'merge', 'split'] as const"
                :key="p"
                type="button"
                :class="tool"
                :aria-expanded="panel === p ? 'true' : 'false'"
                @click="show(p)"
            >
                {{
                    {
                        rename: 'Rename',
                        move: 'Move',
                        merge: 'Merge',
                        split: 'Split',
                    }[p]
                }}
            </button>
            <button
                v-if="thread.isHidden"
                type="button"
                :class="tool"
                @click="restore"
            >
                Restore
            </button>
            <button
                v-else
                type="button"
                :class="tool"
                :aria-expanded="panel === 'hide' ? 'true' : 'false'"
                @click="show('hide')"
            >
                Hide
            </button>
            <button
                type="button"
                :class="tool"
                :aria-expanded="panel === 'delete' ? 'true' : 'false'"
                @click="show('delete')"
            >
                Delete
            </button>
        </div>

        <form
            v-if="panel === 'rename'"
            class="grid gap-2 sm:grid-cols-[1fr_1fr_auto] sm:items-end"
            @submit.prevent="rename.post(`${base}/rename`)"
        >
            <div class="flex flex-col gap-1">
                <label for="mod-rename" :class="label">New title</label>
                <input
                    id="mod-rename"
                    v-model="rename.subject"
                    maxlength="120"
                    :class="input"
                />
            </div>
            <div class="flex flex-col gap-1">
                <label for="mod-rename-reason" :class="label"
                    >Reason (optional)</label
                >
                <input
                    id="mod-rename-reason"
                    v-model="rename.reason"
                    maxlength="500"
                    :class="input"
                />
            </div>
            <button type="submit" :disabled="rename.processing" :class="go">
                Rename
            </button>
        </form>

        <form
            v-if="panel === 'move'"
            class="grid gap-2 sm:grid-cols-[1fr_1fr_auto] sm:items-end"
            @submit.prevent="move.post(`${base}/move`, keep)"
        >
            <div class="flex flex-col gap-1">
                <label for="mod-move" :class="label">Move to</label>
                <select id="mod-move" v-model="move.forum_id" :class="input">
                    <option v-for="f in forums" :key="f.id" :value="f.id">
                        {{ f.name }}
                    </option>
                </select>
            </div>
            <div class="flex flex-col gap-1">
                <label for="mod-move-reason" :class="label"
                    >Reason (optional)</label
                >
                <input
                    id="mod-move-reason"
                    v-model="move.reason"
                    maxlength="500"
                    :class="input"
                />
            </div>
            <button
                type="submit"
                :disabled="move.processing || move.forum_id === forumId"
                :class="go"
            >
                Move
            </button>
        </form>

        <form
            v-if="panel === 'merge'"
            class="grid gap-2 sm:grid-cols-[1fr_1fr_auto] sm:items-end"
            @submit.prevent="merge.post(`${base}/merge`)"
        >
            <div class="flex flex-col gap-1">
                <label for="mod-merge" :class="label"
                    >Merge into thread number</label
                >
                <input
                    id="mod-merge"
                    v-model="merge.into"
                    inputmode="numeric"
                    aria-describedby="mod-merge-help"
                    :class="input"
                />
            </div>
            <div class="flex flex-col gap-1">
                <label for="mod-merge-reason" :class="label"
                    >Reason (optional)</label
                >
                <input
                    id="mod-merge-reason"
                    v-model="merge.reason"
                    maxlength="500"
                    :class="input"
                />
            </div>
            <button type="submit" :disabled="merge.processing" :class="go">
                Merge
            </button>
            <p
                id="mod-merge-help"
                class="m-0 text-[13px] text-subtle sm:col-span-3"
            >
                The number is in the other thread’s address
                (/forums/t/<strong>1300</strong>/…). Every post here moves
                there, in date order, and this address leads to it.
            </p>
            <p
                v-if="merge.errors.into"
                role="alert"
                class="m-0 text-sm text-destructive sm:col-span-3"
            >
                {{ merge.errors.into }}
            </p>
        </form>

        <form
            v-if="panel === 'split'"
            class="flex flex-col gap-2"
            @submit.prevent="doSplit"
        >
            <p class="m-0 text-[13px] text-subtle" aria-live="polite">
                Tick “Split off” on the replies to move ({{ selected.length }}
                chosen; on this page only).
            </p>
            <div class="grid gap-2 sm:grid-cols-2">
                <div class="flex flex-col gap-1">
                    <label for="mod-split" :class="label"
                        >New thread’s title</label
                    >
                    <input
                        id="mod-split"
                        v-model="split.subject"
                        maxlength="120"
                        :class="input"
                    />
                </div>
                <div class="flex flex-col gap-1">
                    <label for="mod-split-forum" :class="label">In forum</label>
                    <select
                        id="mod-split-forum"
                        v-model="split.forum_id"
                        :class="input"
                    >
                        <option v-for="f in forums" :key="f.id" :value="f.id">
                            {{ f.name }}
                        </option>
                    </select>
                </div>
            </div>
            <p
                v-if="split.errors.posts || split.errors.subject"
                role="alert"
                class="m-0 text-sm text-destructive"
            >
                {{ split.errors.posts ?? split.errors.subject }}
            </p>
            <div>
                <button
                    type="submit"
                    :disabled="split.processing || selected.length === 0"
                    :class="go"
                >
                    Split {{ selected.length || '' }} into a new thread
                </button>
            </div>
        </form>

        <form
            v-if="panel === 'hide' || panel === 'delete'"
            class="grid gap-2 sm:grid-cols-[1fr_auto] sm:items-end"
            @submit.prevent="panel === 'hide' ? hide() : destroy()"
        >
            <div class="flex flex-col gap-1">
                <label for="mod-thread-reason" :class="label"
                    >Reason, for the log (optional)</label
                >
                <input
                    id="mod-thread-reason"
                    v-model="reason"
                    maxlength="500"
                    :class="input"
                />
            </div>
            <button type="submit" :class="go">
                {{
                    panel === 'hide' ? 'Hide the thread' : 'Delete it for good'
                }}
            </button>
        </form>
    </section>
</template>
