export type WikiCrumb = { name: string; url: string };

export type WikiFacts = {
    title: string | null;
    image: string | null;
    rows: { label: string; value: string }[];
};

export type WikiPageView = {
    id: number;
    title: string;
    slug: string;
    url: string;
    summary: string | null;
    description: string;
    html: string;
    toc: { id: string; text: string }[];
    facts: WikiFacts | null;
    cover: { src: string; alt: string; position: string | null } | null;
    categories: WikiCrumb[];
    crumbs: WikiCrumb[];
    updatedAt: string | null;
    editedBy: string | null;
    revisions: number;
    isDraft: boolean;
    isPastLife: boolean;
    pastLifeOf: { name: string; url: string } | null;
    avatar: string | null;
};

export type WikiRow = {
    id: number;
    title: string;
    url: string;
    updatedAt: string | null;
    summary: string | null;
    isDraft: boolean;
};

export type WikiCategoryNode = {
    id: number;
    name: string;
    slug: string;
    url: string;
    description: string | null;
    parentId: number | null;
    pages: number;
    children: WikiCategoryNode[];
};

export type FlatCategory = {
    id: number;
    name: string;
    depth: number;
    parentId: number | null;
};

export type Revision = {
    id: number;
    by: string;
    byUrl: string | null;
    at: string | null;
    summary: string | null;
    isImport: boolean;
    title: string;
    size: number;
};

export type EditorOptions = { allowHtml: boolean; unsplash: boolean };

export type SavedDraft = {
    subject: string | null;
    message: string;
    savedAt: string | null;
} | null;
