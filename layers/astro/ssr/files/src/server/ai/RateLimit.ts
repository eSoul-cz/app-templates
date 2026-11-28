export type RateResult = { readonly allowed: true } | { readonly allowed: false; readonly retryAfterSeconds: number };

interface Window {
    count: number;
    resetAt: number;
}

const pruneAbove = 10_000;

/**
 * Tool calls per window and per key (the id of a connection). In memory like the login throttle: per process, a restart
 * resets it. A call counts when it is made, whatever its outcome, so a refused call cannot be retried for free.
 */
export class ToolRateLimit {
    readonly #windows = new Map<string, Window>();
    readonly #limit: number;
    readonly #windowMs: number;
    readonly #now: () => number;

    constructor(limit: number, windowMs = 60_000, now: () => number = Date.now) {
        this.#limit = limit;
        this.#windowMs = windowMs;
        this.#now = now;
    }

    hit(key: string): RateResult {
        const now = this.#now();
        let window = this.#windows.get(key);
        if (!window || window.resetAt <= now) {
            if (this.#windows.size >= pruneAbove) for (const [k, w] of this.#windows) if (w.resetAt <= now) this.#windows.delete(k);
            window = { count: 0, resetAt: now + this.#windowMs };
            this.#windows.set(key, window);
        }
        if (window.count >= this.#limit) return { allowed: false, retryAfterSeconds: Math.ceil((window.resetAt - now) / 1000) };
        window.count += 1;
        return { allowed: true };
    }
}
