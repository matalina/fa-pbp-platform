<script setup lang="ts">
import { Form, Link, router } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PageHead from '@/components/PageHead.vue';

const props = defineProps<{
    group: {
        id: number;
        name: string;
        description: string | null;
        builtin: boolean;
        permissions: string[];
    };
    members: { id: number; name: string; url: string }[];
    allPermissions: { value: string; label: string }[];
    forums: { name: string; url: string; view: boolean; post: boolean }[];
    channels: { name: string; view: boolean; post: boolean }[];
}>();

const base = `/admin/groups/${props.group.id}`;

function remove(): void {
    if (
        window.confirm(
            `Delete the group ${props.group.name}? Its members stay; they lose what the group gave them.`,
        )
    ) {
        router.delete(base);
    }
}

const field =
    'min-h-11 w-full rounded border border-line bg-ground px-3 text-ink';
const button =
    'min-h-11 rounded border border-line bg-ground px-4 font-semibold disabled:opacity-50';
const card =
    'flex flex-col gap-4 rounded border border-line bg-surface p-5 sm:p-6';
const access = (a: { view: boolean; post: boolean }): string =>
    a.post ? 'view and post' : a.view ? 'view' : 'none';
</script>

<template>
    <PageHead :title="group.name" />

    <div class="flex max-w-3xl flex-col gap-6">
        <div>
            <p class="fa-kicker"><Link href="/admin/groups">Groups</Link></p>
            <h1 class="fa-heading m-0 text-[36px] leading-none sm:text-[44px]">
                {{ group.name }}
            </h1>
        </div>

        <Form
            :action="base"
            method="put"
            :class="card"
            v-slot="{ errors, processing }"
        >
            <h2 class="m-0 text-lg font-semibold">Name and permissions</h2>
            <div class="flex flex-col gap-1.5">
                <label for="name" class="text-[13px] font-semibold">Name</label>
                <input
                    id="name"
                    name="name"
                    :value="group.name"
                    maxlength="60"
                    required
                    :class="field"
                />
                <InputError :message="errors.name" />
            </div>
            <div class="flex flex-col gap-1.5">
                <label for="description" class="text-[13px] font-semibold"
                    >Description</label
                >
                <input
                    id="description"
                    name="description"
                    :value="group.description ?? ''"
                    maxlength="255"
                    :class="field"
                />
            </div>
            <fieldset class="m-0 flex flex-col gap-1 border-0 p-0">
                <legend class="mb-2 text-[13px] font-semibold">
                    Permissions
                </legend>
                <label
                    v-for="p in allPermissions"
                    :key="p.value"
                    class="flex min-h-11 items-center gap-3"
                >
                    <input
                        type="checkbox"
                        name="permissions[]"
                        :value="p.value"
                        :checked="group.permissions.includes(p.value)"
                        class="size-4"
                    />
                    {{ p.label }}
                </label>
                <InputError :message="errors.permissions" />
            </fieldset>
            <div>
                <button type="submit" :class="button" :disabled="processing">
                    Save
                </button>
            </div>
        </Form>

        <section :class="card" aria-labelledby="members-h">
            <h2 id="members-h" class="m-0 text-lg font-semibold">
                Members ({{ members.length }})
            </h2>
            <p v-if="members.length === 0" class="m-0 text-sm text-subtle">
                Nobody yet.
            </p>
            <ul v-else class="m-0 flex list-none flex-col gap-2 p-0">
                <li
                    v-for="m in members"
                    :key="m.id"
                    class="flex flex-wrap items-center gap-3"
                >
                    <Link :href="m.url">{{ m.name }}</Link>
                    <Form
                        :action="`${base}/members/${m.id}`"
                        method="delete"
                        v-slot="{ processing }"
                    >
                        <button
                            type="submit"
                            class="text-sm text-link underline"
                            :disabled="processing"
                        >
                            Take out
                        </button>
                    </Form>
                </li>
            </ul>
            <Form
                :action="`${base}/members`"
                method="post"
                class="flex flex-wrap items-end gap-3"
                :options="{ preserveScroll: true }"
                reset-on-success
                v-slot="{ errors, processing }"
            >
                <div class="flex min-w-0 flex-[1_1_220px] flex-col gap-1.5">
                    <label for="add-member" class="text-[13px] font-semibold"
                        >Add an account by name</label
                    >
                    <input
                        id="add-member"
                        name="name"
                        required
                        maxlength="60"
                        :class="field"
                    />
                    <InputError :message="errors.name" />
                </div>
                <button type="submit" :class="button" :disabled="processing">
                    Add
                </button>
            </Form>
        </section>

        <section :class="card" aria-labelledby="access-h">
            <h2 id="access-h" class="m-0 text-lg font-semibold">
                Forums and channels
            </h2>
            <p class="m-0 text-sm text-subtle">
                Set on each forum (Forum setup) and channel (Chat channels).
            </p>
            <ul
                v-if="forums.length || channels.length"
                class="m-0 flex list-none flex-col gap-1 p-0 text-sm"
            >
                <li v-for="f in forums" :key="f.url">
                    Forum <Link :href="f.url">{{ f.name }}</Link
                    ><span class="text-subtle"> · {{ access(f) }}</span>
                </li>
                <li v-for="c in channels" :key="c.name">
                    Channel {{ c.name
                    }}<span class="text-subtle"> · {{ access(c) }}</span>
                </li>
            </ul>
            <p v-else class="m-0 text-sm">None.</p>
        </section>

        <div v-if="!group.builtin">
            <button type="button" :class="button" @click="remove">
                Delete group
            </button>
        </div>
    </div>
</template>
