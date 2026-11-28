import type { Colours } from '@/lib/preview';
import type { IdentityOption } from '@/types/forums';

/**
 * Who the editor's preview colours [speech] and friends as: the chosen
 * identity's name and speech colours.
 */
export function posterFor(
    options: IdentityOption[],
    value: string,
): { name: string; colours: Colours | null } {
    const option = options.find((o) => o.value === value);
    const name = (option?.label ?? '').replace(
        / \((account|shared|past life of [^)]*)\)$/,
        '',
    );
    const id = value.startsWith('character:')
        ? Number(value.slice(10))
        : (option?.characterId ?? 0);

    return {
        name,
        colours:
            id && option
                ? {
                      id,
                      name,
                      light: option.light ?? null,
                      dark: option.dark ?? null,
                  }
                : null,
    };
}
