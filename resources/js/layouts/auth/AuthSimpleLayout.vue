<script setup lang="ts">
defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div class="mx-auto flex w-full max-w-md flex-col gap-6 py-4 sm:py-8">
        <div
            class="rounded border border-t-[3px] border-line border-t-brand bg-surface p-5 sm:p-8"
        >
            <div class="mb-6 space-y-2">
                <h1
                    class="font-display text-[32px] leading-none font-bold tracking-[0.03em] uppercase"
                >
                    {{ title }}
                </h1>
                <p v-if="description" class="text-sm text-subtle">
                    {{ description }}
                </p>
            </div>
            <slot />
        </div>
    </div>
</template>
