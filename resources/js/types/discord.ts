export type DiscordForum = {
    id: number;
    name: string;
    depth: number;
    isCategory: boolean;
    public: boolean;
};

export type DiscordChannelRow = {
    id: number;
    name: string;
    webhook: string;
    sendThreads: boolean;
    sendPosts: boolean;
    sendCharacters: boolean;
    isActive: boolean;
    forums: number[];
    lastSentAt: string | null;
    lastError: string | null;
};
