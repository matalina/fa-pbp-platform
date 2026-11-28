<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import PageHead from '@/components/PageHead.vue';
import { useDates } from '@/composables/useDates';

defineProps<{
    conversation: { id: number; subject: string; url: string };
    message: {
        url: string;
        by: string;
        html: string;
        editedAt: string | null;
        reason: string | null;
    };
    revisions: {
        id: number;
        replacedAt: string | null;
        reason: string | null;
        html: string;
    }[];
}>();

const { format } = useDates();

const heading =
    'm-0 font-display text-lg font-semibold tracking-[0.12em] text-subtle uppercase';
const body =
    'fa-post rounded border border-line bg-surface p-5 text-[17px] leading-[1.7]';
</script>

<template>
    <PageHead :title="`Edit history: ${conversation.subject}`" noindex />

    <div class="flex flex-col gap-6">
        <div class="flex flex-col gap-2">
            <p class="fa-kicker">Edit history</p>
            <h1 class="fa-heading m-0 text-[32px] leading-none sm:text-[40px]">
                {{ conversation.subject }}
            </h1>
            <p class="m-0 text-subtle">
                A private message from {{ message.by }}; only the people in the
                conversation can see this.
                <Link :href="message.url">Back to the message</Link>
            </p>
        </div>

        <section aria-labelledby="history-now" class="flex flex-col gap-2">
            <h2 id="history-now" :class="heading">
                Now<template v-if="message.editedAt">
                    (edited {{ format(message.editedAt) }})</template
                >
            </h2>
            <!-- eslint-disable-next-line vue/no-v-html -- rendered and cleaned on the server -->
            <div :class="body" v-html="message.html" />
        </section>

        <section
            v-for="(rev, i) in revisions"
            :key="rev.id"
            :aria-labelledby="`rev-${rev.id}`"
            class="flex flex-col gap-2"
        >
            <h2 :id="`rev-${rev.id}`" :class="heading">
                Version {{ revisions.length - i }}
            </h2>
            <p class="m-0 text-[13px] text-subtle">
                Replaced {{ format(rev.replacedAt)
                }}<template v-if="rev.reason">: “{{ rev.reason }}”</template>
            </p>
            <!-- eslint-disable-next-line vue/no-v-html -- rendered and cleaned on the server -->
            <div :class="body" v-html="rev.html" />
        </section>
    </div>
</template>
