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
    'packages/Cloud/resources/css/filament/app/theme.css',
    'packages/Cloud/resources/css/filament/admin/theme.css',
];

const richEditorPlugins = '/resources/js/filament/rich-content-plugins/';
const richEditorPackages = ['@tiptap/extension-list'];
const richEditorModules = {
    '@tiptap/core': 'core',
    '@tiptap/pm/state': 'pmState',
    '@tiptap/pm/model': 'pmModel',
    '@tiptap/pm/view': 'pmView',
};
const richEditorModulePrefix = '\0filament-tiptap:';
// React bundles its own TipTap, so a package both use exists twice: this copy is the one built against Filament's.
const filamentCopy = '?filament-tiptap';

function filamentRichEditorModules() {
    const isRichEditorPackage = (id) => richEditorPackages.some((name) => id === name || id.startsWith(`${name}/`));
    const insideRichEditorPlugin = (importer) => importer.includes(richEditorPlugins) || importer.endsWith(filamentCopy);

    return {
        name: 'filament-rich-editor-modules',
        enforce: 'pre',
        async resolveId(id, importer, options) {
            if (!importer || !insideRichEditorPlugin(importer)) {
                return null;
            }

            if (id in richEditorModules) {
                return richEditorModulePrefix + id;
            }

            if (/^(@tiptap\/(core|pm)|prosemirror-)/.test(id)) {
                this.error(`${importer} imports ${id}, a second TipTap or ProseMirror copy. Only ${Object.keys(richEditorModules).join(', ')} resolve to Filament's editor.`);
            }

            if (id.startsWith('@tiptap/') && !isRichEditorPackage(id)) {
                this.error(`${importer} imports ${id}. List it in richEditorPackages in vite.config.js, or it bundles its own TipTap.`);
            }

            const isPackageFile = isRichEditorPackage(id) || importer.endsWith(filamentCopy);
            const file = isPackageFile ? await this.resolve(id, importer.replace(filamentCopy, ''), { ...options, skipSelf: true }) : null;

            return file && { ...file, id: `${file.id}${filamentCopy}` };
        },
        async load(id) {
            if (!id.startsWith(richEditorModulePrefix)) {
                return null;
            }

            const specifier = id.slice(richEditorModulePrefix.length);
            const names = Object.keys(await import(specifier)).filter((name) => name !== 'default');

            return [
                `const pick = (name) => window.FilamentRichEditor.tiptap.${richEditorModules[specifier]}[name];`,
                ...names.map((name) => `export const ${name} = /* @__PURE__ */ pick(${JSON.stringify(name)});`),
            ].join('\n');
        },
        generateBundle(_options, bundle) {
            for (const chunk of Object.values(bundle)) {
                if (chunk.type === 'chunk' && chunk.facadeModuleId?.includes(richEditorPlugins) && !chunk.exports.includes('default')) {
                    this.error(`${chunk.fileName} has no default export, which Filament needs to load it as a rich editor plugin.`);
                }
            }
        },
    };
}

// A phone on its side is wider than `sm`, so the app panel's breakpoints read it as a phone by its height too.
// A custom `max-sm` variant would sort after `dark:`, so this rewrites the queries Tailwind has already ordered.
function phoneOnItsSide() {
    const side = '((width < 64rem) and (height < 30rem))';

    return {
        name: 'phone-on-its-side',
        enforce: 'pre',
        transform(code, id) {
            if (!/\/resources\/css\/filament\/app\/theme\.css$/.test(id.split('?')[0])) {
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
                    // Passkeys client (loaded on demand by Blade components)
                    'resources/js/passkeys.js',
                    // Chat
                    'packages/Chat/resources/js/chat.js',
                    // AI autofill prompt editor
                    'packages/Enrichment/resources/js/prompt-editor.js',
                    // Filament
                    'resources/css/filament/app/theme.css',
                    'resources/css/filament/admin/theme.css',
                    'resources/js/filament/rich-content-plugins/checklist.js',
                    // The cloud package is absent from self-hosted builds
                    ...(cloud ? cloudInputs : []),
                ],
                refresh: true,
            }),
            react(),
            tailwindcss(),
            phoneOnItsSide(),
            filamentRichEditorModules(),
        ],
        build: {
            rolldownOptions: {
                // Filament imports a rich editor plugin's default export, which an app build strips by default.
                preserveEntrySignatures: 'exports-only',
            },
        },
        // A pre-bundled copy would pull in its own TipTap instead of Filament's.
        optimizeDeps: {
            exclude: richEditorPackages,
        },
        resolve: {
            alias: {
                '@': '/resources/js',
                // The React pages of the cloud package. The folder does not exist in a self-hosted build, so it adds none.
                '@hosted': fileURLToPath(new URL(cloud ? 'packages/Cloud/resources/js' : 'resources/js/hosted', import.meta.url)),
            },
        },
    };
});
