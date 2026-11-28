<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import {
    BookOpen,
    LogOut,
    Settings,
    ShieldIcon,
    UserIcon,
    UserPen,
} from '@/lib/icons';
import {
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import UserInfo from '@/components/UserInfo.vue';
import { logout } from '@/routes';
import { edit } from '@/routes/profile';
import type { StaffAccess } from '@/lib/staffNav';
import { staffNav } from '@/lib/staffNav';
import type { User } from '@/types';

type Props = {
    user: User;
};

const page = usePage<{
    staff: StaffAccess | null;
    sitePages: boolean;
}>();
// Site editors (staff or not) reach the main site's pages here.
const sitePages = computed(() => Boolean(page.props.sitePages));
const staff = computed(() => page.props.staff);
const isAdmin = computed(() => Boolean(page.props.auth?.user?.is_admin));

// One way into the staff area: its first page, with what is waiting.
const staffHome = computed(
    () => staffNav(staff.value, isAdmin.value)[0]?.items[0]?.href ?? null,
);
const staffWaiting = computed(
    () =>
        (staff.value?.pendingApprovals ?? 0) + (staff.value?.openReports ?? 0),
);

const handleLogout = () => {
    router.flushAll();
};

defineProps<Props>();
</script>

<template>
    <DropdownMenuLabel class="p-0 font-normal">
        <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
            <UserInfo :user="user" :show-email="true" />
        </div>
    </DropdownMenuLabel>
    <DropdownMenuSeparator />
    <DropdownMenuGroup>
        <DropdownMenuItem v-if="staffHome" :as-child="true">
            <Link
                class="flex w-full cursor-pointer items-center text-ink hover:text-ink"
                :href="staffHome"
                data-test="staff-tools"
            >
                <ShieldIcon class="mr-2 h-4 w-4" />
                Staff tools
                <span
                    v-if="staffWaiting > 0"
                    class="ml-auto rounded-full bg-brand px-2 py-px text-xs font-bold text-white"
                    >{{ staffWaiting
                    }}<span class="sr-only"> waiting</span></span
                >
            </Link>
        </DropdownMenuItem>
        <DropdownMenuItem v-if="sitePages" :as-child="true">
            <Link
                class="block w-full cursor-pointer text-ink hover:text-ink"
                href="/pages"
                data-test="site-pages"
            >
                <BookOpen class="mr-2 h-4 w-4" />
                Site pages
            </Link>
        </DropdownMenuItem>
        <DropdownMenuItem :as-child="true">
            <Link
                class="block w-full cursor-pointer text-ink hover:text-ink"
                :href="`/members/${user.id}`"
            >
                <UserIcon class="mr-2 h-4 w-4" />
                Your profile
            </Link>
        </DropdownMenuItem>
        <DropdownMenuItem :as-child="true">
            <Link
                class="block w-full cursor-pointer text-ink hover:text-ink"
                href="/characters/mine"
            >
                <UserPen class="mr-2 h-4 w-4" />
                Your characters
            </Link>
        </DropdownMenuItem>
        <DropdownMenuItem :as-child="true">
            <Link
                class="block w-full cursor-pointer text-ink hover:text-ink"
                :href="edit()"
                prefetch
            >
                <Settings class="mr-2 h-4 w-4" />
                Settings
            </Link>
        </DropdownMenuItem>
    </DropdownMenuGroup>
    <DropdownMenuSeparator />
    <DropdownMenuItem :as-child="true">
        <Link
            class="block w-full cursor-pointer text-ink hover:text-ink"
            :href="logout()"
            @click="handleLogout"
            as="button"
            data-test="logout-button"
        >
            <LogOut class="mr-2 h-4 w-4" />
            Log out
        </Link>
    </DropdownMenuItem>
</template>
