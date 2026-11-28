<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import PostEditor from '@/components/editor/PostEditor.vue';
import { useDates } from '@/composables/useDates';
import type { MessageCard } from '@/types/messages';

/**
 * One message in a conversation, laid out like a forum post: the account's
 * panel on wide screens, a compact author line on phones. Messages are
 * always the account's; a "re:" line links the character it is about.
 */
const props = defineProps<{
    message: MessageCard;
    canReport?: boolean;
}>();

const emit = defineEmits<{ quote: [message: MessageCard] }>();

const { format, relative } = useDates();

const editing = ref(false);
const edit = useForm({ message: props.message.source, reason: '' });

function saveEdit(): void {
    edit.patch(`/messages/m/${props.message.id}`, {
        preserveScroll: true,
        onSuccess: () => (editing.value = false),
    });
}

function cancelEdit(): void {
    edit.reset();
    edit.clearErrors();
    editing.value = false;
}

const reporting = ref(false);
const report = useForm({ reason: '' });

function sendReport(): void {
    report.post(`/messages/m/${props.message.id}/report`, {
        preserveScroll: true,
        onSuccess: () => {
            report.reset();
            reporting.value = false;
        },
    });
}

const action =
    'min-h-10 rounded border-0 bg-transparent px-3 text-[13px] font-semibold text-link hover:text-link-hover';
</script>

