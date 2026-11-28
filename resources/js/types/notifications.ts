export type NotificationItem = {
    id: number;
    kind: string;
    text: string;
    detail: string | null;
    url: string;
    unread: boolean;
    at: string | null;
};
