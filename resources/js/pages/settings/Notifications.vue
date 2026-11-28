<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import PageHead from '@/components/PageHead.vue';
import { Button } from '@/components/ui/button';

const props = defineProps<{
    kinds: { kind: string; label: string; on: boolean }[];
}>();

const form = useForm({
    on: props.kinds.filter((k) => k.on).map((k) => k.kind),
});

function save(): void {
    form.put('/settings/notifications', { preserveScroll: true });
}
</script>

<template>
    <PageHead title="Notification settings" />

    <h1 class="sr-only">Notification settings</h1>

    <div class="space-y-6">
        <Heading
            variant="small"
            title="Notifications"
            description="What the bell tells you about. Notifications are only ever shown on the site: The First Age doesn’t send notification emails."
        />

        <form class="space-y-6" @submit.prevent="save">
            <fieldset class="m-0 space-y-4 border-0 p-0">
                <legend class="mb-2 font-semibold">Tell me when…</legend>
                <label
                    v-for="kind in kinds"
                    :key="kind.kind"
                    class="flex items-start gap-3"
                >
                    <input
                        v-model="form.on"
                        type="checkbox"
                        :value="kind.kind"
                        class="mt-1 size-[18px] accent-brand"
                    />
                    <span>{{ kind.label }}</span>
                </label>
            </fieldset>

            <p class="text-sm text-subtle">
                You only hear about posts you can see: never private forums
                you’re not in, hidden posts, or NSFW posts if you’re under 18.
            </p>

            <Button type="submit" class="min-h-11" :disabled="form.processing"
                >Save</Button
            >
        </form>
    </div>
</template>
