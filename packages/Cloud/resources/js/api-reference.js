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
        hideSearch: true,
        localization: {locale: document.documentElement.lang},
        telemetry: false,
        showDeveloperTools: 'never',
        hideClientButton: true,
        agent: {disabled: true},
        mcp: {disabled: true},
        authentication: {preferredSecurityScheme: 'default'},
        generateTagSlug: (tag) => slug(tag.name ?? ''),
        generateOperationSlug: (operation) => slug(`${operation.method} ${operation.path.replaceAll('/', ' ')}`),
    });

    // Scalar reads its mode once at mount and writes it back to these body classes on an OS theme change,
    // so the docs mode is restated whenever either element's classes change.
    const followDocsTheme = () => {
        document.body.classList.toggle('dark-mode', isDark());
        document.body.classList.toggle('light-mode', !isDark());
    };

    const observer = new MutationObserver(followDocsTheme);
    observer.observe(document.documentElement, {attributes: true, attributeFilter: ['class']});
    observer.observe(document.body, {attributes: true, attributeFilter: ['class']});
}
