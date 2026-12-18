import { router } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { ref, watch } from 'vue';

// A search box that reloads the current list 300 ms after the user stops typing.
export function useSearchVisit(
    initial: string,
    url: (search: string) => string,
) {
    const search = ref(initial);
    const visit = useDebounceFn(() => {
        router.get(
            url(search.value),
            {},
            { preserveState: true, replace: true },
        );
    }, 300);

    watch(search, () => visit());

    return search;
}
