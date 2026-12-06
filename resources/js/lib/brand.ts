import { router } from '@inertiajs/vue3';

export type Brand = {
    logo: string | null;
    color: string | null;
    on_color: string | null;
};

/** The page arrives with the right colour (app.blade.php); this follows a change in the settings. */
export function initializeBrand(): void {
    router.on('success', (event) => {
        const brand = event.detail.page.props.brand as Brand | undefined;
        const style = document.getElementById('brand');

        if (style && brand) {
            style.textContent = brand.color
                ? `html:root, html.dark { --primary: ${brand.color}; --primary-foreground: ${brand.on_color}; --ring: ${brand.color}; }`
                : '';
        }
    });
}
