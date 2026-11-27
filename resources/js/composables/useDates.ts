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

    return { timezone, format, formatDate };
}

/** The browser's own time zone, used to pre-fill sign-up. */
export function browserTimezone(): string {
    try {
        return Intl.DateTimeFormat().resolvedOptions().timeZone ?? '';
    } catch {
        return '';
    }
}
