<script setup lang="ts">
/**
 * The writing box for posts: plain text, BBCode and Markdown.
 */
const model = defineModel<string>({ required: true });

defineProps<{ id: string; label: string; rows?: number; error?: string }>();
</script>

<template>
    <div class="flex flex-col">
        <label :for="id" class="sr-only">{{ label }}</label>
        <textarea
            :id="id"
            v-model="model"
            :rows="rows ?? 8"
            placeholder="Write your post. BBCode and Markdown both work."
            class="resize-y rounded border border-line bg-ground p-3 text-base leading-relaxed text-ink"
            :aria-invalid="error ? 'true' : undefined"
        />
        <p v-if="error" class="mt-1 text-sm text-destructive">{{ error }}</p>
    </div>
</template>
