import { router } from '@inertiajs/vue3';
import AppearanceController from '@/actions/App/Http/Controllers/Settings/AppearanceController';
import { storeTheme } from '@/composables/useAppearance';
import type { AppearancePrefs } from '@/types';

/** Puts the effective look on <html>, the same data attributes the server renders on first load. */
export function applyAppearance(a: AppearancePrefs): void {
    const root = document.documentElement;
    const isHex = a.accent.startsWith('#');

    root.dataset.accent = isHex ? 'custom' : a.accent;
    root.dataset.radius = a.radius;
    root.dataset.textSize = a.text_size;
    root.dataset.density = a.density;
    root.dataset.font = a.font;
    root.dataset.spacing = a.spacing;
    root.dataset.contrast = a.contrast;
    root.dataset.motion = a.motion;
    root.dataset.focus = a.focus;
    root.dataset.targets = a.targets;

    if (isHex) {
        root.style.setProperty('--accent-custom', a.accent);
    } else {
        root.style.removeProperty('--accent-custom');
    }

    storeTheme(a.theme);
}

let queue = Promise.resolve();

/** Saves options one request at a time: a new Inertia visit would cancel one still running, losing a quick click. */
export function saveAppearance(values: Partial<AppearancePrefs>): void {
    queue = queue.then(
        () =>
            new Promise<void>((done) =>
                router.patch(AppearanceController.update(), values, {
                    preserveScroll: true,
                    onFinish: () => done(),
                }),
            ),
    );
}

/** Attributes that give an element (and its children) an accent; "same" adds nothing, so it inherits. */
export function accentAttrs(value: string): Record<string, unknown> {
    if (value === 'same') {
        return {};
    }

    return value.startsWith('#')
        ? { 'data-accent': 'custom', style: { '--accent-custom': value } }
        : { 'data-accent': value };
}

function luminance(hex: string): number {
    const [r, g, b] = [1, 3, 5].map((i) => {
        const c = parseInt(hex.slice(i, i + 2), 16) / 255;

        return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    });

    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

/** WCAG contrast ratio between two #rrggbb colors (1 to 21). */
export function contrastRatio(hexA: string, hexB: string): number {
    const [a, b] = [luminance(hexA), luminance(hexB)].sort((x, y) => y - x);

    return (a + 0.05) / (b + 0.05);
}
