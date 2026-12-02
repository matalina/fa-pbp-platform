<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, nextTick, ref } from 'vue';
import MessagesLink from '@/components/theme/MessagesLink.vue';
import NotificationBell from '@/components/theme/NotificationBell.vue';
import SiteLogo from '@/components/theme/SiteLogo.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { useAppearance } from '@/composables/useAppearance';
import { ChevronDown, Moon, Search, Sun } from '@/lib/icons';
import type { User } from '@/types';

type NavItem = { key: string; label: string; href: string };

const nav: NavItem[] = [
    { key: 'home', label: 'Home', href: '/' },
    { key: 'forums', label: 'Forums', href: '/forums' },
    { key: 'wiki', label: 'Wiki', href: '/wiki' },
    { key: 'chat', label: 'Chat', href: '/chat' },
    { key: 'characters', label: 'Characters', href: '/characters' },
];

const page = usePage<{
    auth: { user: User | null };
    preview?: { feedbackUrl: string | null } | null;
}>();
const user = computed(() => page.props.auth.user);
const initial = computed(() =>
    (user.value?.name ?? '?').trim().charAt(0).toUpperCase(),
);

const path = computed(() => page.url.split('?')[0]);
const isCurrent = (item: NavItem): boolean =>
    item.href === '/'
        ? path.value === '/'
        : path.value === item.href || path.value.startsWith(`${item.href}/`);

const { resolvedAppearance, toggle } = useAppearance();
const modeLabel = computed(() =>
    resolvedAppearance.value === 'dark'
        ? 'Switch to light mode'
        : 'Switch to dark mode',
);

// On phones the search box opens on its own row.
const searchOpen = ref(false);
const mobileSearch = ref<HTMLInputElement | null>(null);
async function openSearch(): Promise<void> {
    searchOpen.value = !searchOpen.value;

    if (searchOpen.value) {
        await nextTick();
        mobileSearch.value?.focus();
    }
}

const iconButton =
    'flex size-11 flex-none items-center justify-center rounded border border-line bg-transparent text-ink hover:bg-chip';
</script>

<template>
    <a
        href="#main"
        class="sr-only z-50 rounded bg-action px-4 py-3 font-semibold text-white hover:text-white focus:not-sr-only focus:fixed focus:top-2 focus:left-2"
        >Skip to content</a
    >
    <header class="border-b-[3px] border-brand bg-surface text-ink">
        <div
            class="mx-auto flex min-h-16 max-w-[1240px] flex-wrap items-center gap-x-4 gap-y-1 px-4 py-2 sm:px-6 md:gap-x-6"
        >
            <SiteLogo />

            <div
                class="ml-auto flex items-center gap-1.5 sm:gap-2 md:order-3 md:ml-0 md:min-w-[200px] md:flex-1 md:justify-end"
            >
                <form
                    role="search"
                    action="/search"
                    method="get"
                    class="relative hidden w-full max-w-[280px] items-center md:flex"
                >
                    <label for="site-search" class="sr-only">Search</label>
                    <Search
                        class="pointer-events-none absolute left-3 size-3.5 text-subtle"
                    />
                    <input
                        id="site-search"
                        name="q"
                        type="search"
                        placeholder="Search forums, wiki, characters"
                        class="min-h-10 w-full rounded border border-line bg-ground py-0 pr-3 pl-[34px] text-sm text-ink placeholder:text-subtle"
                    />
                </form>

                <button
                    type="button"
                    :class="iconButton"
                    :aria-label="modeLabel"
                    :title="modeLabel"
                    data-test="mode-toggle"
                    @click="toggle"
                >
                    <Sun
                        v-if="resolvedAppearance === 'dark'"
                        class="size-[18px]"
                    />
                    <Moon v-else class="size-[18px]" />
                </button>

                <MessagesLink v-if="user" />
                <NotificationBell v-if="user" />

                <DropdownMenu v-if="user">
                    <DropdownMenuTrigger as-child>
                        <button
                            type="button"
                            class="flex min-h-11 flex-none items-center gap-2 rounded px-2 text-ink hover:bg-chip"
                            data-test="account-menu"
                        >
                            <img
                                v-if="user.avatar"
                                :src="String(user.avatar)"
                                alt=""
                                width="24"
                                height="36"
                                class="aspect-[2/3] h-9 w-auto rounded bg-chip object-contain"
                            />
                            <span
                                v-else
                                class="flex size-8 items-center justify-center rounded bg-chip font-display text-sm font-bold"
                                aria-hidden="true"
                                >{{ initial }}</span
                            >
                            <span
                                class="hidden max-w-[14ch] truncate text-sm font-semibold sm:inline"
                                >{{ user.name }}</span
                            >
                            <span class="sr-only sm:hidden"
                                >Account menu for {{ user.name }}</span
                            >
                            <ChevronDown class="size-3 text-subtle" />
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent class="w-56" align="end">
                        <UserMenuContent :user="user" />
                    </DropdownMenuContent>
                </DropdownMenu>

                <template v-else>
                    <Link
                        href="/login"
                        class="flex min-h-11 flex-none items-center rounded border border-line px-3 text-sm font-semibold text-ink no-underline hover:bg-chip hover:text-ink sm:px-4"
                        >Log in</Link
                    >
                    <Link
                        v-if="!page.props.preview"
                        href="/register"
                        class="flex min-h-11 flex-none items-center rounded bg-action px-3 text-sm font-semibold text-white no-underline hover:text-white hover:brightness-90 sm:px-[18px]"
                        >Join</Link
                    >
                </template>
            </div>

            <div
                class="order-last flex w-full items-center gap-2 md:order-2 md:w-auto"
            >
                <nav
                    aria-label="Main"
                    class="-ml-3 min-w-0 flex-1 [scrollbar-width:none] overflow-x-auto md:ml-0"
                >
                    <ul class="flex gap-1">
                        <li v-for="item in nav" :key="item.key">
                            <Link
                                :href="item.href"
                                :aria-current="
                                    isCurrent(item) ? 'page' : undefined
                                "
                                class="block px-3 py-2.5 font-display text-base font-semibold tracking-[0.08em] whitespace-nowrap uppercase no-underline"
                                :class="
                                    isCurrent(item)
                                        ? 'text-link shadow-[inset_0_-3px_0_var(--fa-brand)] hover:text-link'
                                        : 'text-ink hover:text-link'
                                "
                                >{{ item.label }}</Link
                            >
                        </li>
                    </ul>
                </nav>
                <button
                    type="button"
                    :class="[iconButton, 'md:hidden']"
                    :aria-expanded="searchOpen"
                    aria-controls="mobile-search"
                    aria-label="Search"
                    @click="openSearch"
                >
                    <Search class="size-[18px]" />
                </button>
            </div>

            <form
                v-show="searchOpen"
                id="mobile-search"
                role="search"
                action="/search"
                method="get"
                class="order-last w-full pb-2 md:hidden"
            >
                <label for="site-search-mobile" class="sr-only">Search</label>
                <input
                    id="site-search-mobile"
                    ref="mobileSearch"
                    name="q"
                    type="search"
                    placeholder="Search forums, wiki, characters"
                    class="min-h-11 w-full rounded border border-line bg-ground px-3 text-base text-ink placeholder:text-subtle"
                />
            </form>
        </div>
    </header>
</template>
