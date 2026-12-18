import { useMediaQuery } from '@vueuse/core';
import { computed } from 'vue';

// How many cards fill two rows of the product picker grid:
// grid-cols-3 sm:grid-cols-4 md:grid-cols-5 lg:grid-cols-6 xl:grid-cols-8 (keep both in step).
export function useTwoRowLimit() {
    const sm = useMediaQuery('(min-width: 640px)');
    const md = useMediaQuery('(min-width: 768px)');
    const lg = useMediaQuery('(min-width: 1024px)');
    const xl = useMediaQuery('(min-width: 1280px)');

    return computed(
        () =>
            2 * (xl.value ? 8 : lg.value ? 6 : md.value ? 5 : sm.value ? 4 : 3),
    );
}
