<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import PageHead from '@/components/PageHead.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';

const props = defineProps<{ subscribeOnPost: boolean; hideOnline: boolean }>();

const form = useForm({ subscribe_on_post: props.subscribeOnPost });
const visibility = useForm({ hide_online: props.hideOnline });

function saveVisibility(): void {
    visibility.put('/settings/online', { preserveScroll: true });
}

function save(): void {
    form.put('/settings/forums', { preserveScroll: true });
}
</script>

<template>
    <PageHead title="Forum settings" />

    <h1 class="sr-only">Forum settings</h1>

    <div class="space-y-6">
        <Heading
            variant="small"
            title="Forum settings"
            description="How the forums follow threads for you"
        />

        <form class="space-y-6" @submit.prevent="save">
            <label class="flex items-start gap-3">
                <input
                    v-model="form.subscribe_on_post"
                    type="checkbox"
                    class="mt-1 size-[18px] accent-brand"
                />
                <span>
                    <span class="block font-semibold"
                        >Subscribe to threads I post in</span
                    >
                    <span class="block text-sm text-subtle">
                        Off unless you turn it on. Each thread’s own Subscribe
                        button overrides this, and unsubscribing from a thread
                        sticks even if you post there again.
                    </span>
                </span>
            </label>

            <p class="text-sm">
                Posts you’re writing save themselves as drafts:
                <Link href="/forums/drafts">see your drafts</Link>.
            </p>

            <Button type="submit" class="min-h-11" :disabled="form.processing"
                >Save</Button
            >
        </form>

        <Heading
            variant="small"
            title="Who’s online"
            description="Whether other members see you on the Who’s online list"
        />

        <form class="space-y-6" @submit.prevent="saveVisibility">
            <label class="flex items-start gap-3">
                <input
                    v-model="visibility.hide_online"
                    type="checkbox"
                    class="mt-1 size-[18px] accent-brand"
                />
                <span>
                    <span class="block font-semibold"
                        >Hide me from Who’s online</span
                    >
                    <span class="block text-sm text-subtle">
                        Invisible mode: members won’t see you on the list. Staff
                        still can.
                    </span>
                </span>
            </label>

            <Button
                type="submit"
                class="min-h-11"
                :disabled="visibility.processing"
                >Save</Button
            >
        </form>
    </div>
</template>
