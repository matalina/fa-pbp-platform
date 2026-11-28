<script setup lang="ts">
import { Form, Link } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PageHead from '@/components/PageHead.vue';

defineProps<{
    groups: {
        id: number;
        name: string;
        description: string | null;
        builtin: boolean;
        members: number;
        permissions: string[];
    }[];
}>();

const field =
    'min-h-11 w-full rounded border border-line bg-ground px-3 text-ink';
</script>

<template>
    <PageHead title="Groups" />

    <div class="flex flex-col gap-6">
        <div>
            <p class="fa-kicker">People</p>
            <h1 class="fa-heading m-0 text-[36px] leading-none sm:text-[44px]">
                Groups
            </h1>
            <p class="mt-2 max-w-[70ch] text-subtle">
                Groups hold members and grant permissions. Which forums and chat
                channels a group can see is set on each forum and channel. Admin
                rights aren’t a group: they belong to a login.
            </p>
        </div>

        <ul class="m-0 list-none rounded border border-line bg-surface p-0">
            <li
                v-for="g in groups"
                :key="g.id"
                class="flex flex-col gap-1 border-t border-line px-4 py-3 first:border-t-0"
            >
                <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                    <Link
                        :href="`/admin/groups/${g.id}`"
                        class="font-semibold"
                        >{{ g.name }}</Link
                    >
                    <span
                        v-if="g.builtin"
                        class="rounded bg-chip px-2 py-0.5 text-xs"
                        >Built in</span
                    >
                    <span class="text-[13px] text-subtle"
                        >{{ g.members }}
                        {{ g.members === 1 ? 'member' : 'members' }}</span
                    >
                </div>
                <p v-if="g.description" class="m-0 text-[13px]">
                    {{ g.description }}
                </p>
                <p class="m-0 text-[13px] text-subtle">
                    {{
                        g.permissions.length
                            ? g.permissions.join(' · ')
                            : 'No permissions: forum and channel access only'
                    }}
                </p>
            </li>
        </ul>

        <Form
            action="/admin/groups"
            method="post"
            class="flex max-w-xl flex-col gap-4 rounded border border-line bg-surface p-5 sm:p-6"
            v-slot="{ errors, processing }"
        >
            <h2 class="m-0 text-lg font-semibold">New group</h2>
            <div class="flex flex-col gap-1.5">
                <label for="group-name" class="text-[13px] font-semibold"
                    >Name</label
                >
                <input
                    id="group-name"
                    name="name"
                    maxlength="60"
                    required
                    :class="field"
                />
                <InputError :message="errors.name" />
            </div>
            <div class="flex flex-col gap-1.5">
                <label for="group-description" class="text-[13px] font-semibold"
                    >Description</label
                >
                <input
                    id="group-description"
                    name="description"
                    maxlength="255"
                    :class="field"
                />
            </div>
            <p class="m-0 text-sm text-subtle">
                For example a group for a private plot. Choose its permissions
                and members next.
            </p>
            <div>
                <button
                    type="submit"
                    class="min-h-11 rounded border border-line bg-ground px-4 font-semibold"
                    :disabled="processing"
                >
                    Create group
                </button>
            </div>
        </Form>
    </div>
</template>
