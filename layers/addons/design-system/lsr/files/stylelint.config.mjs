// @ts-check

/** @type {import('stylelint').Config} */
export default {
    // The project's preset (strict values, no hex, no !important): edit it freely, it is the project's.
    extends: ['./assets/js/design-system/lint/stylelint-preset.mjs'],
    // Which custom properties exist: the contract and the project's tokens (`no-unknown-custom-properties`).
    referenceFiles: ['assets/css/design-system/contract.css', 'assets/css/tokens.css'],
    overrides: [{ files: ['**/*.vue'], customSyntax: 'postcss-html' }],
};
