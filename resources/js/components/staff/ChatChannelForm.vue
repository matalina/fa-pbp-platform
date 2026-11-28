<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import type { ChatSetupChannel, ChatSetupOption } from '@/types/chat';

/**
 * One chat channel's settings (or a new channel): name, category,
 * topic, IC or OOC, who reads and speaks, moderators, the default
 * channel, and whether FAbot speaks there.
 */
const props = defineProps<{
    channel: ChatSetupChannel | null;
    categories: ChatSetupOption[];
    groups: ChatSetupOption[];
}>();

const prefix = props.channel ? `chat-${props.channel.id}` : 'chat-new';

const form = useForm({
    name: props.channel?.name ?? '',
    category_id: props.channel?.categoryId ?? props.categories[0]?.id ?? null,
    topic: props.channel?.topic ?? '',
    is_ic: props.channel?.isIc ?? false,
    view_access: props.channel?.viewAccess ?? 'members',
    post_access: props.channel?.postAccess ?? 'members',
    view_groups: props.channel?.viewGroups ?? ([] as number[]),
    post_groups: props.channel?.postGroups ?? ([] as number[]),
    moderators: props.channel?.moderators ?? ([] as number[]),
    is_default: props.channel?.isDefault ?? false,
    bot_enabled: props.channel?.botEnabled ?? true,
});

// A channel only some groups can read is also only theirs to speak in.
watch(
    () => form.view_access,
    (access) => {
        if (access === 'groups') {
            form.post_access = 'groups';
        }
    },
);

function save(): void {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            if (!props.channel) {
                form.reset();
            }
        },
    };

    if (props.channel) {
        form.put(`/staff/chat/channels/${props.channel.id}`, options);
    } else {
        form.post('/staff/chat/channels', options);
    }
}

function remove(): void {
    if (
        props.channel &&
        window.confirm(
            `Delete ${props.channel.name} and its ${props.channel.messages} messages? This can’t be undone.`,
        )
    ) {
        router.delete(`/staff/chat/channels/${props.channel.id}`, {
            preserveScroll: true,
        });
    }
}

function move(direction: 'up' | 'down'): void {
    if (props.channel) {
        router.post(
            `/staff/chat/channels/${props.channel.id}/move`,
            { direction },
            { preserveScroll: true },
        );
    }
}

const input = 'min-h-11 rounded border border-line bg-ground px-3 text-ink';
</script>

