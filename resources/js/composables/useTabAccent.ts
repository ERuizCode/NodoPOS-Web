import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { accentAttrs } from '@/lib/appearance';

/** Bind with v-bind on a tab bar so its tabs use the user's second color. */
export function useTabAccent() {
    const page = usePage();

    return computed(() => accentAttrs(page.props.appearance.tabs_accent));
}
