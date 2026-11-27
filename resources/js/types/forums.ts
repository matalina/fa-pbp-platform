export type ForumKind = 'ic' | 'ooc';

export type LastPost = {
    threadTitle: string;
    url: string;
    by: string;
    at: string;
};

export type ForumRow = {
    id: number;
    name: string;
    url: string;
    description: string | null;
    kind: ForumKind;
    isOpen: boolean;
    threads: number;
    posts: number;
    unread: boolean;
    lastPost: LastPost | null;
    subforums: { id: number; name: string; url: string }[];
};

export type ForumCategory = {
    id: number;
    name: string;
    url: string;
    kind: ForumKind;
    forums: ForumRow[];
};

export type Crumb = { id: number; name: string; url: string };
