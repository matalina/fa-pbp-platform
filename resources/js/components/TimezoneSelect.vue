<script setup lang="ts">
/** A native select of time zones grouped by region: keyboard and screen-reader friendly. */
defineProps<{
    id: string;
    name: string;
    zones: Record<string, string[]>;
    modelValue?: string | null;
    defaultLabel?: string;
}>();

const label = (zone: string): string =>
    zone.includes('/')
        ? zone.slice(zone.indexOf('/') + 1).replaceAll('_', ' ')
        : zone;
</script>

<template>
    <select
        :id="id"
        :name="name"
        class="min-h-11 w-full rounded border border-line bg-surface px-3 text-ink"
    >
        <option v-if="defaultLabel" value="" :selected="!modelValue">
            {{ defaultLabel }}
        </option>
        <optgroup v-for="(list, region) in zones" :key="region" :label="region">
            <option
                v-for="zone in list"
                :key="zone"
                :value="zone"
                :selected="zone === modelValue"
            >
                {{ label(zone) }}
            </option>
        </optgroup>
    </select>
</template>
