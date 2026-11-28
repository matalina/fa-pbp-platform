<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import PageHead from '@/components/PageHead.vue';
import { useDates } from '@/composables/useDates';

defineProps<{
    post: {
        id: number;
        url: string;
        thread: string;
        author: string;
        current: string;
        editedAt: string | null;
    };
    revisions: {
        id: number;
        subject: string | null;
        html: string;
        replacedAt: string | null;
        by: string | null;
        byModerator: boolean;
        byAuthor: boolean;
        reason: string | null;
    }[];
}>();

const { format } = useDates();
</script>

<template>
    <PageHead :title="`Edit history: ${post.thread}`" noindex />

    <div class="flex flex-col gap-6">
        <div class="flex flex-col gap-2">
            <p class="fa-kicker">Edit history</p>
            <h1 class="fa-heading m-0 text-[32px] leading-none sm:text-[40px]">
                {{ post.thread }}
            </h1>
            <p class="m-0 text-subtle">
                A post by {{ post.author }}.
                <Link :href="post.url">Back to the post</Link>
            </p>
        </div>

        <section aria-labelledby="history-now" class="flex flex-col gap-2">
            <h2
                id="history-now"
                class="m-0 font-display text-lg font-semibold tracking-[0.12em] text-subtle uppercase"
            >
                Now<template v-if="post.editedAt">
                    (edited {{ format(post.editedAt) }})</template
                >
            </h2>
            <!-- eslint-disable-next-line vue/no-v-html -- rendered and cleaned on the server -->
            <div
                class="fa-post rounded border border-line bg-surface p-5 text-[17px] leading-[1.7]"
                v-html="post.current"
            />
        </section>

        <section
            v-for="(rev, i) in revisions"
            :key="rev.id"
            :aria-labelledby="`rev-${rev.id}`"
            class="flex flex-col gap-2"
        >
            <h2
                :id="`rev-${rev.id}`"
                class="m-0 font-display text-lg font-semibold tracking-[0.12em] text-subtle uppercase"
            >
                Version {{ revisions.length - i }}
            </h2>
            <p class="m-0 text-[13px] text-subtle">
                Replaced {{ format(rev.replacedAt)
                }}<template v-if="rev.byAuthor"> by the author</template
                ><template v-else-if="rev.by">
                    by {{ rev.by
                    }}<template v-if="rev.byModerator">
                        (moderator)</template
                    ></template
                ><template v-if="rev.reason">: “{{ rev.reason }}”</template>
                <template v-if="rev.subject">
                    · title then: {{ rev.subject }}</template
                >
            </p>
            <!-- eslint-disable-next-line vue/no-v-html -- rendered and cleaned on the server -->
            <div
                class="fa-post rounded border border-line bg-surface p-5 text-[17px] leading-[1.7]"
                v-html="rev.html"
            />
        </section>
    </div>
</template>
