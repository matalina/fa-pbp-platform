<script setup lang="ts">
import { computed } from 'vue';
import { useInitials } from '@/composables/useInitials';
import type { User } from '@/types';

type Props = {
    user: User;
    showEmail?: boolean;
};

const props = withDefaults(defineProps<Props>(), {
    showEmail: false,
});

const { getInitials } = useInitials();

// Compute whether we should show the avatar image
const showAvatar = computed(
    () => props.user.avatar && props.user.avatar !== '',
);
</script>

<template>
    <!-- Avatars are 2:3 (most MyBB ones are 200x300): shown whole, never squashed. -->
    <img
        v-if="showAvatar"
        :src="user.avatar!"
        alt=""
        width="32"
        height="48"
        class="aspect-[2/3] w-8 flex-none rounded bg-chip object-contain"
    />
    <span
        v-else
        aria-hidden="true"
        class="flex size-8 flex-none items-center justify-center rounded bg-chip font-display text-sm font-bold"
        >{{ getInitials(user.name) }}</span
    >

    <div class="grid flex-1 text-left text-sm leading-tight">
        <span class="truncate font-medium">{{ user.name }}</span>
        <span v-if="showEmail" class="truncate text-xs text-muted-foreground">{{
            user.email
        }}</span>
    </div>
</template>
