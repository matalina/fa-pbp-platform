import type { WikiPageView } from '@/types/wiki';

export type SitePageView = WikiPageView & {
    section: string | null;
    sectionTitle: string | null;
    sectionUrl: string | null;
    historyUrl: string;
    editUrl: string;
};

export type SoftwareCredit = {
    name: string;
    licence: string;
    url: string | null;
    kind: string;
};

export type SiteSection = { value: string; label: string };
