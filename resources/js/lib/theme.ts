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
