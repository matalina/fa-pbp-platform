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

export type Pagination = { current: number; last: number; total: number };

export type ThreadRow = {
    id: number;
    subject: string;
    url: string;
    newUrl: string;
    startedBy: string;
    startedAt: string | null;
    replies: number;
    views: number;
    isSticky: boolean;
    isClosed: boolean;
    isNsfw: boolean;
    isComplete?: boolean;
    isSceneClosed?: boolean;
    isMoved: boolean;
    isHidden?: boolean;
    unread: boolean;
    lastPost: { by: string; at: string; url: string } | null;
    forum: { id: number; name: string; url: string } | null;
};

export type IdentityOption = {
    value: string;
    label: string;
    shared: boolean;
    light?: string | null;
    dark?: string | null;
    /** Past lives: the character whose colours they use. */
    characterId?: number | null;
};

export type Draft = {
    subject: string | null;
    message: string;
    identity: string | null;
    savedAt: string | null;
};

export type AuthorCard = {
    kind: 'character' | 'account' | 'past-life';
    name: string;
    initials: string;
    avatar: string | null;
    subtitle: string;
    characterId: number | null;
    url: string | null;
    /** A post written as a past life: the character it was a life of. */
    pastLifeOf?: { name: string; url: string };
};

export type PostCard = {
    id: number;
    number: number;
    url: string;
    createdAt: string | null;
    editedAt: string | null;
    html: string;
    signatureHtml: string | null;
    author: AuthorCard;
    postedBy: string | null;
    isFirst: boolean;
    isMine: boolean;
    canEdit: boolean;
    canChangeIdentity: boolean;
    identity: string;
    source: string | null;
    format: 'mybb' | 'mixed';
    attachments: UploadCard[];
    isNsfw: boolean;
    canToggleNsfw: boolean;
    hidden: false;
    isHidden: boolean;
    canModerate: boolean;
    edit: {
        byAuthor: boolean;
        by: string | null;
        byModerator: boolean;
        reason: string | null;
        historyUrl: string | null;
    } | null;
};

/** An NSFW post, for a reader who can't see NSFW content: a notice only. */
export type HiddenPost = {
    id: number;
    number: number;
    url: string;
    hidden: true;
};

export type UploadCard = {
    id: number;
    name: string;
    url: string;
    pageUrl: string;
    isImage: boolean;
    width: number | null;
    height: number | null;
    size: string;
    bbcode: string;
};
