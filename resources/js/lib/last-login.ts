const KEY = 'relaticle:last-login';

export const lastLogin = () => localStorage.getItem(KEY);
export const rememberLogin = (method: string) => localStorage.setItem(KEY, method);
