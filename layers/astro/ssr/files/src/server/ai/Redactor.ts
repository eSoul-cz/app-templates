/**
 * Prepares the arguments of a tool call for the audit log: a value under a sensitive key is replaced and a long string
 * is cut, so the log keeps neither a secret nor an unbounded text.
 */
export const redacted = '[redacted]';

const sensitiveKey = /pass(word|phrase)?|secret|token|authorization|api[-_]?key|credential|cookie|private|signature|otp|code_verifier/i;

export function redact(value: unknown, maxString = 200, maxDepth = 6, depth = 0): unknown {
    if (Array.isArray(value)) return depth >= maxDepth ? '[nested]' : value.map((item) => redact(item, maxString, maxDepth, depth + 1));
    if (value !== null && typeof value === 'object') {
        if (depth >= maxDepth) return '[nested]';
        return Object.fromEntries(
            Object.entries(value).map(([key, item]) => [key, sensitiveKey.test(key) ? redacted : redact(item, maxString, maxDepth, depth + 1)]),
        );
    }
    if (typeof value === 'string') {
        return value.length > maxString ? `${value.slice(0, maxString)}…[truncated ${value.length - maxString} characters]` : value;
    }
    if (value === undefined || typeof value === 'function' || typeof value === 'symbol') return `[${typeof value}]`;
    return value;
}
