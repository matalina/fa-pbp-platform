import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/**
 * Formats dates in the reader's time zone (their setting, or the site
 * default), so every time on the site matches what the member chose.
 */
export function useDates() {
    const page = usePage<{ timezone: string }>();
    const timezone = computed(() => page.props.timezone || 'UTC');

    function format(
        value: string | Date | null | undefined,
        options: Intl.DateTimeFormatOptions = {
            dateStyle: 'medium',
            timeStyle: 'short',
        },
    ): string {
        if (!value) {
            return '';
        }

        return new Intl.DateTimeFormat(undefined, {
            ...options,
            timeZone: timezone.value,
        }).format(new Date(value));
    }

    const formatDate = (value: string | Date | null | undefined): string =>
        format(value, { dateStyle: 'medium' });

    /**
     * "just now", "5 minutes ago", "3 hours ago", "yesterday", then a date.
     */
    function relative(value: string | Date | null | undefined): string {
        if (!value) {
            return '';
        }

        const seconds = (Date.now() - new Date(value).getTime()) / 1000;

        if (seconds < 60) {
            return 'just now';
        }

        if (seconds < 3600) {
            const minutes = Math.floor(seconds / 60);

            return `${minutes} minute${minutes === 1 ? '' : 's'} ago`;
        }

        if (seconds < 86400) {
            const hours = Math.floor(seconds / 3600);

            return `${hours} hour${hours === 1 ? '' : 's'} ago`;
        }

        if (seconds < 172800) {
            return 'yesterday';
        }

        return formatDate(value);
    }

    return { timezone, format, formatDate, relative };
}

/** The browser's own time zone, used to pre-fill sign-up. */
export function browserTimezone(): string {
    try {
        return Intl.DateTimeFormat().resolvedOptions().timeZone ?? '';
    } catch {
        return '';
    }
}
