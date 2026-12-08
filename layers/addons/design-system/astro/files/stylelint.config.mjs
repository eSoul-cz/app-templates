// @ts-check

/** @type {import('stylelint').Config} */
export default {
    // The project's preset (strict values, no hex, no !important): edit it freely, it is the project's.
    extends: ['./src/components/ui/lint/stylelint-preset.mjs'],
    // Which custom properties exist: the tokens the components read (tokens.css) (`no-unknown-custom-properties`).
    referenceFiles: ['src/styles/tokens.css'],
    overrides: [{ files: ['**/*.vue', '**/*.astro'], customSyntax: 'postcss-html' }],
};
