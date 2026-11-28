<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AvatarPicker from '@/components/characters/AvatarPicker.vue';
import InputError from '@/components/InputError.vue';
import PageHead from '@/components/PageHead.vue';
import { Button } from '@/components/ui/button';
import type { ChatBotLine } from '@/types/chat';

const props = defineProps<{
    bot: { name: string; avatar: string | null; announce: boolean };
    defaultChannel: string | null;
    channels: { name: string; botEnabled: boolean }[];
    lines: ChatBotLine[];
}>();

const form = useForm({
    name: props.bot.name,
    avatar: props.bot.avatar,
    announce: props.bot.announce,
});

function save(): void {
    form.put('/staff/chat/bot', { preserveScroll: true });
}

const welcomes = computed(() =>
    props.lines.filter((l) => l.kind === 'welcome'),
);
const sayings = computed(() => props.lines.filter((l) => l.kind === 'saying'));
const speaksIn = computed(() =>
    props.channels.filter((c) => c.botEnabled).map((c) => c.name),
);

const adding = useForm({ kind: 'saying' as 'welcome' | 'saying', text: '' });

function addLine(kind: 'welcome' | 'saying'): void {
    adding.kind = kind;
    adding.post('/staff/chat/bot/lines', {
        preserveScroll: true,
        onSuccess: () => adding.reset('text'),
    });
}

const editing = ref<number | null>(null);
const editText = ref('');

function saveLine(line: ChatBotLine): void {
    router.put(
        `/staff/chat/bot/lines/${line.id}`,
        { kind: line.kind, text: editText.value },
        { preserveScroll: true, onSuccess: () => (editing.value = null) },
    );
}

function removeLine(line: ChatBotLine): void {
    if (window.confirm('Remove this line?')) {
        router.delete(`/staff/chat/bot/lines/${line.id}`, {
            preserveScroll: true,
        });
    }
}
</script>

<template>
    <PageHead title="FAbot" />

    <div class="flex max-w-3xl flex-col gap-8">
        <div>
            <p class="fa-kicker">Staff</p>
            <h1
                class="font-display text-[44px] leading-none font-bold tracking-[0.03em] uppercase"
            >
                {{ bot.name }}
            </h1>
            <p class="mt-2 text-subtle">
                The chat bot greets people when they join a channel and answers
                when someone says its name. Its messages are kept in the
                channel’s history.
                <template v-if="speaksIn.length > 0">
                    It speaks in {{ speaksIn.join(', ') }}; change that on each
                    channel.
                </template>
                <template v-else>It speaks in no channel yet.</template>
            </p>
        </div>

        <form
            class="flex flex-col gap-4 rounded border border-line bg-surface p-4 sm:p-5"
            @submit.prevent="save"
        >
            <div class="flex flex-col gap-1">
                <label for="bot-name" class="font-semibold">Name</label>
                <input
                    id="bot-name"
                    v-model="form.name"
                    type="text"
                    maxlength="30"
                    class="min-h-11 rounded border border-line bg-ground px-3 text-ink"
                />
                <InputError :message="form.errors.name" />
            </div>
            <div class="flex flex-col gap-1">
                <span class="font-semibold">Avatar</span>
                <AvatarPicker
                    id="bot-avatar"
                    v-model="form.avatar"
                    :initials="form.name.slice(0, 2).toUpperCase()"
                    :can-upload="true"
                    :error="form.errors.avatar"
                />
            </div>
            <label class="flex items-center gap-3">
                <input
                    v-model="form.announce"
                    type="checkbox"
                    class="size-[18px] accent-brand"
                />
                Announce new forum threads and replies in
                {{ defaultChannel ?? 'the default channel' }}
            </label>
            <p class="m-0 text-sm text-subtle">
                Announcements give the title, who posted it and a link, never
                the post. Posts in forums some of the channel’s readers can’t
                see, and NSFW posts, are never announced.
            </p>
            <div>
                <Button
                    type="submit"
                    class="min-h-11"
                    :disabled="form.processing"
                    >Save</Button
                >
            </div>
        </form>

        <section
            v-for="group in [
                {
                    kind: 'welcome' as const,
                    title: 'Welcomes',
                    lines: welcomes,
                    help: 'One is picked at random when someone joins a channel (at most once every few hours each). Never for members who hide from Who’s online.',
                },
                {
                    kind: 'saying' as const,
                    title: 'Sayings',
                    lines: sayings,
                    help: 'One is picked at random when someone says its name.',
                },
            ]"
            :key="group.kind"
            class="flex flex-col gap-3"
            :aria-labelledby="`bot-${group.kind}`"
        >
            <h2
                :id="`bot-${group.kind}`"
                class="m-0 font-display text-2xl font-semibold tracking-[0.08em] uppercase"
            >
                {{ group.title }}
            </h2>
            <p class="m-0 text-sm text-subtle">
                {{ group.help }} Write <code>{name}</code> for the person it’s
                talking to.
            </p>
            <ul class="m-0 flex list-none flex-col gap-2 p-0">
                <li
                    v-for="line in group.lines"
                    :key="line.id"
                    class="flex flex-wrap items-center gap-3 rounded border border-line bg-surface px-3 py-2"
                >
                    <template v-if="editing === line.id">
                        <label :for="`line-${line.id}`" class="sr-only"
                            >Line</label
                        >
                        <input
                            :id="`line-${line.id}`"
                            v-model="editText"
                            v-focus
                            maxlength="300"
                            class="min-h-11 min-w-0 flex-1 rounded border border-line bg-ground px-3 text-ink"
                            @keydown.enter.prevent="saveLine(line)"
                        />
                        <Button
                            type="button"
                            class="min-h-11"
                            @click="saveLine(line)"
                            >Save</Button
                        >
                        <button
                            type="button"
                            class="min-h-11 text-sm text-subtle"
                            @click="editing = null"
                        >
                            Cancel
                        </button>
                    </template>
                    <template v-else>
                        <span class="min-w-0 flex-1">{{ line.text }}</span>
                        <button
                            type="button"
                            class="min-h-11 text-sm text-subtle"
                            @click="
                                editing = line.id;
                                editText = line.text;
                            "
                        >
                            Edit
                        </button>
                        <button
                            type="button"
                            class="min-h-11 text-sm text-destructive"
                            @click="removeLine(line)"
                        >
                            Remove
                        </button>
                    </template>
                </li>
                <li v-if="group.lines.length === 0" class="text-sm text-subtle">
                    None yet.
                </li>
            </ul>
            <form
                class="flex flex-wrap items-start gap-3"
                @submit.prevent="addLine(group.kind)"
            >
                <div class="flex min-w-0 flex-1 flex-col gap-1">
                    <label :for="`new-${group.kind}`" class="sr-only"
                        >New {{ group.kind }}</label
                    >
                    <input
                        :id="`new-${group.kind}`"
                        v-model="adding.text"
                        maxlength="300"
                        :placeholder="
                            group.kind === 'welcome'
                                ? 'Welcome in, {name}.'
                                : 'The Wheel turns, {name}.'
                        "
                        class="min-h-11 rounded border border-line bg-ground px-3 text-ink"
                    />
                    <InputError
                        v-if="adding.kind === group.kind"
                        :message="adding.errors.text"
                    />
                </div>
                <Button
                    type="submit"
                    class="min-h-11"
                    :disabled="adding.processing"
                >
                    Add
                </Button>
            </form>
        </section>
    </div>
</template>
