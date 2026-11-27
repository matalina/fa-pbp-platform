<script setup lang="ts">
import AuthSimpleLayout from '@/layouts/auth/AuthSimpleLayout.vue';
import SiteLayout from '@/layouts/SiteLayout.vue';

const { title = '', description = '' } = defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <SiteLayout>
        <AuthSimpleLayout :title="title" :description="description">
            <slot />
        </AuthSimpleLayout>
    </SiteLayout>
</template>
