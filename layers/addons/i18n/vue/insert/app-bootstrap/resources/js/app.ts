// The catalog speaks the locale of the first page (its shared `locale` prop), loaded before that page renders.
const initialLocale = readInitialLocale();
const locale = initialLocale?.catalog ?? defaultLocale;
await loadLocale(locale);
