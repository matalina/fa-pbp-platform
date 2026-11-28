<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import PostEditor from '@/components/editor/PostEditor.vue';
import NamePicker from '@/components/messages/NamePicker.vue';
import PageHead from '@/components/PageHead.vue';
import { findCharacters, findRecipients } from '@/lib/messages';
import type { Draft } from '@/types/forums';
import type { Picked } from '@/types/messages';

const props = defineProps<{
    to: Picked[];
    draft: Draft | null;
    maxPeople: number;
}>();

const people = ref<Picked[]>(props.to);
const about = ref<Picked[]>([]);

const form = useForm({
    subject: props.draft?.subject ?? '',
    message: props.draft?.message ?? '',
});

const toError = computed(() => {
    const errors = form.errors as Record<string, string | undefined>;

    return errors.to ?? errors['to.0'] ?? '';
});

function submit(): void {
    form.transform((data) => ({
        ...data,
        to: people.value.map((p) => p.id),
        about: about.value[0]?.id ?? null,
    })).post('/messages');
}
</script>

<template>
    <PageHead title="New private message" noindex />

    <div class="flex flex-col gap-5">
        <nav aria-label="Breadcrumb" class="text-[13px] text-subtle">
            <Link href="/messages">Messages</Link> / New
        </nav>

        <div class="flex flex-col gap-2">
            <p class="fa-kicker">Private messages</p>
            <h1 class="fa-heading m-0 text-[28px] leading-none sm:text-[44px]">
                New message
            </h1>
            <p class="m-0 max-w-[60ch] text-subtle">
                Messages are sent as your account, never as a character. Only
                the people in the conversation can read it.
            </p>
        </div>

        <form
            class="flex flex-col gap-4 rounded border border-line bg-surface p-4 sm:px-6 sm:py-5"
            @submit.prevent="submit"
        >
            <NamePicker
                id="message-to"
                v-model="people"
                label="To"
                :search="findRecipients"
                :max="maxPeople"
                placeholder="An account name, or a character they play"
                :error="toError"
            />

            <div class="flex flex-col gap-1.5">
                <label
                    for="message-subject"
                    class="text-[13px] font-semibold text-subtle"
                    >Subject</label
                >
                <input
                    id="message-subject"
                    v-model="form.subject"
                    maxlength="120"
                    required
                    class="min-h-11 rounded border border-line bg-ground px-3 text-ink"
                />
                <p
                    v-if="form.errors.subject"
                    class="m-0 text-sm text-destructive"
                >
                    {{ form.errors.subject }}
                </p>
            </div>

            <NamePicker
                id="message-about"
                v-model="about"
                label="Re: a character (optional)"
                :search="findCharacters"
                :max="1"
                placeholder="A character’s name"
                hint="Links the character’s profile at the top of your message. It is still sent as your account."
            />

            <PostEditor
                id="message-text"
                v-model="form.message"
                label="Message"
                :rows="8"
                draft-key="pm:0"
                :draft-subject="form.subject"
                :draft-saved-at="draft?.savedAt ?? null"
                :error="form.errors.message"
            />

            <div class="flex flex-wrap items-center justify-end gap-3">
                <Link
                    href="/messages"
                    class="inline-flex min-h-11 items-center px-3 font-semibold"
                    >Cancel</Link
                >
                <button
                    type="submit"
                    :disabled="
                        form.processing ||
                        !form.message.trim() ||
                        !form.subject.trim() ||
                        people.length === 0
                    "
                    class="min-h-11 rounded bg-action px-[22px] text-[15px] font-semibold text-white disabled:opacity-60"
                >
                    Send
                </button>
            </div>
        </form>
    </div>
</template>
