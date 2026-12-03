import { usePage } from '@inertiajs/react';
import { useCallback } from 'react';

/**
 * Translation helper. Keys are the English strings; `bn.json` maps them to Bangla.
 * Placeholders use `:name` like Laravel.
 */
export function translate(
    translations: Record<string, string>,
    key: string,
    replace: Record<string, string | number> = {},
): string {
    let text = translations[key] ?? key;

    for (const [name, value] of Object.entries(replace)) {
        text = text.replaceAll(`:${name}`, String(value));
    }

    return text;
}

export function useT(): (
    key: string,
    replace?: Record<string, string | number>,
) => string {
    const { translations } = usePage().props;

    return useCallback(
        (key: string, replace: Record<string, string | number> = {}) =>
            translate(translations, key, replace),
        [translations],
    );
}
