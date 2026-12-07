// @ts-check
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);

/** @type {import('stylelint').Config} */
export default {
    extends: ['@esoul-cz/ui/stylelint'],
    // Which custom properties exist: the kit's contract and the project's tokens (`no-unknown-custom-properties`).
    referenceFiles: [require.resolve('@esoul-cz/ui/css/contract.css'), 'resources/css/tokens.css'],
    // A Filament panel theme is a separate Tailwind build; it is not part of the design system.
    ignoreFiles: ['resources/css/filament/**'],
    overrides: [{ files: ['**/*.vue'], customSyntax: 'postcss-html' }],
};
