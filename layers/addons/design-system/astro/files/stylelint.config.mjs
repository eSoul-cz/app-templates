// @ts-check
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);

/** @type {import('stylelint').Config} */
export default {
    extends: ['@esoul-cz/ui/stylelint'],
    // Which custom properties exist: the kit's contract and the project's tokens (`no-unknown-custom-properties`).
    referenceFiles: [require.resolve('@esoul-cz/ui/css/contract.css'), 'src/styles/tokens.css'],
    overrides: [{ files: ['**/*.vue', '**/*.astro'], customSyntax: 'postcss-html' }],
};
