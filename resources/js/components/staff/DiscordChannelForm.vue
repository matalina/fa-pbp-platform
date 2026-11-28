<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { useDates } from '@/composables/useDates';
import type { DiscordChannelRow, DiscordForum } from '@/types/discord';

const props = defineProps<{
    channel: DiscordChannelRow | null;
    forums: DiscordForum[];
}>();

const { relative } = useDates();
const prefix = computed(() => `discord-${props.channel?.id ?? 'new'}`);

const form = useForm({
    name: props.channel?.name ?? '',
    webhook_url: '',
    send_threads: props.channel?.sendThreads ?? true,
    send_posts: props.channel?.sendPosts ?? true,
    send_characters: props.channel?.sendCharacters ?? false,
    is_active: props.channel?.isActive ?? true,
    forums: [...(props.channel?.forums ?? [])],
});

// "All public forums": tick or untick every forum that can be sent.
const pickable = computed(() =>
    props.forums.filter((f) => f.public && !f.isCategory).map((f) => f.id),
);
const allPicked = computed(
    () =>
        pickable.value.length > 0 &&
        pickable.value.every((id) => form.forums.includes(id)),
);
const somePicked = computed(
    () =>
        !allPicked.value &&
        pickable.value.some((id) => form.forums.includes(id)),
);

function toggleAll(on: boolean): void {
    form.forums = on ? [...pickable.value] : [];
}

function save(): void {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            form.webhook_url = '';

            if (!props.channel) {
                form.reset();
            }
        },
    };

    if (props.channel) {
        form.put(`/staff/discord/${props.channel.id}`, options);
    } else {
        form.post('/staff/discord', options);
    }
}

function remove(): void {
    if (props.channel && window.confirm(`Remove ${props.channel.name}?`)) {
        router.delete(`/staff/discord/${props.channel.id}`, {
            preserveScroll: true,
        });
    }
}

function test(): void {
    if (props.channel) {
        router.post(
            `/staff/discord/${props.channel.id}/test`,
            {},
            { preserveScroll: true },
        );
    }
}
</script>

<template>
    <form
        class="flex flex-col gap-4 rounded border border-line bg-surface p-4 sm:p-5"
        @submit.prevent="save"
    >
        <div class="flex flex-col gap-1">
            <label :for="`${prefix}-name`" class="font-semibold">Name</label>
            <input
                :id="`${prefix}-name`"
                v-model="form.name"
                type="text"
                maxlength="80"
                placeholder="IC activity"
                class="min-h-11 rounded border border-line bg-ground px-3 text-ink"
            />
            <InputError :message="form.errors.name" />
        </div>

        <div class="flex flex-col gap-1">
            <label :for="`${prefix}-webhook`" class="font-semibold"
                >Webhook address</label
            >
            <p :id="`${prefix}-webhook-help`" class="m-0 text-sm text-subtle">
                <template v-if="channel">
                    Saved ({{ channel.webhook }}). Leave blank to keep it.
                </template>
                <template v-else>
                    In Discord: Channel settings → Integrations → Webhooks →
                    Copy webhook URL.
                </template>
                It’s kept secret: only the site uses it.
            </p>
            <input
                :id="`${prefix}-webhook`"
                v-model="form.webhook_url"
                type="password"
                autocomplete="off"
                :aria-describedby="`${prefix}-webhook-help`"
                class="min-h-11 rounded border border-line bg-ground px-3 font-mono text-sm text-ink"
            />
            <InputError :message="form.errors.webhook_url" />
        </div>

        <fieldset class="m-0 flex flex-col gap-2 border-0 p-0">
            <legend class="mb-1 font-semibold">Send</legend>
            <label class="flex items-center gap-3">
                <input
                    v-model="form.send_threads"
                    type="checkbox"
                    class="size-[18px] accent-brand"
                />
                New threads
            </label>
            <label class="flex items-center gap-3">
                <input
                    v-model="form.send_posts"
                    type="checkbox"
                    class="size-[18px] accent-brand"
                />
                New replies
            </label>
            <label class="flex items-center gap-3">
                <input
                    v-model="form.send_characters"
                    type="checkbox"
                    class="size-[18px] accent-brand"
                />
                Newly approved characters
            </label>
            <label class="flex items-center gap-3">
                <input
                    v-model="form.is_active"
                    type="checkbox"
                    class="size-[18px] accent-brand"
                />
                On (untick to pause this channel)
            </label>
        </fieldset>

        <fieldset class="m-0 flex flex-col gap-1 border-0 p-0">
            <legend class="mb-1 font-semibold">From these forums</legend>
            <p class="m-0 mb-1 text-sm text-subtle">
                Only forums everyone can read can be sent. Members-only and
                private forums never are, and neither are NSFW threads or posts.
            </p>
            <label
                class="flex min-h-11 items-center gap-3 border-b border-line pb-1 font-semibold"
            >
                <input
                    type="checkbox"
                    class="size-[18px] accent-brand"
                    :checked="allPicked"
                    :indeterminate="somePicked"
                    :disabled="pickable.length === 0"
                    @change="
                        toggleAll(($event.target as HTMLInputElement).checked)
                    "
                />
                All public forums
            </label>
            <template v-for="forum in forums" :key="forum.id">
                <p
                    v-if="forum.isCategory"
                    class="m-0 mt-2 font-display text-sm font-semibold tracking-[0.08em] text-subtle uppercase"
                    :style="{ paddingLeft: `${forum.depth * 1.25}rem` }"
                >
                    {{ forum.name }}
                </p>
                <label
                    v-else
                    class="flex min-h-9 items-center gap-3"
                    :class="forum.public ? '' : 'text-subtle'"
                    :style="{ paddingLeft: `${forum.depth * 1.25}rem` }"
                >
                    <input
                        v-model="form.forums"
                        type="checkbox"
                        :value="forum.id"
                        :disabled="!forum.public"
                        class="size-[18px] accent-brand"
                    />
                    {{ forum.name }}
                    <span v-if="!forum.public" class="text-xs"
                        >(not public)</span
                    >
                </label>
            </template>
        </fieldset>

        <p
            v-if="channel?.lastError"
            class="m-0 rounded bg-amber-bg p-3 text-sm text-amber-ink"
            role="status"
        >
            Last problem: {{ channel.lastError }}
        </p>
        <p v-else-if="channel?.lastSentAt" class="m-0 text-sm text-subtle">
            Last sent {{ relative(channel.lastSentAt) }}.
        </p>

        <div class="flex flex-wrap gap-2">
            <Button type="submit" class="min-h-11" :disabled="form.processing">
                {{ channel ? 'Save' : 'Add channel' }}
            </Button>
            <template v-if="channel">
                <Button
                    type="button"
                    variant="outline"
                    class="min-h-11"
                    @click="test"
                    >Send a test message</Button
                >
                <Button
                    type="button"
                    variant="ghost"
                    class="min-h-11"
                    @click="remove"
                    >Remove</Button
                >
            </template>
        </div>
    </form>
</template>
