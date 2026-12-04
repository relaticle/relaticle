import {createApiReference} from '@scalar/api-reference';
import '@scalar/api-reference/style.css';

// Mirrors Illuminate\Support\Str::slug for ASCII, so links built in PHP land on the same tag and operation.
const slug = (value) => value
    .replace(/_+/g, '-')
    .replaceAll('@', '-at-')
    .toLowerCase()
    .replace(/[^-\p{L}\p{N}\s]+/gu, '')
    .replace(/[-\s]+/g, '-')
    .replace(/^-+|-+$/g, '');

const isDark = () => document.documentElement.classList.contains('dark');

const element = document.getElementById('api-reference');

if (element) {
    createApiReference(element, {
        url: element.dataset.specUrl,
        theme: 'none',
        hideDarkModeToggle: true,
        forceDarkModeState: isDark() ? 'dark' : 'light',
        telemetry: false,
        showDeveloperTools: 'never',
        hideClientButton: true,
        agent: {disabled: true},
        authentication: {preferredSecurityScheme: 'default'},
        generateTagSlug: (tag) => slug(tag.name ?? ''),
        generateOperationSlug: (operation) => slug(`${operation.method} ${operation.path.replaceAll('/', ' ')}`),
        ...(element.dataset.mcpUrl ? {mcp: {name: element.dataset.mcpName, url: element.dataset.mcpUrl}} : {}),
    });

    // The reference keeps the mode it mounted with; its own styles key a few rules on these body classes.
    new MutationObserver(() => {
        document.body.classList.toggle('dark-mode', isDark());
        document.body.classList.toggle('light-mode', !isDark());
    }).observe(document.documentElement, {attributes: true, attributeFilter: ['class']});
}
