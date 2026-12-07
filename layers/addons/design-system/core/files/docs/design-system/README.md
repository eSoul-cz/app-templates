# Design system

This project takes the eSoul design system: pages are composed only from components, and the components read only tokens. The `design-system` addon of the eSoul app
templates (`.esoul/template.json` lists it) wired it in. The rules are in the project guidelines (`docs/project_guidelines/`: `tools.md` › Design system, `frontend.md`, `testing.md`); this file is the how-to.

- The kit is the private npm package `@esoul-cz/ui` (GitHub Packages): the components, the layout primitives, the CSS layer skeleton and the token contract, the polyfill loader and the lint presets.
  Its public entry points are `@esoul-cz/ui/vue/<Name>` (one component with its CSS and types; the barrel `@esoul-cz/ui/vue` is not imported by projects), `@esoul-cz/ui/astro/<Name>.astro`, `@esoul-cz/ui/css/layers.css`, `@esoul-cz/ui/css/contract.css`, `@esoul-cz/ui/polyfills`,
  `@esoul-cz/ui/stylelint`, `@esoul-cz/ui/eslint/vue`, `@esoul-cz/ui/eslint/astro` and `@esoul-cz/ui/stories/*`. Nothing else of it is imported.
- This project owns its tokens (`tokens.css`), its components (composites made of kit components, and components of its own, see [Components of the project](#components-of-the-project)) and the stories of those.

## What the addon gives a project

The template of a new project has this addon as its default: `.esoul/template.json` lists it, and nothing else styles the application (no Tailwind, no shadcn-vue). A project that began on the earlier
Tailwind baseline has the addon `tailwind-shadcn` instead; the two exclude each other, and [Migration](#migration-from-tailwind-shadcn) moves a project from one to the other.

| What | Laravel (Inertia, Vue) | LSR | Astro |
| --- | --- | --- | --- |
| Token file | `resources/css/tokens.css` | `assets/css/tokens.css` | `src/styles/tokens.css` |
| CSS entry | `resources/css/app.css` | `assets/css/app.css` | `src/styles/global.css` |
| Design-system entry | `@/design-system` (`resources/js/design-system/index.ts`) | `@/design-system` (`assets/js/design-system/index.ts`) | `src/components/ui/index.ts` (and `vue.ts` for Vue islands) |
| Project components | `resources/js/design-system/` | `assets/js/design-system/` | `src/components/ui/` |
| Stories | beside each composite (`*.stories.ts`) | the same | the same |

What it adds:

- the dependency `@esoul-cz/ui` (`~0.1.0`: below 1.0 a minor version may break, so the range stays in one minor) and, as dev dependencies, Storybook, `stylelint` and `postcss-html` (stylelint reads `<style>` blocks of `.vue` and `.astro` files with it); the Astro variants also get `@astrojs/vue` and `vue`, because the kit's Vue components (the form fields) render as islands (`astro-static` registers the integration in `astro.config.mjs`);
- the scripts `stylelint`, `storybook` and `storybook:build`;
- `.storybook/` (`main.ts`, `preview.ts`; the Laravel and LSR variants also have `vite.config.ts`, a Vite config of its own for Storybook), which loads the stories of the project and the kit's (`@esoul-cz/ui/stories`);
- `stylelint.config.mjs` (the kit's preset; the kit's `contract.css` and the project's `tokens.css` are its reference files, so a `var(--x)` without a definition is an error);
- the CSS entry (the kit's layers, the contract, then `tokens.css`; nothing else, see [CSS](#css)) and the token file with the contract's neutral values: **placeholders until the design is read**;
- the sample files, composed only from kit components, layout primitives and semantic elements: the Welcome page and `AppLayout` (the Inertia variants without the sign-in), the sign-in pages, layouts and account menu of `laravel-inertia`, the Home page of LSR, the layout, the 404 page and the home page of the Astro sites and the header, blocks, mobile menu and page of the CMS frontend. A small composite, `AppSkipLink`, is the one place with a `<style>` block;
- the kit's ESLint preset in `eslint.config.js` (the slots `eslint-imports` and `eslint-configs`);
- the registry line in `.npmrc`, `minimumReleaseAgeExclude: ['@esoul-cz/*']` in `pnpm-workspace.yaml` (the kit's releases install at once; every other package still waits a day), `storybook-static/` in `.gitignore` and the guideline layer `package/design-system` in `esoul-guidelines.json` (run `esoul-guidelines sync`).

A Filament panel is a separate UI with its own Tailwind build of its theme (`resources/css/filament/*/theme.css`): in `laravel-inertia-filament` the Vite config loads the Tailwind plugin only for it, and the application's CSS stays the kit's.

## Components of the project

A project may define any component the design needs, up to a fully interactive one with its own keyboard control, focus management and ARIA. The order of choice is the guideline's (`frontend.md` › Design system; the rules for an interactive component are in `frontend.md` › Project interactive components):
a native element first, then kit components composed (a composite), and only when neither fits a component of its own that follows the WAI-ARIA Authoring Practices pattern of its widget: the keyboard map, focus management and its return,
roles, states and properties, the accessible name, a visible focus, disabled and invalid states, reduced motion and no state told by colour alone. `reka-ui` stays private to the kit: a project component does not import it
(`esoul-ui/no-kit-internals` fails the lint); what a widget needs and the kit lacks becomes a component or a variant in the kit.

Variants are as in the kit: the class names the component (`.app-button`), and `data-*` attributes name its variants and states (`data-variant="primary"`, `data-state="open"`).

**Tests** (`testing.md` › Design-system tests). The kit's own suite tests the kit's widgets, so a project writes no keyboard or axe test for a component that only composes kit components or native elements.
A project component with its own interactive behaviour gets a Playwright keyboard test of its APG pattern and an axe scan, like any code that does something. These tests run **locally, never in CI**: run them before the pull request is opened
and write the result into the PR notes. Stories are the catalogue, not tests, and the 390 and 1440 px screenshots of [Review material](#review-material) are a local step and material for the review, not tests.

## CSS

Two kinds of CSS, loaded in different ways:

- **The global entry** (the table above has its path) holds what every page needs, in this order: the kit's `layers.css` (the layer order `@layer reset, tokens, base, layout, components, utilities;`, then the reset, the base styles, the layout primitives and the utilities),
  the kit's `contract.css`, then this project's `tokens.css`. The first `@layer` statement fixes the order for every chunk that comes after it, so the entry is loaded before any component CSS. Nothing else belongs in it except what the design needs (fonts).
- **Component CSS** is not in the entry. The kit ships each component's CSS beside the component and the component imports it, so the bundler (Vite in Laravel and LSR, Astro per page) loads a component's CSS only on the pages where the component is used; Inertia's lazy pages load it with the page.
  A composite's `<style>` block is split by the bundler the same way. Import nothing of it yourself, and write no `@import` of a component's CSS into the entry. Markup written by hand with a kit class (`class="app-button"`) without the component gets no style: use the component.
  Every kit stylesheet also imports the layer order itself, so the order holds whichever chunk the bundler loads first. In Astro a page with a Vue island loads only the CSS of the kit components the island uses, because the design-system entry re-exports each kit Vue component from its own entry (`@esoul-cz/ui/vue/<Name>`), not from the barrel.

A section with its own page shell (an area with a login-only or admin layout) **may** have an entry of its own. It starts with the same three imports, so the layer order and the tokens are the same, then adds only what the section needs:

```css
/* resources/css/auth.css */
@import '@esoul-cz/ui/css/layers.css';
@import '@esoul-cz/ui/css/contract.css';
@import './tokens.css';
```

Laravel with Inertia: a second Vite entry and a root view of its own, used for the section's pages (`Inertia::setRootView('auth')` in the section's middleware). A visitor of the sign-in then loads `auth.css` and only the CSS of the components the sign-in uses:

```ts
// resources/js/auth.ts: the same createInertiaApp(...) as app.ts, with this import instead of '../css/app.css'
import '../css/auth.css';
```

```ts
// vite.config.ts
laravel({ input: ['resources/js/app.ts', 'resources/js/auth.ts', ...filamentThemes], refresh: true }),
```

```blade
{{-- resources/views/auth.blade.php: the view of app.blade.php with this line --}}
@vite(['resources/js/auth.ts', "resources/js/pages/{$page['component']}.vue"])
```

Astro: the layout of the section imports the section's entry instead of `global.css`, so the pages that use that layout load the section's entry and no other:

```astro
---
// src/layouts/AuthLayout.astro (the layout of the section, instead of BaseLayout.astro's import of global.css)
import '../styles/auth.css';
---
```

Rules for a section entry: it never reorders or redeclares the layers; it imports the project's one `tokens.css` (a section does not fork the tokens; a different look is a theme inside `tokens.css`); and Storybook loads the global entry (`.storybook/preview.ts`).
Add a section entry only when the section's pages load measurably less with it; a project with one page shell needs only the global entry.

## Token

The kit is private, so `pnpm install` needs a read token for GitHub Packages. The project `.npmrc` holds only the registry line, `@esoul-cz:registry=https://npm.pkg.github.com`,
because **pnpm 12 ignores credentials with environment variables in a project `.npmrc`** (an attacker's repository could otherwise send your token elsewhere;
[pnpm.io/npmrc](https://pnpm.io/npmrc#environment-variables-in-auth-settings)). The token lives at user level:

1. Create a classic personal access token with the scope `read:packages` (GitHub › Settings › Developer settings), and authorise it for the `eSoul-cz` organisation (SSO).
2. Put it in `~/.npmrc`, either as the value or as a reference to a variable you export in your shell profile:

   ```ini
   //npm.pkg.github.com/:_authToken=${NODE_AUTH_TOKEN}
   ```

   or store it in pnpm's own auth file, once: `pnpm config set //npm.pkg.github.com/:_authToken "$NODE_AUTH_TOKEN"`.
3. Check it: `pnpm view @esoul-cz/ui version`. A `404` means pnpm sent no valid token.

The token never goes into the repository, `.env.example` or a Docker image layer.

**CI and images.** The Jenkins Node stages need the token as user-level pnpm configuration (slice J1 of the design-system plan in `esoul-infrastructure`; until it is done a stage cannot install the kit).
The production images take it as the optional BuildKit secret `npmrc`, a user-level `.npmrc` file mounted for the `pnpm install` command only (`docker/production/Dockerfile` of the Laravel variants,
`docker/Dockerfile` of LSR):

```bash
printf '//npm.pkg.github.com/:_authToken=%s\n' "$NODE_AUTH_TOKEN" > "$npmrc_file"
docker build --secret id=npmrc,src="$npmrc_file" -f docker/production/Dockerfile .
```

Without the secret the mount is skipped and the install runs as before. The dev container of the LSR variant runs `pnpm install` in `docker/startDev.sh`: install once on the host, or give the container the same
user-level file (for example a read-only bind mount of `~/.npmrc`).

## Migration from tailwind-shadcn

A project that has the addon `tailwind-shadcn` (the earlier baseline: Tailwind 4, shadcn-vue, `components.json`, `cn()`) moves to the kit in one branch, with the person who reviews it, or lets the `esoul-design-system` skill
carry it out. **`addon:apply design-system` refuses a project that records `tailwind-shadcn`**, so the order is: migrate, take `tailwind-shadcn` out of the record, then apply.
The sources to copy from are the layers `layers/addons/design-system/*` of `eSoul-cz/app-templates` (the sample, sign-in and layout files written on the kit).

1. **Token.** Set the read token (above). A Laravel project created before the addon also needs `esbuild: true` under `allowBuilds` in `pnpm-workspace.yaml` (Storybook bundles with it), or the install stops with `ERR_PNPM_IGNORED_BUILDS`.
   An Astro project needs `astro` 7.4.9 or later (7.3.9 or later on the 7.3 line) for the Vue integration: with an older one `pnpm run build` fails on `virtual:astro:app-entrypoint/@astrojs/vue`; `pnpm update astro` fixes it.
2. **Remove what the kit replaces.** The lines of `tailwind-shadcn` are wrapped in `@esoul-addon tailwind-shadcn` markers; delete each block with its markers, and the slot line after it can stay.
   - Packages: `tailwindcss`, `@tailwindcss/vite`, `tw-animate-css`, `tailwind-merge`, `clsx`, `class-variance-authority`, `prettier-plugin-tailwindcss`, `shadcn-vue`, `@lucide/vue` and `reka-ui` (it stays private inside the kit; no project imports it). Keep `tailwindcss` and `@tailwindcss/vite` in a project with a Filament panel: its theme build needs them.
   - `components.json`, the `cn()` helper (`utils/classes.ts` and its test), the generated primitives `design-system/ui/` and the lines that mention them: the markers block in `.prettierignore` (the line `design-system/ui/*`), `eslint.config.js` (the `ignores` entry and the `no-restricted-imports` blocks about `@/design-system/ui` and about the design system's imports) and `.prettierrc` (`tailwindStylesheet`, `tailwindFunctions` and the plugin).
   - The Tailwind Vite plugin: the blocks in `vite.config.ts` (in Astro the `vite.plugins` of `astro.config.mjs`); in LSR the `tailwind.css` blocks of `templates/@layout.latte` and of the `entry` list of `vite.config.ts`, and the `@tailwindcss/oxide` and shadcn-vue advisory entries of `pnpm-workspace.yaml`.
   - Utility classes in templates (`class="flex gap-4 ..."`), `@apply` and `@theme`: replace them with kit components, the layout primitives (`AppStack`, `AppCluster`, `AppGrid`, `AppSidebar`, `AppCenter`) and tokens. A page or layout has no `<style>` and no one-off CSS;
     what the kit cannot do becomes a variant or slot in the kit, or a project composite.
3. **Rewrite the CSS entry** (the table above has its path) to the kit's layers, the contract, then the project's tokens. Nothing else is imported there except what the design needs (fonts):

   ```css
   @import '@esoul-cz/ui/css/layers.css';
   @import '@esoul-cz/ui/css/contract.css';
   @import './tokens.css';
   ```

   In **LSR** the entry changes its name from `assets/css/tailwind.css` to `assets/css/app.css`: rename it and point `templates/@layout.latte` (`{asset 'assets/css/app.css'}`), the `entry` list of `vite.config.ts` and `.storybook/preview.ts` at it.
4. **Rewrite the design-system entry** so it re-exports the kit's Vue components, each from its own entry, and the project's composites: `export { AppDialog } from '@esoul-cz/ui/vue/AppDialog';` for each kit component the project uses (the types come from the same entry: `export type { Space } from '@esoul-cz/ui/vue/AppStack';`, `export type { AppMenuItem } from '@esoul-cz/ui/vue/AppMenu';`), then `export { default as X } from './X.vue';` for each composite. Not the barrel `@esoul-cz/ui/vue`: it would pull the CSS of every kit component into a page that uses one (Astro: `src/components/ui/index.ts` re-exports the kit's Astro components and the composites; Vue islands take the kit's Vue
   components from `src/components/ui/vue.ts`, which re-exports them from the per-component entries too).
5. **ESLint.** Leave the kit's preset to step 8: `addon:apply` inserts it through the slots `eslint-imports` and `eslint-configs` (a project made before the slots exists adds the slot lines first; the changelog entry of the template names them). From then on `pnpm run eslint` enforces the kit's own rules,
   `esoul-ui/no-kit-internals` (no `reka-ui`, no package the kit builds on, no kit-internal path), `esoul-ui/no-inline-style`, `esoul-ui/no-style-block` and `esoul-ui/no-style-binding` (the last two outside `design-system/` and `components/ui/`).
   They are the kit's own rules, not `no-restricted-imports`, so the old `no-restricted-imports` blocks of the Tailwind setup (removed in step 2) have nothing to merge into; a block the project wrote for another purpose stays as it is.
6. **Rewrite the pages, layouts and components** on the kit: copy the files of the addon's layers as the starting point and carry your own changes over. Pages import UI from `@/design-system` only.
7. **Tokens and components from the design.** Read the Pencil design (through the Pencil MCP), then rewrite `tokens.css` and record the tokens in `tokens.md` and the components in `components.md`. The `esoul-design-system` skill does both. A person reviews it.
8. **The record.** In `.esoul/template.json` remove the entry `tailwind-shadcn` from `addons`, in `esoul-guidelines.json` replace `package/tailwind-shadcn` with `package/design-system`, then run `bin/templates addon:apply design-system <project>` from an `app-templates` checkout
   (it adds the dependency, Storybook, stylelint, the token file and what else is missing, and records the addon). The project no longer needs the `shadcn-vue` skill; remove it from `skills-lock.json` and the agent skill directories.
9. **Check.** `pnpm run stylelint`, `pnpm run eslint`, `pnpm run format:check`, the type check (`tsc`, or `check` in Astro), `pnpm test`, `pnpm run build`, and `pnpm run storybook` to see every component with the project's tokens.

## Scripts

| Script | What it does |
| --- | --- |
| `pnpm run stylelint` | the kit's stylelint preset over the CSS, `<style>` blocks of `.vue` (and `.astro`) files: strict values, no hex, no `!important`, no unknown custom properties |
| `pnpm run storybook` | the catalogue at <http://localhost:6006>: the project's stories and the kit's, with the project's tokens |
| `pnpm run storybook:build` | the static catalogue in `storybook-static/` (ignored by Git, Prettier, ESLint and the type check) |

## Review material

- Screenshots for the review against the design, at 390 and 1440 px: `assets/design-review/<YYYY-MM-DD>/` (`assets/` is Git LFS).
- Exports of the Pencil design: `docs/design_pencil/exports/`.
- A visual deviation from the design is written to `tokens.md` or `components.md` ("Deviations") with the client's approval; a one-line code deviation is a lint disable with a description.
