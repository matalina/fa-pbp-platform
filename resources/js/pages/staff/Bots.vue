<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import PageHead from '@/components/PageHead.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';

const props = defineProps<{ bots: string }>();

const form = useForm({ bots: props.bots });

function save(): void {
    form.put('/staff/bots', { preserveScroll: true });
}
</script>

<template>
    <PageHead title="Search-engine bots" />

    <div class="flex max-w-2xl flex-col gap-6">
        <div>
            <p class="fa-kicker">Staff</p>
            <h1
                class="font-display text-[44px] leading-none font-bold tracking-[0.03em] uppercase"
            >
                Search-engine bots
            </h1>
            <p class="mt-2 text-subtle">
                Who’s online shows these by name instead of counting them as
                guests. One bot per line: the name to show, a bar, then a piece
                of its browser identification (any capitals), for example
                <code>Googlebot | googlebot</code>.
            </p>
        </div>

        <form class="flex flex-col gap-4" @submit.prevent="save">
            <label for="bots" class="font-semibold">Bots</label>
            <textarea
                id="bots"
                v-model="form.bots"
                rows="16"
                class="rounded border border-line bg-ground p-3 font-mono text-sm text-ink"
                spellcheck="false"
            />
            <InputError :message="form.errors.bots" />
            <div>
                <Button
                    type="submit"
                    class="min-h-11"
                    :disabled="form.processing"
                    >Save</Button
                >
            </div>
        </form>
    </div>
</template>
