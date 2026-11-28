<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import type { PostCard } from '@/types/forums';

/**
 * A moderator's tools for one post: hide or restore, delete for good, and
 * change who it shows as (any character, or an account). Every action
 * takes an optional reason and goes in the moderation log.
 */
const props = defineProps<{ post: PostCard }>();

const open = ref<'identity' | 'delete' | 'hide' | null>(null);
const reason = ref('');

const identity = useForm({
    identity: props.post.identity,
    account: '',
    reason: '',
});

function toggle(which: 'identity' | 'delete' | 'hide'): void {
    open.value = open.value === which ? null : which;
    reason.value = '';
}

function hide(): void {
    router.post(
        `/forums/p/${props.post.id}/hide`,
        { reason: reason.value },
        { preserveScroll: true, onSuccess: () => (open.value = null) },
    );
}

function restore(): void {
    router.post(
        `/forums/p/${props.post.id}/restore`,
        {},
        { preserveScroll: true },
    );
}

function destroy(): void {
    router.delete(`/forums/p/${props.post.id}`, {
        data: { reason: reason.value },
    });
}

function saveIdentity(): void {
    identity.patch(`/forums/p/${props.post.id}/moderate-identity`, {
        preserveScroll: true,
        onSuccess: () => (open.value = null),
    });
}

const tool =
    'min-h-10 rounded border-0 bg-transparent px-3 text-[13px] font-semibold text-link hover:text-link-hover';
const input =
    'min-h-11 w-full rounded border border-line bg-ground px-3 text-ink';
</script>

<template>
    <div
        class="flex flex-col gap-2 rounded border border-dashed border-line p-2"
        role="group"
        :aria-label="`Moderate post ${post.number}`"
    >
        <div class="flex flex-wrap items-center gap-1">
            <span
                class="px-2 text-xs font-semibold tracking-[0.08em] text-subtle uppercase"
                >Moderate</span
            >
            <button
                v-if="post.isHidden"
                type="button"
                :class="tool"
                @click="restore"
            >
                Restore
            </button>
            <button
                v-else-if="!post.isFirst"
                type="button"
                :class="tool"
                :aria-expanded="open === 'hide' ? 'true' : 'false'"
                @click="toggle('hide')"
            >
                Hide
            </button>
            <button
                v-if="!post.isFirst"
                type="button"
                :class="tool"
                :aria-expanded="open === 'delete' ? 'true' : 'false'"
                @click="toggle('delete')"
            >
                Delete for good
            </button>
            <button
                type="button"
                :class="tool"
                :aria-expanded="open === 'identity' ? 'true' : 'false'"
                @click="toggle('identity')"
            >
                Change who it shows as
            </button>
        </div>

        <form
            v-if="open === 'hide' || open === 'delete'"
            class="flex flex-wrap items-end gap-2"
            @submit.prevent="open === 'hide' ? hide() : destroy()"
        >
            <div class="flex min-w-0 flex-[1_1_240px] flex-col gap-1">
                <label
                    :for="`mod-reason-${post.id}`"
                    class="text-[13px] font-semibold text-subtle"
                    >Reason, for the log (optional)</label
                >
                <input
                    :id="`mod-reason-${post.id}`"
                    v-model="reason"
                    maxlength="500"
                    :class="input"
                />
            </div>
            <button
                type="submit"
                class="min-h-11 rounded bg-action px-4 font-semibold text-white"
            >
                {{ open === 'hide' ? 'Hide the post' : 'Delete it for good' }}
            </button>
            <p
                v-if="open === 'delete'"
                class="m-0 w-full text-[13px] text-subtle"
            >
                This can’t be undone. The log keeps who wrote it and an excerpt.
            </p>
        </form>

        <form
            v-if="open === 'identity'"
            class="flex flex-col gap-2"
            @submit.prevent="saveIdentity"
        >
            <div class="grid gap-2 sm:grid-cols-2">
                <div class="flex flex-col gap-1">
                    <label
                        :for="`mod-identity-${post.id}`"
                        class="text-[13px] font-semibold text-subtle"
                        >Show as</label
                    >
                    <input
                        :id="`mod-identity-${post.id}`"
                        v-model="identity.identity"
                        placeholder="account, or character:42"
                        :aria-describedby="`mod-identity-help-${post.id}`"
                        :class="input"
                    />
                </div>
                <div
                    v-if="identity.identity === 'account'"
                    class="flex flex-col gap-1"
                >
                    <label
                        :for="`mod-account-${post.id}`"
                        class="text-[13px] font-semibold text-subtle"
                        >Account name (empty: the author’s own)</label
                    >
                    <input
                        :id="`mod-account-${post.id}`"
                        v-model="identity.account"
                        :class="input"
                    />
                </div>
            </div>
            <p
                :id="`mod-identity-help-${post.id}`"
                class="m-0 text-[13px] text-subtle"
            >
                Type <code>account</code>, or <code>character:</code> and the
                character’s number from its profile address. A character’s own
                posts move to its owner; shared characters keep the author.
            </p>
            <div class="flex flex-col gap-1">
                <label
                    :for="`mod-identity-reason-${post.id}`"
                    class="text-[13px] font-semibold text-subtle"
                    >Reason, for the log (optional)</label
                >
                <input
                    :id="`mod-identity-reason-${post.id}`"
                    v-model="identity.reason"
                    maxlength="500"
                    :class="input"
                />
            </div>
            <p
                v-if="identity.errors.identity || identity.errors.account"
                role="alert"
                class="m-0 text-sm text-destructive"
            >
                {{ identity.errors.identity ?? identity.errors.account }}
            </p>
            <div>
                <button
                    type="submit"
                    :disabled="identity.processing"
                    class="min-h-11 rounded bg-action px-4 font-semibold text-white"
                >
                    Change
                </button>
            </div>
        </form>
    </div>
</template>
