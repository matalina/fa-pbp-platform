export type ChatSpeaker = {
    kind: 'character' | 'account' | 'bot';
    name: string;
    initials: string;
    avatar: string | null;
    url: string | null;
    /** The character's speech colours as CSS variables for .fa-ct. */
    style: string;
    /** Who plays the character (members may see this). */
    owner: string | null;
};

export type ChatMessage = {
    id: number;
    kind: 'message' | 'emote' | 'bot' | 'announce';
    html: string;
    at: string | null;
    edited: boolean;
    hidden: boolean;
    who: ChatSpeaker;
    mine: boolean;
    /** The text as typed, for editing (own messages only). */
    source: string | null;
    canReport: boolean;
    canModerate: boolean;
};

export type ChatChannelLink = {
    id: number;
    name: string;
    url: string;
    isIc: boolean;
    isPrivate: boolean;
    current: boolean;
    unread: number;
};

export type ChatSidebarGroup = {
    name: string | null;
    channels: ChatChannelLink[];
};

export type ChatPerson = {
    userId: number;
    who: ChatSpeaker;
    account: string;
    hidden: boolean;
    me: boolean;
    canModerate: boolean;
};

export type ChatRoster = { people: ChatPerson[]; hidden: number };

export type ChatRestriction = {
    id: number;
    kind: 'mute' | 'remove';
    account: string;
    until: string | null;
    by: string | null;
    reason: string | null;
};

export type SpeakAsOption = { value: string; label: string };

/* Staff: chat setup ------------------------------------------------ */

export type ChatSetupOption = { id: number; name: string };

export type ChatSetupChannel = {
    id: number;
    categoryId: number | null;
    name: string;
    slug: string;
    url: string;
    topic: string | null;
    isIc: boolean;
    viewAccess: 'members' | 'groups';
    postAccess: 'members' | 'groups';
    viewGroups: number[];
    postGroups: number[];
    moderators: number[];
    isDefault: boolean;
    botEnabled: boolean;
    messages: number;
};

export type ChatBotLine = {
    id: number;
    kind: 'welcome' | 'saying';
    text: string;
};
