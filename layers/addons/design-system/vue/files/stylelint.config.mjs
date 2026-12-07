// @ts-check

/** @type {import('stylelint').Config} */
export default {
    // The project's preset (strict values, no hex, no !important): edit it freely, it is the project's.
    extends: ['./resources/js/design-system/lint/stylelint-preset.mjs'],
    // Which custom properties exist: the contract and the project's tokens (`no-unknown-custom-properties`).
    referenceFiles: ['resources/css/design-system/contract.css', 'resources/css/tokens.css'],
    // A Filament panel theme is a separate Tailwind build; it is not part of the design system.
    ignoreFiles: ['resources/css/filament/**'],
    overrides: [{ files: ['**/*.vue'], customSyntax: 'postcss-html' }],
};
