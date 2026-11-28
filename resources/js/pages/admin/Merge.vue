<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import PageHead from '@/components/PageHead.vue';

type Person = { id: number; name: string; url: string };

const props = defineProps<{
    form: { source: string; target: string; mode: 'character' | 'person' };
    preview: {
        source: Person;
        target: Person;
        counts: {
            characters: number;
            posts: number;
            accountPosts: number;
            threads: number;
            conversations: number;
            messages: number;
            groups: number;
            comments: number;
            chat: number;
            files: number;
            asCharacter: string | null;
        };
    } | null;
    problem: string | null;
}>();

const source = ref(props.form.source);
const target = ref(props.form.target);
const mode = ref(props.form.mode);

function check(): void {
    router.get(
        '/admin/merge',
        { source: source.value, target: target.value, mode: mode.value },
        { preserveState: true },
    );
}

const confirmForm = useForm({
    source: props.preview?.source.id ?? 0,
    target: props.preview?.target.id ?? 0,
    mode: props.form.mode,
});

function merge(): void {
    if (
        props.preview &&
        window.confirm(
            `Merge ${props.preview.source.name} into ${props.preview.target.name}? ${props.preview.source.name} can’t sign in afterwards.`,
        )
    ) {
        confirmForm.post('/admin/merge');
    }
}

const field =
    'min-h-11 w-full rounded border border-line bg-ground px-3 text-ink';
const button =
    'min-h-11 rounded border border-line bg-ground px-4 font-semibold disabled:opacity-50';
const card =
    'flex flex-col gap-4 rounded border border-line bg-surface p-5 sm:p-6';
</script>

<template>
    <PageHead title="Merge accounts" />

    <div class="flex max-w-3xl flex-col gap-6">
        <div>
            <p class="fa-kicker">People</p>
            <h1 class="fa-heading m-0 text-[36px] leading-none sm:text-[44px]">
                Merge accounts
            </h1>
            <p class="mt-2 max-w-[70ch] text-subtle">
                For a returning player who wants their old characters: fold
                their old login into the one they use now. You’ll see what
                changes before anything happens.
            </p>
        </div>

        <form :class="card" @submit.prevent="check">
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="flex flex-col gap-1.5">
                    <label for="source" class="text-[13px] font-semibold"
                        >Old login</label
                    >
                    <input
                        id="source"
                        v-model="source"
                        required
                        :class="field"
                    />
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="target" class="text-[13px] font-semibold"
                        >Into the account</label
                    >
                    <input
                        id="target"
                        v-model="target"
                        required
                        :class="field"
                    />
                </div>
            </div>
            <fieldset class="m-0 flex flex-col gap-1 border-0 p-0">
                <legend class="mb-2 text-[13px] font-semibold">
                    The old login comes over
                </legend>
                <label class="flex min-h-11 items-start gap-3">
                    <input
                        v-model="mode"
                        type="radio"
                        value="character"
                        class="mt-1"
                    />
                    <span
                        ><strong>As a character.</strong> Its posts show as the
                        account posting as the old login’s character.</span
                    >
                </label>
                <label class="flex min-h-11 items-start gap-3">
                    <input
                        v-model="mode"
                        type="radio"
                        value="person"
                        class="mt-1"
                    />
                    <span
                        ><strong>As the same person.</strong> Its posts,
                        messages and groups move to the account itself.</span
                    >
                </label>
            </fieldset>
            <p class="m-0 text-sm text-subtle">
                Either way its characters and conversations move too, and the
                old login can’t sign in again; its page redirects.
            </p>
            <div>
                <button type="submit" :class="button">Check</button>
            </div>
        </form>

        <p
            v-if="problem"
            role="alert"
            class="m-0 rounded bg-amber-bg px-4 py-3 text-amber-ink"
        >
            {{ problem }}
        </p>

        <section v-if="preview" :class="card" aria-labelledby="preview-h">
            <h2 id="preview-h" class="m-0 text-lg font-semibold">
                <Link :href="preview.source.url">{{
                    preview.source.name
                }}</Link>
                →
                <Link :href="preview.target.url">{{
                    preview.target.name
                }}</Link>
            </h2>
            <ul class="m-0 flex list-disc flex-col gap-1 pl-5 text-sm">
                <li>{{ preview.counts.characters }} characters move</li>
                <li>
                    {{ preview.counts.posts }} posts move<template
                        v-if="
                            preview.counts.asCharacter &&
                            preview.counts.accountPosts
                        "
                        >; {{ preview.counts.accountPosts }} made as the account
                        show as {{ preview.counts.asCharacter }}</template
                    >
                </li>
                <li>{{ preview.counts.threads }} threads started move</li>
                <li>
                    {{ preview.counts.conversations }} conversations and
                    {{ preview.counts.messages }} messages move
                </li>
                <li v-if="form.mode === 'person'">
                    {{ preview.counts.groups }} group memberships move
                </li>
                <li v-else>
                    {{ preview.counts.groups }} group memberships are dropped
                </li>
                <li>
                    {{ preview.counts.comments }} comments,
                    {{ preview.counts.chat }} chat messages and
                    {{ preview.counts.files }} files move
                </li>
            </ul>
            <InputError :message="confirmForm.errors.source" />
            <div>
                <button
                    type="button"
                    :class="button"
                    :disabled="confirmForm.processing"
                    @click="merge"
                >
                    Merge
                </button>
            </div>
        </section>
    </div>
</template>
