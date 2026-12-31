// Safari before 17 has no URL.canParse().
export function hostOf(address: string) {
    try {
        return new URL(address).hostname;
    } catch {
        return address;
    }
}
