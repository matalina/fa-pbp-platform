<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import {
    LogOut,
    Settings,
    SlidersIcon,
    UserCheck,
    UserIcon,
    UserPen,
    Flag,
    ListIcon,
    ShieldIcon,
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
import type { User } from '@/types';

type Props = {
    user: User;
};

const page = usePage<{
    staff: {
        pendingApprovals: number;
        characters: boolean;
        review: boolean;
        moderates: boolean;
        openReports: number;
        manageForums: boolean;
        isStaff: boolean;
    } | null;
}>();
const staff = computed(() => page.props.staff);
const isAdmin = computed(() => Boolean(page.props.auth?.user?.is_admin));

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
        <DropdownMenuItem v-if="isAdmin" :as-child="true">
            <Link
                class="block w-full cursor-pointer text-ink hover:text-ink"
                href="/admin/settings"
            >
                <SlidersIcon class="mr-2 h-4 w-4" />
                Site settings
            </Link>
        </DropdownMenuItem>
        <DropdownMenuItem v-if="staff?.moderates" :as-child="true">
            <Link
                class="block w-full cursor-pointer text-ink hover:text-ink"
                href="/moderation/reports"
            >
                <Flag class="mr-2 h-4 w-4" />
                Reports ({{ staff.openReports }})
            </Link>
        </DropdownMenuItem>
        <DropdownMenuItem v-if="staff?.moderates" :as-child="true">
            <Link
                class="block w-full cursor-pointer text-ink hover:text-ink"
                href="/moderation/log"
            >
                <ListIcon class="mr-2 h-4 w-4" />
                Moderation log
            </Link>
        </DropdownMenuItem>
        <DropdownMenuItem v-if="staff?.manageForums" :as-child="true">
            <Link
                class="block w-full cursor-pointer text-ink hover:text-ink"
                href="/moderation/forums"
            >
                <ShieldIcon class="mr-2 h-4 w-4" />
                Forum moderators
            </Link>
        </DropdownMenuItem>
        <DropdownMenuItem v-if="staff?.review" :as-child="true">
            <Link
                class="block w-full cursor-pointer text-ink hover:text-ink"
                href="/staff/approvals"
            >
                <UserCheck class="mr-2 h-4 w-4" />
                Approval queue ({{ staff.pendingApprovals }})
            </Link>
        </DropdownMenuItem>
        <DropdownMenuItem v-if="staff?.characters" :as-child="true">
            <Link
                class="block w-full cursor-pointer text-ink hover:text-ink"
                href="/staff/profile-lists"
            >
                <SlidersIcon class="mr-2 h-4 w-4" />
                Profile lists
            </Link>
        </DropdownMenuItem>
        <DropdownMenuItem v-if="staff?.isStaff" :as-child="true">
            <Link
                class="block w-full cursor-pointer text-ink hover:text-ink"
                href="/staff/bots"
            >
                <SlidersIcon class="mr-2 h-4 w-4" />
                Search-engine bots
            </Link>
        </DropdownMenuItem>
        <DropdownMenuItem v-if="staff?.isStaff" :as-child="true">
            <Link
                class="block w-full cursor-pointer text-ink hover:text-ink"
                href="/staff/discord"
            >
                <SlidersIcon class="mr-2 h-4 w-4" />
                Discord
            </Link>
        </DropdownMenuItem>
        <DropdownMenuItem v-if="staff?.review" :as-child="true">
            <Link
                class="block w-full cursor-pointer text-ink hover:text-ink"
                href="/staff/import-review"
            >
                <UserCheck class="mr-2 h-4 w-4" />
                Import review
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
