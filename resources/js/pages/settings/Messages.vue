<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import NamePicker from '@/components/messages/NamePicker.vue';
import PageHead from '@/components/PageHead.vue';
import { Button } from '@/components/ui/button';
import { findRecipients } from '@/lib/messages';
import type { Picked } from '@/types/messages';

defineProps<{ blocked: { id: number; name: string }[] }>();

const picked = ref<Picked[]>([]);
const form = useForm({});

function block(): void {
    const person = picked.value[0];

    if (!person) {
        return;
    }

    form.transform(() => ({ user: person.id })).post(
        '/settings/messages/blocks',
        {
            preserveScroll: true,
            onSuccess: () => (picked.value = []),
        },
    );
}

function unblock(id: number): void {
    router.delete(`/settings/messages/blocks/${id}`, { preserveScroll: true });
}
</script>

<template>
    <PageHead title="Message settings" />

    <h1 class="sr-only">Message settings</h1>

    <div class="space-y-6">
        <Heading
            variant="small"
            title="Blocked accounts"
            description="Someone you block can’t start a private conversation with you or add you to one. Conversations you already share carry on, and you can leave them. Staff can’t be blocked, so everyone can always reach them."
        />

        <form class="space-y-3" @submit.prevent="block">
            <NamePicker
                id="block-who"
                v-model="picked"
                label="Block an account"
                :search="findRecipients"
                :max="1"
                placeholder="An account name, or a character they play"
                :error="(form.errors as Record<string, string>).user"
            />
            <Button
                type="submit"
                class="min-h-11"
                :disabled="form.processing || picked.length === 0"
                >Block</Button
            >
        </form>

        <p v-if="blocked.length === 0" class="text-sm text-subtle">
            You haven’t blocked anyone.
        </p>
        <ul v-else class="m-0 list-none divide-y divide-line p-0">
            <li
                v-for="person in blocked"
                :key="person.id"
                class="flex min-h-11 items-center justify-between gap-3 py-1"
            >
                <span class="font-semibold">{{ person.name }}</span>
                <button
                    type="button"
                    class="min-h-11 px-2 text-sm font-semibold text-link"
                    :aria-label="`Unblock ${person.name}`"
                    @click="unblock(person.id)"
                >
                    Unblock
                </button>
            </li>
        </ul>
    </div>
</template>
