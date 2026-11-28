<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref } from 'vue';
import { ChevronDown } from '@/lib/icons';
import type { StaffAccess } from '@/lib/staffNav';
import { staffNav } from '@/lib/staffNav';

/**
 * The staff area: approvals, moderation and site tools, with a sidebar of
 * every page the member can open. On phones the sidebar folds into a
 * "Staff tools" menu above the page.
 */
const page = usePage<{
    staff: StaffAccess | null;
    auth: { user: { is_admin?: boolean } | null };
}>();

const groups = computed(() =>
    staffNav(page.props.staff, Boolean(page.props.auth.user?.is_admin)),
);
const path = computed(() => page.url.split('?')[0]);
const isCurrent = (href: string): boolean =>
    path.value === href || path.value.startsWith(`${href}/`);
const current = computed(
    () =>
        groups.value
            .flatMap((g) => g.items)
            .find((item) => isCurrent(item.href))?.title ?? 'Staff tools',
);

// Phones: the menu folds away and closes after picking a page.
const open = ref(false);
const stop = router.on('navigate', () => (open.value = false));
onBeforeUnmount(() => stop());
</script>

<template>
    <div class="flex flex-col gap-6 lg:flex-row lg:gap-10">
        <aside class="lg:w-56 lg:flex-none">
            <button
                type="button"
                class="flex min-h-11 w-full items-center justify-between rounded border border-line bg-surface px-4 font-semibold text-ink lg:hidden"
                :aria-expanded="open"
                aria-controls="staff-nav"
                @click="open = !open"
            >
                <span
                    ><span class="text-subtle">Staff tools:</span>
                    {{ current }}</span
                >
                <ChevronDown
                    class="size-3 transition-transform"
                    :class="open ? 'rotate-180' : ''"
                />
            </button>

            <nav
                id="staff-nav"
                aria-label="Staff tools"
                class="mt-2 flex-col gap-5 rounded border border-line bg-surface p-3 lg:sticky lg:top-6 lg:mt-0 lg:flex lg:border-0 lg:bg-transparent lg:p-0"
                :class="open ? 'flex' : 'hidden'"
            >
                <div v-for="group in groups" :key="group.title">
                    <h2
                        class="m-0 mb-1 px-3 font-display text-sm font-semibold tracking-[0.12em] text-subtle uppercase"
                    >
                        {{ group.title }}
                    </h2>
                    <ul class="m-0 flex list-none flex-col gap-0.5 p-0">
                        <li v-for="item in group.items" :key="item.href">
                            <Link
                                :href="item.href"
                                class="flex min-h-11 items-center justify-between gap-2 rounded px-3 font-semibold no-underline"
                                :class="
                                    isCurrent(item.href)
                                        ? 'bg-chip text-ink shadow-[inset_3px_0_0_var(--fa-brand)]'
                                        : 'text-ink hover:bg-chip hover:text-ink'
                                "
                                :aria-current="
                                    isCurrent(item.href) ? 'page' : undefined
                                "
                            >
                                {{ item.title }}
                                <span
                                    v-if="item.count"
                                    class="rounded-full bg-brand px-2 py-px text-xs font-bold text-white"
                                    >{{ item.count
                                    }}<span class="sr-only">
                                        waiting</span
                                    ></span
                                >
                            </Link>
                        </li>
                    </ul>
                </div>
            </nav>
        </aside>

        <div class="min-w-0 flex-1">
            <slot />
        </div>
    </div>
</template>
