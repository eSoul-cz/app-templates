/** What an assistant may be granted. A tool declares the one it needs and is refused without it. */
export const scopes = ['content:read', 'content:write'] as const;
export type Scope = (typeof scopes)[number];

export const isScope = (value: string): value is Scope => (scopes as readonly string[]).includes(value);

/** Space-separated scope string to the known scopes (unknown names dropped, no duplicates). */
export const parseScopes = (value: string | null | undefined): Scope[] => [...new Set((value ?? '').split(/\s+/).filter(isScope))];
