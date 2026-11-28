import { requestJson } from '@/lib/http';
import type { Picked } from '@/types/messages';

/** Members to message: by account name, or by a character they play. */
export async function findRecipients(typed: string): Promise<Picked[]> {
    return requestJson<Picked[]>(
        'GET',
        `/messages/recipients?q=${encodeURIComponent(typed)}`,
    );
}

/** Approved characters, for a message's "re: [character]". */
export async function findCharacters(typed: string): Promise<Picked[]> {
    const data = await requestJson<{
        results: { kind: string; id: number; name: string; detail: string }[];
    }>('GET', `/mentions/suggest?q=${encodeURIComponent(typed)}`);

    return data.results
        .filter((r) => r.kind === 'character')
        .map((r) => ({ id: r.id, name: r.name, detail: r.detail }));
}

/** The live event when the member's unread conversation count changes. */
export const MESSAGES_CHANGED = '.messages.changed';
