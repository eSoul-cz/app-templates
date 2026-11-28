import { createHash, randomBytes, timingSafeEqual } from 'node:crypto';

/** 256 random bits. Authorization codes, access tokens, refresh tokens and client ids all come from here. */
export const randomToken = (): string => randomBytes(32).toString('base64url');

/** What the database stores of a token. The tokens are random, so a plain hash is enough (no password-style stretching). */
export const hashToken = (token: string): string => createHash('sha256').update(token).digest('base64url');

/** PKCE S256 (RFC 7636): the challenge of a code verifier. */
export const pkceChallenge = (verifier: string): string => createHash('sha256').update(verifier).digest('base64url');

export function safeEqual(a: string, b: string): boolean {
    const left = Buffer.from(a);
    const right = Buffer.from(b);
    return left.length === right.length && timingSafeEqual(left, right);
}
