<script setup lang="ts">
import type { IdentityOption } from '@/types/forums';

/**
 * The "posting as" menu: the account, own approved characters and the
 * shared characters.
 */
const model = defineModel<string>({ required: true });

defineProps<{
    id: string;
    options: IdentityOption[];
    label?: string;
    error?: string;
}>();
</script>

<template>
    <div class="flex flex-col gap-1.5">
        <label :for="id" class="text-[13px] font-semibold text-subtle">{{
            label ?? 'Posting as'
        }}</label>
        <select
            :id="id"
            v-model="model"
            class="min-h-11 w-full rounded border border-line bg-ground px-3 text-[15px] font-medium text-ink sm:min-w-[260px]"
        >
            <option
                v-for="option in options"
                :key="option.value"
                :value="option.value"
            >
                {{ option.label }}
            </option>
        </select>
        <p v-if="error" class="text-sm text-destructive">{{ error }}</p>
    </div>
</template>
