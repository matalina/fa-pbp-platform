export type CharacterStatus =
    | 'draft'
    | 'pending'
    | 'approved'
    | 'rejected'
    | 'retired';

export type OwnerLink = { name: string; url: string | null };

export type CharacterSummary = {
    id: number;
    name: string;
    url: string;
    status: CharacterStatus;
    isDeceased: boolean;
    isShared: boolean;
    avatar: string | null;
    initials: string;
    occupation: string | null;
    owner: OwnerLink | null;
};

export type CharacterProfile = CharacterSummary & {
    firstName: string;
    lastName: string | null;
    age: string | null;
    origin: string | null;
    physical: string | null;
    psychological: string | null;
    powers: string | null;
    talents: string[];
    loyalties: string[];
    isReborn: boolean;
    gods: { god: string; pantheon: string | null; label: string }[];
    otherLives: string[];
    isChanneler: boolean;
    currentStrength: number | null;
    potentialStrength: number | null;
    channelerLevel: string | null;
    signatureHtml: string | null;
    colours: { light: string | null; dark: string | null };
    bioThread: { url: string; subject: string } | null;
    approvedAt: string | null;
    secrets: string | null;
    canSeeSecrets: boolean;
};

export type SummaryEvent = { text: string; url: string | null };

export type StoryThread = {
    id: number;
    subject: string;
    url: string;
    forum: { name: string; url: string } | null;
    firstAt: string | null;
    lastAt: string | null;
    posts: number;
    summary: SummaryEvent[] | null;
};

export type MentionThread = {
    id: number;
    subject: string;
    url: string;
    forum: { name: string; url: string } | null;
    firstAt: string | null;
    role: 'present' | 'mentioned';
    summary: SummaryEvent[] | null;
};

export type HistoryEvent = {
    id: number;
    action: string;
    by: string;
    at: string | null;
    note: string | null;
    changes: { field: string; before: string | null; after: string | null }[];
};

export type ProfileForm = {
    first_name: string;
    last_name: string;
    age: string;
    origin: string;
    occupation: string;
    is_deceased: boolean;
    physical_description: string;
    psychological_description: string;
    powers: string;
    /** Only present for the owner. */
    secrets?: string;
    talents: number[];
    talents_other: string;
    loyalties: { id: number; detail: string }[];
    is_reborn: boolean;
    gods: { god: string; pantheon: string }[];
    other_lives: { name: string; age_label: string }[];
    is_channeler: boolean;
    current_strength: number | null;
    potential_strength: number | null;
    channeler_level: string | null;
    avatar: string | null;
    signature: string;
    speech_color_light: string | null;
    speech_color_dark: string | null;
};

export type ListOption = { id: number; name: string };

export type ClaimedGod = { key: string; label: string; character: string };

export const STATUS_LABELS: Record<CharacterStatus, string> = {
    draft: 'Draft',
    pending: 'Waiting for approval',
    approved: 'Approved',
    rejected: 'Not approved',
    retired: 'Retired',
};
