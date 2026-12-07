import { createInertiaApp } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import AdminSettingsLayout from '@/layouts/admin/SettingsLayout.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import StoreLayout from '@/layouts/StoreLayout.vue';
import { initializeBrand } from '@/lib/brand';
import { initializeFlashToast } from '@/lib/flashToast';

void createInertiaApp({
    title: (title, page) =>
        [title, page.props.name].filter(Boolean).join(' - '),
    layout: (name) => {
        switch (true) {
            case name.startsWith('store/'):
                return StoreLayout;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            case /^admin\/([A-Z]|emails\/)/.test(name):
                return [AppLayout, AdminSettingsLayout];
            default:
                return AppLayout;
        }
    },
    withApp: (app) => {
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on page load...
initializeTheme();

// This will keep the brand colour up to date...
initializeBrand();

// This will listen for flash toast data from the server...
initializeFlashToast();
