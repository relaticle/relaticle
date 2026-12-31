export function announce(name: string, detail?: object): void;
export function hear<Detail>(name: string, heard: (detail: Detail) => void): () => void;
