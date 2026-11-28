<script setup lang="ts">
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import PageHead from '@/components/PageHead.vue';
import ChatChannelForm from '@/components/staff/ChatChannelForm.vue';
import { Button } from '@/components/ui/button';
import type { ChatSetupChannel, ChatSetupOption } from '@/types/chat';

const props = defineProps<{
    categories: ChatSetupOption[];
    channels: ChatSetupChannel[];
    groups: ChatSetupOption[];
}>();

const page = usePage<{ errors: Record<string, string> }>();

const sections = computed(() => [
    ...props.categories.map((c) => ({
        category: c as ChatSetupOption | null,
        channels: props.channels.filter((ch) => ch.categoryId === c.id),
    })),
    {
        category: null,
        channels: props.channels.filter((ch) => ch.categoryId === null),
    },
]);

const newCategory = useForm({ name: '' });
const renaming = ref<number | null>(null);
const renameTo = ref('');

function addCategory(): void {
    newCategory.post('/staff/chat/categories', {
        preserveScroll: true,
        onSuccess: () => newCategory.reset(),
    });
}

function rename(category: ChatSetupOption): void {
    router.put(
        `/staff/chat/categories/${category.id}`,
        { name: renameTo.value },
        { preserveScroll: true, onSuccess: () => (renaming.value = null) },
    );
}

function moveCategory(
    category: ChatSetupOption,
    direction: 'up' | 'down',
): void {
    router.post(
        `/staff/chat/categories/${category.id}/move`,
        { direction },
        { preserveScroll: true },
    );
}

function removeCategory(category: ChatSetupOption): void {
    if (window.confirm(`Delete the ${category.name} category?`)) {
        router.delete(`/staff/chat/categories/${category.id}`, {
            preserveScroll: true,
        });
    }
}
</script>

<template>
    <PageHead title="Chat channels" />

    <div class="flex max-w-3xl flex-col gap-8">
        <div>
            <p class="fa-kicker">Staff</p>
            <h1
                class="font-display text-[44px] leading-none font-bold tracking-[0.03em] uppercase"
            >
                Chat channels
            </h1>
            <p class="mt-2 text-subtle">
                Channels sit under categories, with no sub-channels. Chat is for
                members only; a channel can be for chosen groups, such as a room
                for one scene. History is kept until an admin trims it.
            </p>
            <InputError :message="page.props.errors.channel" />
            <InputError :message="page.props.errors.category" />
        </div>

        <section
            v-for="section in sections"
            :key="section.category?.id ?? 'none'"
            class="flex flex-col gap-4"
            :aria-label="section.category?.name ?? 'No category'"
        >
            <div
                v-if="section.category || section.channels.length > 0"
                class="flex flex-wrap items-center gap-3"
            >
                <template
                    v-if="section.category && renaming === section.category.id"
                >
                    <label :for="`cat-${section.category.id}`" class="sr-only"
                        >Category name</label
                    >
                    <input
                        :id="`cat-${section.category.id}`"
                        v-model="renameTo"
                        v-focus
                        maxlength="60"
                        class="min-h-11 rounded border border-line bg-ground px-3 text-ink"
                    />
                    <Button
                        type="button"
                        class="min-h-11"
                        @click="rename(section.category)"
                        >Save</Button
                    >
                    <button
                        type="button"
                        class="min-h-11 text-sm text-subtle"
                        @click="renaming = null"
                    >
                        Cancel
                    </button>
                </template>
                <h2
                    v-else
                    class="m-0 font-display text-2xl font-semibold tracking-[0.08em] uppercase"
                >
                    {{ section.category?.name ?? 'No category' }}
                </h2>
                <template
                    v-if="section.category && renaming !== section.category.id"
                >
                    <button
                        type="button"
                        class="min-h-11 text-sm text-subtle"
                        @click="
                            renaming = section.category.id;
                            renameTo = section.category.name;
                        "
                    >
                        Rename
                    </button>
                    <button
                        type="button"
                        class="min-h-11 text-sm text-subtle"
                        @click="moveCategory(section.category, 'up')"
                    >
                        Move up
                    </button>
                    <button
                        type="button"
                        class="min-h-11 text-sm text-subtle"
                        @click="moveCategory(section.category, 'down')"
                    >
                        Move down
                    </button>
                    <button
                        v-if="section.channels.length === 0"
                        type="button"
                        class="min-h-11 text-sm text-destructive"
                        @click="removeCategory(section.category)"
                    >
                        Delete
                    </button>
                </template>
            </div>

            <article
                v-for="channel in section.channels"
                :key="channel.id"
                class="flex flex-col gap-2"
            >
                <h3 class="m-0 text-lg font-semibold">
                    {{ channel.name }}
                    <span class="text-sm font-normal text-subtle">
                        {{ channel.isIc ? 'IC' : 'OOC' }}
                        · {{ channel.messages }} messages
                        <template v-if="channel.isDefault"> · default</template>
                    </span>
                </h3>
                <ChatChannelForm
                    :channel="channel"
                    :categories="categories"
                    :groups="groups"
                />
            </article>
        </section>

        <section aria-labelledby="chat-new" class="flex flex-col gap-2">
            <h2
                id="chat-new"
                class="m-0 font-display text-2xl font-semibold tracking-[0.08em] uppercase"
            >
                Add a channel
            </h2>
            <ChatChannelForm
                :channel="null"
                :categories="categories"
                :groups="groups"
            />
        </section>

        <section
            aria-labelledby="chat-new-category"
            class="flex flex-col gap-2"
        >
            <h2
                id="chat-new-category"
                class="m-0 font-display text-2xl font-semibold tracking-[0.08em] uppercase"
            >
                Add a category
            </h2>
            <form
                class="flex flex-wrap items-start gap-3"
                @submit.prevent="addCategory"
            >
                <div class="flex flex-col gap-1">
                    <label for="chat-category-name" class="sr-only"
                        >Category name</label
                    >
                    <input
                        id="chat-category-name"
                        v-model="newCategory.name"
                        maxlength="60"
                        placeholder="Community"
                        class="min-h-11 rounded border border-line bg-ground px-3 text-ink"
                    />
                    <InputError :message="newCategory.errors.name" />
                </div>
                <Button
                    type="submit"
                    class="min-h-11"
                    :disabled="newCategory.processing"
                >
                    Add category
                </Button>
            </form>
        </section>
    </div>
</template>
