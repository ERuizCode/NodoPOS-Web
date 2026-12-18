import type { AppearancePrefs, Branding } from '@/types';
import { createInertiaApp, router } from '@inertiajs/vue3';
import { i18nVue } from 'laravel-vue-i18n';
import { initializeTheme } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { applyAppearance } from '@/lib/appearance';
import { initializeFlashToast } from '@/lib/flashToast';

const appName = import.meta.env.VITE_APP_NAME || 'NodoPOS';

// The business name (Settings > Business) replaces the app name in the tab title.
let brandName = appName;

void createInertiaApp({
    title: (title) => (title ? `${title} - ${brandName}` : brandName),
    layout: (name) => {
        switch (true) {
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    withApp: (app, { page }) => {
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
        app.use(i18nVue, {
            lang: page.props.locale,
            resolve: async (lang: string) => {
                const langs = import.meta.glob<{
                    default: Record<string, string>;
                }>('../../lang/*.json');

                return await langs[`../../lang/${lang}.json`]();
            },
        });
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on page load...
initializeTheme();

// Each page carries the user's effective look and the business branding.
const applyPage = ({
    appearance,
    branding,
}: {
    appearance: AppearancePrefs;
    branding?: Branding;
}) => {
    brandName = branding?.name || appName;
    applyAppearance(appearance);
};

router.on('navigate', (event) => applyPage(event.detail.page.props));
// A save that returns to the same page may not fire "navigate"; apply it on every successful visit too.
router.on('success', (event) => applyPage(event.detail.page.props));

// This will listen for flash toast data from the server...
initializeFlashToast();
