// The Vue components are linted with the Vue parser (and TypeScript for <script lang="ts">), also where the project has no eslint-plugin-vue.
{
    files: ['**/*.vue'],
    languageOptions: { parser: vueParser, parserOptions: { parser: tseslint.parser } },
    // The type check knows the browser globals; no-undef does not, in a script of a .vue file.
    rules: { 'no-undef': 'off' },
},
// The design system's rules (rule prefix design-system/, the project's own): no inline styles, no <style> or :style outside the design system, no engine or component-file imports.
designSystem,
// The static Storybook build is output, not source.
{ ignores: ['storybook-static'] },
