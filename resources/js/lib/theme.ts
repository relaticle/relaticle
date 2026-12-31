const MODE = 'filament:theme:mode';
const prefersDark = window.matchMedia('(prefers-color-scheme: dark)');

export const chosenTheme = () => localStorage.getItem(MODE) ?? getComputedStyle(document.documentElement).getPropertyValue('--default-theme-mode').trim();

const draw = () => {
    const theme = chosenTheme();

    document.documentElement.classList.toggle('dark', theme === 'dark' || (theme === 'system' && prefersDark.matches));
};

export const chooseTheme = (theme: string) => {
    localStorage.setItem(MODE, theme);
    draw();
};

prefersDark.addEventListener('change', draw);

const ACCENT = 'accent';

// The document sets the accent before the first paint. None is the brand's own.
export const chosenAccent = () => localStorage.getItem(ACCENT);

export const chooseAccent = (accent: string | null) => {
    if (accent === null) {
        localStorage.removeItem(ACCENT);
        delete document.documentElement.dataset.accent;
    } else {
        localStorage.setItem(ACCENT, accent);
        document.documentElement.dataset.accent = accent;
    }
};
