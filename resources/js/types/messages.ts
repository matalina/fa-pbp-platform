import type { AuthorCard } from '@/types/forums';

/** Someone picked in a people or character picker. */
export type Picked = { id: number; name: string; detail: string };

export type CharacterRef = { id: number; name: string; url: string | null };

export type MessageCard = {
    id: number;
    kind: 'message';
    number: number;
    url: string;
    createdAt: string | null;
    editedAt: string | null;
    html: string;
    author: AuthorCard;
    about: CharacterRef | null;
    aboutId: number | null;
    isMine: boolean;
    canEdit: boolean;
    source: string;
    format: 'mybb' | 'mixed';
    edit: { reason: string | null; historyUrl: string | null } | null;
};

/** "Alice added Bob." / "Bob left the conversation." */
export type MessageNotice = {
    id: number;
    kind: 'added' | 'left';
    createdAt: string | null;
    text: string;
};

export type ConversationRow = {
    id: number;
    subject: string;
    url: string;
    with: string[];
    withMore: number;
    messages: number;
    unread: boolean;
    muted: boolean;
    archived: boolean;
    last: { by: string; at: string } | null;
};

export type Person = {
    id: number;
    name: string;
    url: string | null;
    isMe: boolean;
    blocked: boolean;
    canBlock: boolean;
};
