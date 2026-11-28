<script setup lang="ts">
import { router, useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import PageHead from '@/components/PageHead.vue';
import { Button } from '@/components/ui/button';
import { useDates } from '@/composables/useDates';

const props = defineProps<{
    channels: { id: number; name: string }[];
    preview: { channel: number | null; before: string; count: number } | null;
    keepMonths: number | null;
    runs: {
        at: string | null;
        by: string;
        channel: string;
        before: string | null;
        deleted: number;
    }[];
}>();

const page = usePage<{ errors: Record<string, string> }>();
const { format, formatDate } = useDates();

const channel = ref<number | null>(props.preview?.channel ?? null);
const before = ref(props.preview?.before ?? '');

function check(): void {
    router.get(
        '/admin/chat-trim',
        { channel: channel.value ?? undefined, before: before.value },
        { preserveScroll: true, preserveState: true, only: ['preview'] },
    );
}

function trim(): void {
    if (!props.preview) {
        return;
    }

    const where =
        props.channels.find((c) => c.id === props.preview?.channel)?.name ??
        'all channels';

    if (
        !window.confirm(
            `Delete ${props.preview.count} messages in ${where} for good? This can’t be undone.`,
        )
    ) {
        return;
    }

    router.post(
        '/admin/chat-trim',
        {
            channel: props.preview.channel,
            before: props.preview.before,
            count: props.preview.count,
        },
        { preserveScroll: true },
    );
}

const schedule = useForm({ keep_months: props.keepMonths });

function saveSchedule(): void {
    schedule.put('/admin/chat-trim/schedule', { preserveScroll: true });
}
</script>

<template>
    <PageHead title="Chat trim" />

    <div class="flex max-w-3xl flex-col gap-8">
        <div>
            <p class="fa-kicker">Admin</p>
            <h1
                class="font-display text-[44px] leading-none font-bold tracking-[0.03em] uppercase"
            >
                Chat trim
            </h1>
            <p class="mt-2 text-subtle">
                Chat history is kept forever unless you trim it. Pick a channel
                (or all) and a date, check how many messages will go, then
                confirm: everything before that date is deleted for good.
            </p>
        </div>

        <section
            aria-labelledby="trim-now"
            class="flex flex-col gap-4 rounded border border-line bg-surface p-4 sm:p-5"
        >
            <h2 id="trim-now" class="m-0 text-lg font-semibold">Trim now</h2>
            <form
                class="flex flex-wrap items-end gap-4"
                @submit.prevent="check"
            >
                <div class="flex flex-col gap-1">
                    <label for="trim-channel" class="font-semibold"
                        >Channel</label
                    >
                    <select
                        id="trim-channel"
                        v-model="channel"
                        class="min-h-11 rounded border border-line bg-ground px-3 text-ink"
                    >
                        <option :value="null">All channels</option>
                        <option v-for="c in channels" :key="c.id" :value="c.id">
                            {{ c.name }}
                        </option>
                    </select>
                </div>
                <div class="flex flex-col gap-1">
                    <label for="trim-before" class="font-semibold"
                        >Delete everything before</label
                    >
                    <input
                        id="trim-before"
                        v-model="before"
                        type="date"
                        required
                        class="min-h-11 rounded border border-line bg-ground px-3 text-ink"
                    />
                </div>
                <Button type="submit" variant="outline" class="min-h-11"
                    >Check</Button
                >
            </form>
            <InputError :message="page.props.errors.before" />
            <div
                v-if="preview"
                role="status"
                class="flex flex-wrap items-center gap-4"
            >
                <p class="m-0">
                    <strong>{{ preview.count }}</strong>
                    {{ preview.count === 1 ? 'message' : 'messages' }} from
                    before {{ preview.before }} will be deleted.
                </p>
                <Button
                    v-if="preview.count > 0"
                    type="button"
                    variant="destructive"
                    class="min-h-11"
                    @click="trim"
                    >Delete them</Button
                >
            </div>
        </section>

        <section
            aria-labelledby="trim-schedule"
            class="flex flex-col gap-3 rounded border border-line bg-surface p-4 sm:p-5"
        >
            <h2 id="trim-schedule" class="m-0 text-lg font-semibold">
                Scheduled trim
            </h2>
            <p class="m-0 text-sm text-subtle">
                Off unless you set it. Runs every night and deletes messages
                older than the months you keep, in every channel.
            </p>
            <form
                class="flex flex-wrap items-end gap-4"
                @submit.prevent="saveSchedule"
            >
                <div class="flex flex-col gap-1">
                    <label for="trim-months" class="font-semibold"
                        >Keep the last (months)</label
                    >
                    <input
                        id="trim-months"
                        v-model.number="schedule.keep_months"
                        type="number"
                        min="1"
                        max="120"
                        placeholder="Off"
                        class="min-h-11 w-36 rounded border border-line bg-ground px-3 text-ink"
                    />
                    <InputError :message="schedule.errors.keep_months" />
                </div>
                <Button
                    type="submit"
                    class="min-h-11"
                    :disabled="schedule.processing"
                    >Save</Button
                >
                <button
                    v-if="keepMonths"
                    type="button"
                    class="min-h-11 text-sm text-subtle"
                    @click="
                        schedule.keep_months = null;
                        saveSchedule();
                    "
                >
                    Turn off
                </button>
            </form>
        </section>

        <section aria-labelledby="trim-runs" class="flex flex-col gap-2">
            <h2 id="trim-runs" class="m-0 text-lg font-semibold">
                Recent trims
            </h2>
            <p v-if="runs.length === 0" class="m-0 text-sm text-subtle">
                None yet.
            </p>
            <ul v-else class="m-0 flex list-none flex-col gap-1 p-0 text-sm">
                <li v-for="(run, i) in runs" :key="i">
                    {{ format(run.at) }} · {{ run.by }} · {{ run.channel }} ·
                    before {{ formatDate(run.before) }} ·
                    {{ run.deleted }} deleted
                </li>
            </ul>
        </section>
    </div>
</template>
