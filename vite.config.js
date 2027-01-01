import {existsSync} from 'node:fs';
import {fileURLToPath} from 'node:url';
import {defineConfig, loadEnv} from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from "@tailwindcss/vite";
import react from '@vitejs/plugin-react';

const cloudInputs = [
    'packages/Cloud/resources/css/cloud.css',
    'packages/Cloud/resources/js/motion.js',
    'packages/Cloud/resources/css/documentation.css',
    'packages/Cloud/resources/js/documentation.js',
    'packages/Cloud/resources/js/api-reference.js',
    'packages/Cloud/resources/css/react/theme.css',
    'packages/Cloud/resources/css/filament/admin/theme.css',
];

// A phone on its side is wider than `sm`, so the app's breakpoints read it as a phone by its height too.
// A custom `max-sm` variant would sort after `dark:`, so this rewrites the queries Tailwind has already ordered.
function phoneOnItsSide() {
    const side = '((width < 64rem) and (height < 30rem))';

    return {
        name: 'phone-on-its-side',
        enforce: 'pre',
        transform(code, id) {
            if (!/\/resources\/css\/react\/theme\.css$/.test(id.split('?')[0])) {
                return null;
            }

            return {
                code: code.replace(/@media[^{]*/g, (query) => query
                    .replace(/\(width < (40|48)rem\)/g, (narrow) => `(${narrow} or ${side})`)
                    .replace(/\((min-width:|width >=)\s*(40|48)rem\)/g, (wide) => `(${wide} and (not ${side}))`)),
                map: null,
            };
        },
    };
}

export default defineConfig(({mode}) => {
    const cloud = ['1', 'true', 'yes', 'on'].includes(String(loadEnv(mode, process.cwd(), '').RELATICLE_CLOUD ?? '').trim().toLowerCase())
        && existsSync(new URL('packages/Cloud', import.meta.url));

    return {
        plugins: [
            laravel({
                input: [
                    'resources/css/app.css',
                    'resources/js/app.js',
                    'resources/js/inertia.tsx',
                    'resources/js/standalone.tsx',
                    'resources/css/react/theme.css',
                    // The system admin panel
                    'resources/js/passkeys.js',
                    'resources/css/filament/admin/theme.css',
                    // The cloud package is absent from self-hosted builds
                    ...(cloud ? cloudInputs : []),
                ],
                refresh: true,
            }),
            react(),
            tailwindcss(),
            phoneOnItsSide(),
        ],
        resolve: {
            alias: {
                '@': '/resources/js',
                // The React pages of the cloud package. The folder does not exist in a self-hosted build, so it adds none.
                '@hosted': fileURLToPath(new URL(cloud ? 'packages/Cloud/resources/js' : 'resources/js/hosted', import.meta.url)),
            },
        },
    };
});
