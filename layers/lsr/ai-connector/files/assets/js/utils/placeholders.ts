/** Fills `{name}` placeholders in one pass, so a value that itself contains a placeholder is shown as it is. */
export function fillPlaceholders(template: string, values: Record<string, string>): string {
    return template.replace(/\{(\w+)\}/g, (match, name: string) => values[name] ?? match);
}
