import type { Ref } from 'vue';
import { computed, ref } from 'vue';
import { requestJson } from '@/lib/http';

export type MentionSuggestion = {
    kind: 'character' | 'account';
    id: number;
    name: string;
    detail: string;
    /** What goes into the text: @"Name"#c42 or @"Name"#a7. */
    insert: string;
};

/**
 * @mention autocomplete for any plain-text box (posts now; private
 * messages and chat later). Typing @ and a few letters suggests accounts
 * and approved characters by first name, full name or also-known-as name;
 * picking one inserts the mention saved by id.
 *
 * Wire it to a textarea or input:
 *   const mentions = useMentions(textarea, model, 'post-message');
 *   <textarea v-bind="mentions.inputAttrs.value" @input="mentions.update"
 *       @click="mentions.update" @keydown="mentions.keydown" @blur="mentions.close" />
 *   <MentionList :mentions="mentions" />
 */
export function useMentions(
    field: Ref<HTMLTextAreaElement | HTMLInputElement | null>,
    model: Ref<string>,
    id: string,
) {
    const results = ref<MentionSuggestion[]>([]);
    const active = ref(0);
    const query = ref<string | null>(null);
    const listId = `${id}-mentions`;
    let start = -1;
    let timer: number | undefined;
    let latest = 0;

    const open = computed(
        () => query.value !== null && results.value.length > 0,
    );

    /** What follows the @ just before the caret, if the caret is in a mention. */
    function typedQuery(): string | null {
        const el = field.value;

        if (!el || el.selectionStart !== el.selectionEnd) {
            return null;
        }

        const before = model.value.slice(0, el.selectionStart ?? 0);
        const match = before.match(
            /(?:^|[\s([>])@([^\s@"#[\]][^@"#\n[\]]{0,40})$/u,
        );

        if (!match || match[1].split(' ').length > 4) {
            return null;
        }

        start = before.length - match[1].length - 1;

        return match[1];
    }

    function update(): void {
        const typed = typedQuery();
        query.value = typed;
        window.clearTimeout(timer);

        if (typed === null || typed.trim() === '') {
            results.value = [];

            return;
        }

        timer = window.setTimeout(() => void fetchSuggestions(typed), 150);
    }

    async function fetchSuggestions(typed: string): Promise<void> {
        const request = ++latest;

        try {
            const data = await requestJson<{ results: MentionSuggestion[] }>(
                'GET',
                `/mentions/suggest?q=${encodeURIComponent(typed)}`,
            );

            if (request === latest && query.value === typed) {
                results.value = data.results;
                active.value = 0;
            }
        } catch {
            results.value = [];
        }
    }

    function pick(suggestion: MentionSuggestion): void {
        const el = field.value;

        if (!el || start < 0) {
            return;
        }

        const end = el.selectionStart ?? start;
        const text = `${suggestion.insert} `;
        model.value =
            model.value.slice(0, start) + text + model.value.slice(end);
        close();

        requestAnimationFrame(() => {
            el.focus();
            el.setSelectionRange(start + text.length, start + text.length);
        });
    }

    function close(): void {
        query.value = null;
        results.value = [];
    }

    function keydown(event: KeyboardEvent): void {
        if (!open.value) {
            return;
        }

        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const step = event.key === 'ArrowDown' ? 1 : -1;
            active.value =
                (active.value + step + results.value.length) %
                results.value.length;
        } else if (event.key === 'Enter' || event.key === 'Tab') {
            event.preventDefault();
            pick(results.value[active.value]);
        } else if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            close();
        }
    }

    const optionId = (index: number): string => `${listId}-${index}`;

    /** Combobox attributes for the text box. */
    const inputAttrs = computed(() => ({
        role: 'combobox',
        'aria-autocomplete': 'list' as const,
        'aria-expanded': open.value,
        'aria-controls': listId,
        'aria-activedescendant': open.value
            ? optionId(active.value)
            : undefined,
    }));

    return {
        results,
        active,
        open,
        listId,
        optionId,
        inputAttrs,
        update,
        keydown,
        pick,
        close,
    };
}

export type Mentions = ReturnType<typeof useMentions>;
