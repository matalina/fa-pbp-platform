/**
 * The staff area's pages, grouped for its sidebar. Each shows only to
 * those who can open it (the server checks again on every page).
 */
export type StaffAccess = {
    pendingApprovals: number;
    characters: boolean;
    review: boolean;
    moderates: boolean;
    openReports: number;
    manageForums: boolean;
    isStaff: boolean;
    uploads: boolean;
};

export type StaffNavItem = { title: string; href: string; count?: number };
export type StaffNavGroup = { title: string; items: StaffNavItem[] };

export function staffNav(
    staff: StaffAccess | null,
    isAdmin: boolean,
): StaffNavGroup[] {
    if (!staff && !isAdmin) {
        return [];
    }

    const groups: StaffNavGroup[] = [
        {
            title: 'Approvals',
            items: [
                staff?.review && {
                    title: 'Approval queue',
                    href: '/staff/approvals',
                    count: staff.pendingApprovals,
                },
                staff?.characters && {
                    title: 'Profile lists',
                    href: '/staff/profile-lists',
                },
                staff?.review && {
                    title: 'Import review',
                    href: '/staff/import-review',
                },
                staff?.review && {
                    title: 'Who goes with whom',
                    href: '/staff/import-review/characters',
                },
            ].filter(Boolean) as StaffNavItem[],
        },
        {
            title: 'Moderation',
            items: [
                staff?.moderates && {
                    title: 'Reports',
                    href: '/moderation/reports',
                    count: staff.openReports,
                },
                staff?.moderates && {
                    title: 'Moderation log',
                    href: '/moderation/log',
                },
                staff?.manageForums && {
                    title: 'Forum moderators',
                    href: '/moderation/forums',
                },
                staff?.uploads && {
                    title: 'Uploads',
                    href: '/staff/uploads',
                },
            ].filter(Boolean) as StaffNavItem[],
        },
        {
            title: 'People',
            items: [
                (staff?.isStaff || isAdmin) && {
                    title: 'Members',
                    href: '/staff/members',
                },
                staff?.manageForums && {
                    title: 'Groups',
                    href: '/admin/groups',
                },
                isAdmin && { title: 'Merge accounts', href: '/admin/merge' },
                isAdmin && {
                    title: 'Audit log',
                    href: '/moderation/log?area=admin',
                },
            ].filter(Boolean) as StaffNavItem[],
        },
        {
            title: 'Site',
            items: [
                isAdmin && { title: 'Site settings', href: '/admin/settings' },
                isAdmin && { title: 'Forum setup', href: '/admin/forums' },
                staff?.isStaff && {
                    title: 'Chat channels',
                    href: '/staff/chat',
                },
                staff?.isStaff && { title: 'FAbot', href: '/staff/chat/bot' },
                isAdmin && { title: 'Chat trim', href: '/admin/chat-trim' },
                staff?.isStaff && { title: 'Discord', href: '/staff/discord' },
                staff?.isStaff && {
                    title: 'Search-engine bots',
                    href: '/staff/bots',
                },
            ].filter(Boolean) as StaffNavItem[],
        },
    ];

    return groups.filter((group) => group.items.length > 0);
}