<template>
    <article
        :id="`m${message.id}`"
        :aria-label="`Message ${message.number} from ${message.author.name}`"
        class="flex scroll-mt-4 flex-wrap overflow-hidden rounded border border-line bg-surface"
    >
        <aside
            class="hidden max-w-full flex-[1_1_200px] flex-col gap-2 border-r border-line bg-chip/40 p-5 sm:flex"
        >
            <img
                v-if="message.author.avatar"
                :src="message.author.avatar"
                alt=""
                width="160"
                height="240"
                class="aspect-[2/3] w-full max-w-40 rounded bg-chip object-contain"
                loading="lazy"
            />
            <div
                v-else
                aria-hidden="true"
                class="flex aspect-[2/3] w-full max-w-40 items-center justify-center rounded bg-chip font-display text-[34px] font-bold text-ink"
            >
                {{ message.author.initials }}
            </div>
            <a
                v-if="message.author.url"
                :href="message.author.url"
                class="font-display text-[22px] font-bold tracking-[0.02em] break-words text-ink uppercase no-underline hover:text-link"
                >{{ message.author.name }}</a
            >
            <span
                v-else
                class="font-display text-[22px] font-bold tracking-[0.02em] break-words uppercase"
                >{{ message.author.name }}</span
            >
            <span class="text-xs text-subtle">Account</span>
        </aside>

        <div
            class="flex min-w-0 flex-[999_1_480px] flex-col gap-3.5 p-3 sm:px-6 sm:py-5"
        >
            <div class="flex items-center gap-2.5 sm:hidden">
                <img
                    v-if="message.author.avatar"
                    :src="message.author.avatar"
                    alt=""
                    width="40"
                    height="60"
                    class="aspect-[2/3] w-10 flex-none rounded bg-chip object-contain"
                    loading="lazy"
                />
                <div
                    v-else
                    aria-hidden="true"
                    class="flex aspect-[2/3] w-10 flex-none items-center justify-center rounded bg-chip font-display text-[15px] font-bold text-ink"
                >
                    {{ message.author.initials }}
                </div>
                <div class="flex min-w-0 flex-1 flex-col gap-0.5">
                    <a
                        v-if="message.author.url"
                        :href="message.author.url"
                        class="truncate text-[15px] font-semibold text-ink no-underline"
                        >{{ message.author.name }}</a
                    >
                    <span v-else class="truncate text-[15px] font-semibold">{{
                        message.author.name
                    }}</span>
                    <span class="text-xs text-subtle">{{
                        relative(message.createdAt)
                    }}</span>
                </div>
            </div>

            <div
                class="hidden flex-wrap justify-between gap-2 text-[13px] text-subtle sm:flex"
            >
                <a
                    :href="message.url"
                    class="font-mono text-subtle no-underline hover:text-link"
                    >{{ format(message.createdAt) }}</a
                >
                <a :href="message.url" class="no-underline"
                    >#{{ message.number }}</a
                >
            </div>

            <p
                v-if="message.about"
                class="m-0 flex flex-wrap items-center gap-1.5 text-sm"
            >
                <span
                    class="rounded-xs bg-chip px-2 py-[3px] text-[11px] font-bold tracking-[0.08em] text-subtle uppercase"
                    >Re</span
                >
                <a v-if="message.about.url" :href="message.about.url">{{
                    message.about.name
                }}</a>
                <span v-else>{{ message.about.name }}</span>
            </p>

            <form
                v-if="editing"
                class="flex flex-col gap-3"
                @submit.prevent="saveEdit"
            >
                <div class="flex flex-col gap-1.5">
                    <label
                        :for="`reason-${message.id}`"
                        class="text-[13px] font-semibold text-subtle"
                        >Why you edited it (optional, shown under the
                        message)</label
                    >
                    <input
                        :id="`reason-${message.id}`"
                        v-model="edit.reason"
                        maxlength="500"
                        class="min-h-11 rounded border border-line bg-ground px-3 text-ink"
                    />
                </div>
                <PostEditor
                    :id="`edit-${message.id}`"
                    v-model="edit.message"
                    label="Edit your message"
                    :flavour="message.format"
                    :draft-key="`message:${message.id}`"
                    :error="edit.errors.message"
                />
                <div class="flex gap-2">
                    <button
                        type="submit"
                        :disabled="edit.processing"
                        class="min-h-11 rounded bg-action px-5 font-semibold text-white"
                    >
                        Save
                    </button>
                    <button type="button" :class="action" @click="cancelEdit">
                        Cancel
                    </button>
                </div>
            </form>

            <!-- eslint-disable-next-line vue/no-v-html -- rendered and cleaned on the server -->
            <div
                v-else
                class="fa-post text-[17px] leading-[1.7]"
                v-html="message.html"
            />

            <p
                v-if="message.editedAt && !editing"
                class="m-0 text-xs text-subtle italic"
            >
                Edited {{ format(message.editedAt)
                }}<template v-if="message.edit?.reason"
                    >: {{ message.edit.reason }}</template
                ><template v-if="message.edit?.historyUrl">
                    ·
                    <a :href="message.edit.historyUrl" class="not-italic"
                        >earlier versions</a
                    ></template
                >
            </p>

            <div class="flex flex-wrap gap-1">
                <button
                    type="button"
                    :class="action"
                    @click="emit('quote', message)"
                >
                    Quote
                </button>
                <button
                    v-if="message.canEdit && !editing"
                    type="button"
                    :class="action"
                    @click="editing = true"
                >
                    Edit
                </button>
                <button
                    v-if="canReport && !message.isMine"
                    type="button"
                    :class="action"
                    :aria-expanded="reporting ? 'true' : 'false'"
                    @click="reporting = !reporting"
                >
                    Report
                </button>
            </div>

            <form
                v-if="reporting"
                class="flex flex-wrap items-end gap-2 rounded border border-line p-3"
                @submit.prevent="sendReport"
            >
                <div class="flex min-w-0 flex-[1_1_260px] flex-col gap-1">
                    <label
                        :for="`report-${message.id}`"
                        class="text-[13px] font-semibold text-subtle"
                        >What’s wrong with this message? Staff will be able to
                        read this conversation to look into it.</label
                    >
                    <input
                        :id="`report-${message.id}`"
                        v-model="report.reason"
                        maxlength="1000"
                        class="min-h-11 rounded border border-line bg-ground px-3 text-ink"
                    />
                </div>
                <button
                    type="submit"
                    :disabled="report.processing"
                    class="min-h-11 rounded bg-action px-4 font-semibold text-white"
                >
                    Send report
                </button>
                <p
                    v-if="report.errors.reason"
                    class="m-0 w-full text-sm text-destructive"
                >
                    {{ report.errors.reason }}
                </p>
            </form>
        </div>
    </article>
</template>