<template>
    <form
        class="flex flex-col gap-4 rounded border border-line bg-surface p-4 sm:p-5"
        @submit.prevent="save"
    >
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="flex flex-col gap-1">
                <label :for="`${prefix}-name`" class="font-semibold"
                    >Name</label
                >
                <input
                    :id="`${prefix}-name`"
                    v-model="form.name"
                    type="text"
                    maxlength="60"
                    placeholder="Scene: Snowbound"
                    :class="input"
                />
                <InputError :message="form.errors.name" />
            </div>
            <div class="flex flex-col gap-1">
                <label :for="`${prefix}-category`" class="font-semibold"
                    >Category</label
                >
                <select
                    :id="`${prefix}-category`"
                    v-model="form.category_id"
                    :class="input"
                >
                    <option :value="null">None</option>
                    <option v-for="c in categories" :key="c.id" :value="c.id">
                        {{ c.name }}
                    </option>
                </select>
            </div>
        </div>

        <div class="flex flex-col gap-1">
            <label :for="`${prefix}-topic`" class="font-semibold"
                >Topic (optional)</label
            >
            <input
                :id="`${prefix}-topic`"
                v-model="form.topic"
                type="text"
                maxlength="200"
                :class="input"
            />
            <InputError :message="form.errors.topic" />
        </div>

        <fieldset class="m-0 flex flex-col gap-2 border-0 p-0">
            <legend class="mb-1 font-semibold">Type</legend>
            <label class="flex items-center gap-3">
                <input
                    v-model="form.is_ic"
                    type="checkbox"
                    class="size-[18px] accent-brand"
                />
                In character (characters only)
            </label>
            <label class="flex items-center gap-3">
                <input
                    v-model="form.bot_enabled"
                    type="checkbox"
                    class="size-[18px] accent-brand"
                />
                FAbot greets people and answers here
            </label>
            <label class="flex items-center gap-3">
                <input
                    v-model="form.is_default"
                    type="checkbox"
                    class="size-[18px] accent-brand"
                />
                Default channel (everyone lands here; FAbot announces new posts
                here)
            </label>
            <InputError :message="form.errors.is_default" />
        </fieldset>

        <div class="grid gap-4 sm:grid-cols-2">
            <fieldset class="m-0 flex flex-col gap-2 border-0 p-0">
                <legend class="mb-1 font-semibold">Who can read</legend>
                <label class="flex items-center gap-3">
                    <input
                        v-model="form.view_access"
                        type="radio"
                        value="members"
                        class="size-[18px] accent-brand"
                    />
                    All members
                </label>
                <label class="flex items-center gap-3">
                    <input
                        v-model="form.view_access"
                        type="radio"
                        value="groups"
                        class="size-[18px] accent-brand"
                    />
                    Chosen groups
                </label>
                <template v-if="form.view_access === 'groups'">
                    <label
                        v-for="g in groups"
                        :key="g.id"
                        class="ml-7 flex items-center gap-3 text-sm"
                    >
                        <input
                            v-model="form.view_groups"
                            type="checkbox"
                            :value="g.id"
                            class="size-4 accent-brand"
                        />
                        {{ g.name }}
                    </label>
                </template>
                <InputError :message="form.errors.view_groups" />
            </fieldset>

            <fieldset class="m-0 flex flex-col gap-2 border-0 p-0">
                <legend class="mb-1 font-semibold">Who can speak</legend>
                <label
                    class="flex items-center gap-3"
                    :class="form.view_access === 'groups' ? 'text-subtle' : ''"
                >
                    <input
                        v-model="form.post_access"
                        type="radio"
                        value="members"
                        class="size-[18px] accent-brand"
                        :disabled="form.view_access === 'groups'"
                    />
                    All approved members
                </label>
                <label class="flex items-center gap-3">
                    <input
                        v-model="form.post_access"
                        type="radio"
                        value="groups"
                        class="size-[18px] accent-brand"
                    />
                    Chosen groups
                </label>
                <template
                    v-if="
                        form.post_access === 'groups' ||
                        form.view_access === 'groups'
                    "
                >
                    <label
                        v-for="g in groups"
                        :key="g.id"
                        class="ml-7 flex items-center gap-3 text-sm"
                    >
                        <input
                            v-model="form.post_groups"
                            type="checkbox"
                            :value="g.id"
                            class="size-4 accent-brand"
                        />
                        {{ g.name }}
                    </label>
                </template>
                <InputError :message="form.errors.post_groups" />
            </fieldset>
        </div>

        <fieldset class="m-0 flex flex-col gap-2 border-0 p-0">
            <legend class="mb-1 font-semibold">Moderators</legend>
            <p class="m-0 text-sm text-subtle">
                Staff and the Moderate chat permission moderate every channel.
                Add groups that moderate only this one.
            </p>
            <div class="flex flex-wrap gap-x-5 gap-y-1">
                <label
                    v-for="g in groups"
                    :key="g.id"
                    class="flex min-h-9 items-center gap-2 text-sm"
                >
                    <input
                        v-model="form.moderators"
                        type="checkbox"
                        :value="g.id"
                        class="size-4 accent-brand"
                    />
                    {{ g.name }}
                </label>
            </div>
        </fieldset>

        <div class="flex flex-wrap items-center gap-3">
            <Button type="submit" class="min-h-11" :disabled="form.processing">
                {{ channel ? 'Save' : 'Add channel' }}
            </Button>
            <template v-if="channel">
                <a :href="channel.url" class="text-sm">Open</a>
                <button
                    type="button"
                    class="min-h-11 text-sm text-subtle"
                    @click="move('up')"
                >
                    Move up
                </button>
                <button
                    type="button"
                    class="min-h-11 text-sm text-subtle"
                    @click="move('down')"
                >
                    Move down
                </button>
                <button
                    v-if="!channel.isDefault"
                    type="button"
                    class="ml-auto min-h-11 text-sm text-destructive"
                    @click="remove"
                >
                    Delete
                </button>
            </template>
        </div>
    </form>
</template>
