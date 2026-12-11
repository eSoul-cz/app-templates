# Changelog

Every change to the template source (`layers/`, `variants/`, the builder) is recorded here, **newest first**, one entry per change. An
entry names the **affected variants and layers** and carries **migration notes** for projects created earlier.

New entries are written under `## Unreleased` as `### YYYY-MM-DD: short title`. The date is stamped when the change is merged (a commit
made directly to `main`: the commit date); a PR adds its entry with the date of the day and the merge corrects it when it differs. The
template has no releases, so the section only grows; a release would turn it into the version heading. Entries below it, from before
the section existed, are `## YYYY-MM-DD: short title`.

There are no version tags: the `main` HEAD of each variant repository is the latest template, and a project records the app-templates
source commit it was built from in `.esoul/template.json` (`{"variant": ..., "commit": ...}`). The update skill reads the entries newer
than that commit (see the README, "Updating existing projects").

Entry format:

```markdown
### YYYY-MM-DD: short title

Affects: <variants> / <layers>

What changed, in one or two sentences.

Migration: what an existing project must do (or "none").
```

## Unreleased

### 2026-12-11: Render guidelines 0.10.0

Affects: `laravel-inertia`, `laravel-inertia-filament`, `laravel-filament`, `laravel-cms`, `laravel-lunar`, `lsr-inertia`, `astro-cms`, addon `design-system` / layers `laravel/base`, `lsr/base`, `astro-cms/root`, `addons/design-system/core`

`esoul-cz/guidelines` is required at `^0.10` (it was `^0.9`) by the three layers that ship a framework `composer.json` and by the builder, and the repository's own `esoul-guidelines.lock` is rendered with it. 0.10.0 adds the guideline layer `package/design-system`, which the `design-system` addon selects (the variants themselves keep the same layers), so the version is required before taking that addon.

Migration: raise `esoul-cz/guidelines` to `^0.10` and run `composer update esoul-cz/guidelines -W` (it re-renders `docs/project_guidelines/` through `esoul-guidelines sync`). Required before `addon:apply design-system`; Astro frontends without a Composer dependency use the 0.10 PHAR or Docker image.

### 2026-12-09: Storybook of the Astro variants keeps story markup and loads the fonts; one a11y test per story; an override of another component has one class more

Affects: addon `design-system` (variants `astro-static`, `astro-cms-frontend`; the a11y parts also `laravel-inertia`, `laravel-inertia-filament`, `laravel-lunar`, `lsr-inertia`) / layers `astro/static` (`src/config/fonts.mjs`, `src/config/fonts.d.mts`, `astro.config.mjs`), `astro/cms-client` (`astro.config.mjs`), `addons/design-system/astro` (`.storybook/main.ts`, `.storybook/preview.ts`, `ui/storyLayouts.ts`, `ui/AppCard/AppCard.astro.stories.ts`, `playwright.a11y.config.ts`), `addons/design-system/ui-vue` (`a11y-harness.ts`, `stories.a11y.spec.ts`, `AppCard/AppCard.vue.stories.ts`), `addons/design-system/vue` and `addons/design-system/lsr` (`playwright.a11y.config.ts`), `addons/design-system/core` (`docs/design-system/README.md`)

The framework `@storybook-astro/framework` passes the slots and decorator strings of a story through sanitize-html, whose defaults drop `data-*`, `button`, `section` and `svg`: `main.ts` now widens `framework.options.sanitization.sanitizeHtml` (`allowedTags` replaces the framework's list and the `'*'` key of `allowedAttributes` replaces its own, so both repeat the framework's entries; `data-*` and `aria-*` on every element, no `style`). The font list moves from `astro.config.mjs` to `src/config/fonts.mjs`, plain data that `astro.config.mjs` gives to the Fonts API with `fontProviders.local()` and `preview.ts` turns into the same `@font-face` rules, because the framework cannot read a local provider: the stories used a fallback font until now. `ui/storyLayouts.ts` has `inColumns('1 2 3')`, which shows an Astro story as a cell of an `app-grid` (the AppCard stories use it, the Vue one has the same decorator). The a11y suite has one test per story, read from `storybook-static/index.json`; `openStory` waits for the story element and for the framework's "Rendering story..." line to go, and the Playwright config has a 90 s test timeout. The README says that a rule of a component that overrides another component's class has one class more than the rule it overrides (production CSS order is not stable, and the scoped attributes that gave that weight are gone).

Migration: (1) Astro variants: move the `fonts` list of `astro.config.mjs` into `src/config/fonts.mjs` (an exported `fonts` array of `{ name, cssVariable, fallbacks, options: { variants } }` without the `provider`) with `src/config/fonts.d.mts` from the template, and write `fonts: fonts.map((font) => ({ ...font, provider: fontProviders.local() }))` in the config; copy `.storybook/main.ts` and `.storybook/preview.ts` (a project that edited them merges the `sanitizeHtml` list and the font block), and add `ui/storyLayouts.ts` and the decorator of `AppCard.astro.stories.ts`. (2) All variants: replace `ui/a11y-harness.ts` and `ui/stories.a11y.spec.ts` with the template's, add `timeout: 90_000` to `playwright.a11y.config.ts`, and add the decorator of `AppCard.vue.stories.ts`. (3) Where an own component's CSS overrides a class of another component with the same specificity, add one class (the root class of the own component) to the selector.

### 2026-12-09: Stories of a project's own components are optional

Affects: addon `design-system` (variants `laravel-inertia`, `laravel-inertia-filament`, `laravel-lunar`, `lsr-inertia`, `astro-static`, `astro-cms-frontend`) / layer `addons/design-system/core` (`docs/design-system/README.md`, `components.md`)

An own component is a folder with `<Name>.astro` and/or `<Name>.vue` and `<Name>.css`; its stories are optional, decided once with the user and recorded in `components.md` ("Stories of own components"). The template's components keep their stories. An own interactive widget keeps its `<Name>.a11y.spec.ts`, which opens stories of the built Storybook, so it has the stories the spec uses.

Migration: add the section "Stories of own components" of the template's `components.md` to the project's, with the answer of the user (`yes` or `no`); nothing else changes, existing stories stay.

### 2026-12-09: One folder per component, and each component's CSS in its own file scoped by its class name

Affects: addon `design-system` (variants `laravel-inertia`, `laravel-inertia-filament`, `laravel-lunar`, `lsr-inertia`, `astro-static`, `astro-cms-frontend`) / layers `addons/design-system/ui-vue` (`into` of `astro-static` and `astro-cms-frontend` is `src/components/ui`; the stories are `<Name>.vue.stories.ts`; `Layout/Layout.vue.stories.ts`; `AppTextField` (the class `app-field` is `app-text-field`); `scrollLock.ts` moved here from `polyfills`; `AppDialog` imports `../scrollLock`), `addons/design-system/astro` (`ui/<Name>/<Name>.astro.stories.ts`, `ui/Layout/Layout.astro.stories.ts`, `AppSkipLink.css`, `AppResponsiveNav.css`, `ui/vue.ts`, the imports of `AppAlert`, `AppButton`, `AppCard`, `AppLink`), `addons/design-system/vue` and `addons/design-system/lsr` (`AppSkipLink.css`, `AppSkipLink.vue.stories.ts`), `addons/design-system/polyfills` (`scrollLock.ts` moved out), `addons/design-system/lint` (`design-system/no-style-block` is an error inside the design system, the new stylelint rule `design-system/component-scope` in `stylelint-plugin.mjs`, `stylelint-preset.mjs`, `eslint-config.mjs`, `eslint-plugin.mjs`, their tests), `addons/design-system/core` (`postcss-selector-parser` in `package.json`, `docs/design-system/README.md`, `components.md`)

Everything of a design-system component is in `ui/<Name>/`: in the Astro variants the Vue components are no longer in `ui/vue/<Name>/` but next to the Astro form (`ui/<Name>/<Name>.astro` and `ui/<Name>/<Name>.vue` import the one `<Name>.css`); `ui/index.ts` (Astro) and `ui/vue.ts` (Vue islands) keep their roles. The stories are named after the component file, `<Name>.astro.stories.ts` and `<Name>.vue.stories.ts` (titles stay `Astro/<Name>` and `Components/<Name>`), and the `Layout` stories are in one folder. No component has a `<style>` block any more: `AppSkipLink` (Astro, Laravel, LSR) and `AppResponsiveNav` have `<Name>.css`, written as `AppButton.css`: the layer statement, everything in `@layer components { ... }`, every selector rooted at the component's class `.app-<kebab-name>` (its `__parts`, states as `data-*` and ARIA attributes), no `:global()`. The ESLint rule `design-system/no-style-block` is now an error inside the design system (`design-system/`, `components/ui/`) and still a warning outside it. The stylelint rule `design-system/component-scope` checks every `ui/<Name>/<Name>.css` (each selector contains the file's class, no `:global()`, keyframes are named after the component; `@keyframes`, `@font-face` and `@property` are left alone). The page-level CSS split is unchanged: a page without `AppCard` has no `.app-card` rule. `AppTextField` now has the class `app-text-field` (it was `app-field`), because the CSS of a component is rooted at its own name.

Migration: (1) Astro variants: move `src/components/ui/vue/<Name>/*` into `src/components/ui/<Name>/` (merge with the folder of the Astro form; for a Vue component of the project's own that is not in the template the folder is its own), move `ui/vue/a11y-harness.ts` and `ui/vue/stories.a11y.spec.ts` to `ui/` (`ui/vue/scrollLock.ts` is the same file as `ui/scrollLock.ts`), delete `ui/vue/`, and change the imports of the old paths: `../vue/AppButton/AppButton.css` becomes `./AppButton.css` (or `../AppButton/AppButton.css` from another component), `./vue/AppButton/AppButton.vue` in `ui/vue.ts` becomes `./AppButton/AppButton.vue`, and `../../scrollLock` in `AppDialog.vue` becomes `../scrollLock`. Laravel and LSR: move `design-system/scrollLock.ts` to `design-system/ui/scrollLock.ts` and change the import in `AppDialog.vue` to `../scrollLock` (a project that imports `scrollLock` itself changes that import too). (2) Rename the stories: `<Name>.stories.ts` to `<Name>.astro.stories.ts` for an Astro component and to `<Name>.vue.stories.ts` for a Vue one (`Layout/Layout.stories.ts` of each form likewise); Storybook finds them by the same `*.stories.ts` glob. (3) Move each own component's `<style>` block into `<Name>.css` next to it, as `AppButton.css`: the layer statement of `layers.css` on top, the rules in `@layer components { ... }`, every selector rooted at the component's class, drop `:global()` and `scoped`, and import it (`import './<Name>.css';` in the Astro frontmatter or the Vue `<script setup>`); `AppSkipLink.css` and `AppResponsiveNav.css` come from the template. A component whose root class is not its name gets the class renamed to `.app-<kebab-name>` in the markup too (`app-field` of `AppTextField` is `app-text-field`; rename it in the project's own CSS and tests that use it). (4) Copy `lint/stylelint-plugin.mjs` into `design-system/lint/` (`src/components/ui/lint/` in Astro), the new `stylelint-preset.mjs`, `eslint-config.mjs` and `eslint-plugin.mjs` over the project's (a project that edited them merges the `files: ['**/ui/*/*.css']` override of the preset, the `design-system/no-style-block` entry of `templates-inside` and the `inside` option of the rule), add `postcss-selector-parser` to `devDependencies` and run `pnpm install`. (5) Run `pnpm run stylelint`, `pnpm run eslint`, `pnpm run format:check` and `pnpm run storybook:build`.

### 2026-12-08: Each layout class sets its own default gap, so a nested primitive does not take the gap of the one around it

Affects: addon `design-system` (variants `laravel-inertia`, `laravel-inertia-filament`, `laravel-lunar`, `lsr-inertia`, `astro-static`, `astro-cms-frontend`) / layers `addons/design-system/css` (`design-system/layout.css`), `addons/design-system/ui-vue` (`Layout/Layout.stories.ts`), `addons/design-system/astro` (`ui/Layout/Layout.stories.ts`)

`--_gap` is a custom property and custom properties are inherited, so an `app-stack`, `app-cluster`, `app-grid` or `app-sidebar` without `data-gap` inside an element with `data-gap` took the gap of that element instead of its own default. Each class now sets its default on itself (`--_gap` is `m`, and `s` for a cluster) before the `data-gap` rules, and `app-grid[data-columns]` sets its own `--_columns`, so the options of a primitive never reach the ones nested in it. A `NestedStacks` story in the `Layout` stories shows a default stack and a default cluster inside a stack with `data-gap="xl"`.

Migration: copy `layout.css` from the template (`css/files/layout.css`) over the project's `design-system/layout.css`, and add the `NestedStacks` story to the `Layout` stories if the project has them; a project that changed `layout.css` merges the new default rules at the top of the file.

### 2026-12-08: Pages write their own HTML: the layout primitives are classes, `app-grid` gets `data-columns`, the utilities are an open list

Affects: addon `design-system` (variants `laravel-inertia`, `laravel-inertia-filament`, `laravel-lunar`, `lsr-inertia`, `astro-static`, `astro-cms-frontend`) / layers `addons/design-system/css` (`design-system/layout.css`, `design-system/utilities.css`), `addons/design-system/ui-vue` (`AppStack`, `AppCluster`, `AppGrid`, `AppCenter`, `AppSidebar` and `types.ts` removed; `Layout/Layout.stories.ts`, the stories of `AppAlert`, `AppButton`, `AppCard`, `AppDialog`, `AppLink`), `addons/design-system/astro` (the five Astro components removed; `ui/index.ts`, `ui/vue.ts`, `ui/Layout/Layout.stories.ts`, new `ui/Layout/LayoutExample.astro`, `ui/lint/lint-astro.test.ts`), `addons/design-system/vue` and `addons/design-system/lsr` (`design-system/index.ts`; `layouts/AppLayout.vue`, `pages/Home.vue`), `addons/design-system/vue-auth` (the sign-in layouts and pages), `addons/design-system/astro-static` (`pages/index.astro`, `pages/404.astro`), `addons/design-system/astro-cms` (`Header.astro`, `Blocks.astro`, `MobileMenu.vue`, `NotFound.astro`, `SiteFrame.astro`, `pages/[...slug].astro`), `addons/design-system/lint` (`lint/eslint-config.mjs`, `lint/eslint-plugin.mjs`, `lint/lint.test.ts`), `addons/design-system/core` (`docs/design-system/README.md`, `docs/design-system/components.md`)

A page, a layout and an application component are no longer bound to the component model: each writes its own HTML and uses the classes of the design system, the layout primitives and the utilities. The layout primitives `app-stack`, `app-cluster`, `app-grid`, `app-sidebar` and `app-center` were already classes of `layout.css`; the components `AppStack`, `AppCluster`, `AppGrid`, `AppCenter` and `AppSidebar` (Astro and Vue) are removed, and the template's own files use the classes. `app-grid` gains `data-columns` for fixed responsive columns: `data-columns="1 2 3"` is one column, two from the medium breakpoint (48rem) and three from the large one (64rem), one to three numbers from 1 to 6, a missing number keeping the one before it (`"2 4"` is two columns, four from medium up); without it the grid still fits as many columns as the minimum width allows. A `data-*` attribute styles a variant or a state of a component or a layout primitive; styling that applies to any element is a utility class, and `utilities.css` is now an open list the project owns (it no longer says components only). The `Layout` story lists the classes in both stacks. `design-system/no-style-block` reports a `<style>` block outside the design system as a warning instead of an error (the other rules stay errors), because a rule of its own in a page is discouraged, not forbidden. The unused type `Space` and `ui/types.ts` go with the components. The docs and the component map say when something becomes a component: when it has behaviour or CSS of its own, or when pages reuse the same structure for different content.

Migration: replace each component by the element with the class, and each prop by a `data-*` attribute of the same value; leave out an attribute that carries the default (`data-gap="m"` on a stack or a grid, `data-gap="s"` on a cluster). `as="ul"` and the like become the element itself. `<AppStack gap="l" align="start">` becomes `<div class="app-stack" data-gap="l" data-align="start">` (`gap`: `data-gap`, `align`: `data-align`). `<AppCluster as="ul" gap="m" align="start" justify="between">` becomes `<ul class="app-cluster" data-gap="m" data-align="start" data-justify="between">`. `<AppGrid gap="l" min="m" fill="fit">` becomes `<div class="app-grid" data-gap="l" data-min="m" data-fill="fit">`, and a fixed number of columns is `data-columns="1 2 3"` instead. `<AppCenter as="main" width="narrow" text="center">` becomes `<main class="app-center" data-width="narrow" data-text="center">`. `<AppSidebar gap="l" side="end">` with its `sidebar` slot becomes `<div class="app-sidebar" data-gap="l">` with `<div class="app-sidebar__content">` and `<div class="app-sidebar__side">` inside, the side column first for `side="start"` and last for `side="end"`. Further attributes (`id`, `class`, `lang`, `tabindex`, `aria-*`) go on that element as they were; a bound prop is `:data-gap="..."` in Vue. Drop the removed names from the imports of `@/design-system` (or `../components/ui`, `./ui/vue`) and delete the files: Laravel and LSR `design-system/ui/AppStack/`, `AppCluster/`, `AppGrid/`, `AppCenter/`, `AppSidebar/` and `design-system/ui/types.ts`; Astro `src/components/ui/AppStack/`, `AppCluster/`, `AppGrid/`, `AppCenter/`, `AppSidebar/` (Astro) and `src/components/ui/vue/AppStack/` and the other four (the islands); delete their `export` lines in `design-system/index.ts` (`export type { Space } from './ui/types';` too), `src/components/ui/index.ts` and `src/components/ui/vue.ts`, and replace the uses in your own stories (a `h(AppStack, ...)` becomes `h('div', { class: 'app-stack', ... }, [...])`). Copy the new `layout.css` (the `data-columns` rules) and the header of `utilities.css`, the changed `lint/eslint-config.mjs` and `lint/eslint-plugin.mjs` (`no-style-block` is `'warn'`) with `lint/lint.test.ts` (and `ui/lint/lint-astro.test.ts` in Astro), and replace the `Layout` stories with the template's (Astro also takes `ui/Layout/LayoutExample.astro`). A project that has a `<style>` block in a page now sees a warning for it instead of an error; move the rule into a component, a layout class or a utility, or leave the warning.

### 2026-12-08: The scroll lock of a modal dialog is an attribute, and the stylelint preset refuses a `:has()` anchored at the root

Affects: addon `design-system` (variants `laravel-inertia`, `laravel-inertia-filament`, `laravel-lunar`, `lsr-inertia`, `astro-static`, `astro-cms-frontend`) / layers `addons/design-system/css` (`design-system/base.css`), `addons/design-system/polyfills` (new `scrollLock.ts`), `addons/design-system/ui-vue` (`AppDialog/AppDialog.vue`, `AppDialog/AppDialog.a11y.spec.ts`), `addons/design-system/lint` (`lint/stylelint-preset.mjs`, `lint/lint.test.ts`), `addons/design-system/core` (`docs/design-system/README.md`)

`base.css` locked the scroll behind a modal dialog with `html:has(dialog:modal) { overflow: hidden; }`. The browser re-evaluates a `:has()` anchored at the root after every change of the DOM; in a measured Astro site two such selectors (this one and a `body:has(...)` of a banner) were over 90 % of the selector matching time and about 20 ms of the 130 ms Recalculate Style and Layout of a page. The rule is now `html[data-scroll-lock] { overflow: hidden; }`, and the attribute comes from script: `AppDialog` sets and clears it (new `scrollLock.ts` next to `polyfills.ts`: `syncScrollLock()` and `watchScrollLock()`). The stylelint preset gets `selector-disallowed-list` with a pattern that refuses a `:has()` on a compound selector of `html`, `body` or `:root` (also inside `:is()`, `:where()` and Astro's `:global()`), with its test in `lint.test.ts`.

Migration: replace the rule in `design-system/base.css` with the template's (`html[data-scroll-lock]`), copy `scrollLock.ts` next to `polyfills.ts`, and in `AppDialog.vue` add `import { syncScrollLock } from '../../scrollLock';`, `syncScrollLock();` after `observer.observe(...)` in `onMounted` and as the last statement of the observer callback, and `onUnmounted(syncScrollLock);` (also import `onUnmounted` from `vue`; copy the assertions of `AppDialog.a11y.spec.ts` if the project has the spec). A native `<dialog>` of the project that is not an `AppDialog` calls `watchScrollLock()` once, early, next to `loadPolyfills()`; without it that dialog no longer locks the scroll. Copy the `selector-disallowed-list` rule and its `ROOT_HAS` pattern into `stylelint-preset.mjs` and the test into `lint.test.ts`, then run stylelint: every `:has()` the preset now reports at the root (`body:has(.menu-open) .banner`, `:root:has(...)`) becomes an attribute of the root that the script sets (`html[data-menu-open] .banner`).

### 2026-12-08: The reset clears the button and the classed list

Affects: addon `design-system` (variants `laravel-inertia`, `laravel-inertia-filament`, `laravel-lunar`, `lsr-inertia`, `astro-static`, `astro-cms-frontend`) / layers `addons/design-system/css` (`design-system/reset.css`), `addons/design-system/core` (`docs/design-system/README.md`)

`design-system/reset.css` gets two rules: `button { padding: 0; border: 0; background: none; }` (the font and the colour were already inherited) and `:where(ul, ol)[class] { padding: 0; list-style: none; }`. A button and a list that a component styles are no longer reset again in each component. The list rule is keyed on the `class` attribute, not on `role='list'`: a list a component or a page gives a class is a layout (a grid, a menu, chips), a list without one is text (Markdown, CMS content, `AppProse`) and keeps its markers; `role='list'` would have to be repeated in markup, where it is redundant ARIA that linters flag. `:where()` keeps the specificity at one class, and the reset is the lowest layer, so a component's own rule always wins.

Migration: add the two rules to `design-system/reset.css` after the `input, button, textarea, select` rule (copy the template's, with its comments), and add the sentence on the reset to the "global entry" bullet of `docs/design-system/README.md`. Then remove the repeats from the project's components: `padding: 0`, `border: 0`, `background: none` or `background-color: transparent` in the rule of a `<button>`, `padding: 0` and `list-style: none` in the rule of a `<ul>` or `<ol>` that has a class. This is optional, the repeats are harmless. A list with a class that must show markers or an indent needs `list-style: revert` and its own padding in its rule; a `<button>` that relied on the browser's border or background needs them in its rule.

### 2026-12-08: An Astro page loads only the CSS of the components it renders

Affects: addon `design-system` (variants `astro-static`, `astro-cms-frontend`) / layers `addons/design-system/astro` (new `src/integrations/designSystem.mjs`, `designSystem.d.mts` and `designSystem.test.ts`; insert into the slot `astro-vite-plugins` of `astro.config.mjs`), `addons/design-system/astro-vue` and `addons/design-system/astro-cms` (the import in the slot `astro-imports`), `addons/design-system/core` (`docs/design-system/README.md`, "CSS")

Astro attaches the CSS of a page to every module the page reaches through its imports, and the barrel `src/components/ui/index.ts` reaches all components: with pages importing from the barrel, every page linked the CSS of the whole design system (one `PageLayout.*.css` with every `app-*` component). Marking the component files side-effect free, as the Vue variants do, does not help here, because Astro reads the import graph before the bundler drops anything. The Vite plugins of `designSystem()` fix it without deep imports (the sources keep the barrel). `design-system:barrel` rewrites `import { AppButton } from '@/components/ui'` in the compiled modules (build and dev) into an import of `AppButton.astro` itself, so a page reaches, and loads the CSS of, only the components it names; a name the barrel does not export stays in the original import. `design-system:layer-order` adds the layer statement of `src/styles/design-system/layers.css` to the CSS that opens a layer without stating it (the `<style>` blocks of the Astro components): the pages now link the stylesheets of the components in any sequence, and the order of the first `@layer` the browser meets wins, so without it a component's `@layer components` met before the global CSS ranked below the reset and the base. Astro inlines the small component stylesheets (under its 4 KB `assetsInlineLimit` default) into the page, so a page links one to three CSS files.

Migration: copy `src/integrations/designSystem.mjs` and `designSystem.d.mts` (and the test) of the template into the project, add `import { designSystem } from './src/integrations/designSystem.mjs';` after the last import of `astro.config.mjs` and `designSystem(),` to `vite.plugins`, and take the added sentences of "CSS" in `docs/design-system/README.md`. A project that sets `vite.build.assetsInlineLimit` to a number inlines fewer stylesheets and links more of them: make it a function that returns `undefined` for `.css` files (`(file, content) => (file.endsWith('.css') ? undefined : content.length < 1024)`). Run `pnpm run build` and check that the pages in `dist/` link only the CSS of their components (a page that does not render `AppCard` has no `.app-card`). A barrel line that is not `export { default as Name } from './Name/Name.astro';` or `export { a, b as c } from '...';` is not read: its names stay in the original import and work, but load their CSS on every page that imports them.

### 2026-12-08: The style attribute accepts a template literal of custom properties, and `.text-nowrap` joins the utilities

Affects: addon `design-system` (variants `laravel-inertia`, `laravel-inertia-filament`, `laravel-lunar`, `lsr-inertia`, `astro-static`, `astro-cms-frontend`) / layers `addons/design-system/lint` (`design-system/lint/eslint-plugin.mjs`), `addons/design-system/css` (`design-system/utilities.css`), `addons/design-system/astro` (`components/ui/lint/lint-astro.test.ts`), `addons/design-system/core` (`docs/design-system/README.md`)

Inside the design system, `design-system/no-inline-style` with `allowCustomProperties` also accepts an Astro template literal whose static parts name every declaration as a custom property: ``style={`--marquee-duration: ${n}s`}`` and ``style={`--a: ${x}; --b: 1`}`` pass; ``style={`color: ${x}`}`` and a name made by an expression (``style={`--${name}: 1`}``) are errors. The closed list of utilities in `utilities.css` gets `.text-nowrap { white-space: nowrap; }`, for a word with a hyphen that must not break; components use it, pages still do not.

Migration: copy `eslint-plugin.mjs` of the template's `design-system/lint/` into the project's, and add the rule `.text-nowrap { white-space: nowrap; }` to `design-system/utilities.css` (after `.text-balance`); a project that did not take the entry "A component of the design system may set custom properties in a style attribute" takes that one first.

### 2026-12-08: A component of the design system may set custom properties in a style attribute

Affects: addon `design-system` (variants `laravel-inertia`, `laravel-inertia-filament`, `laravel-lunar`, `lsr-inertia`, `astro-static`, `astro-cms-frontend`) / layer `addons/design-system/lint` (`design-system/lint/eslint-plugin.mjs`, `eslint-config.mjs`, `lint.test.ts`; Astro: `components/ui/lint/lint-astro.test.ts` of `addons/design-system/astro`; `docs/design-system/README.md` of `addons/design-system/core`)

Inside the design system (`**/design-system/**`, `**/components/ui/**`) the rule `design-system/no-inline-style` takes the option `allowCustomProperties`: a static `style` attribute that sets custom properties only (`style="--marquee-duration: 225s"`; in Astro also an object with `'--name'` keys) is allowed, for the per-instance value of a component. A real property (`style="color: red"`, `--x: 1; color: red`) is still an error there, and outside the design system every `style` attribute is still an error.

Migration: copy `eslint-plugin.mjs` and `eslint-config.mjs` of the template's `design-system/lint/` into the project's (the config's `design-system/templates` block now ignores the design-system folder, and the new block `design-system/templates-inside` sets the option there); the tests are optional.

### 2026-12-08: The design-system addon has one token file

Affects: addon `design-system` (variants `laravel-inertia`, `laravel-inertia-filament`, `laravel-lunar`, `lsr-inertia`, `astro-static`, `astro-cms-frontend`) / layers `addons/design-system/css`, `addons/design-system/vue`, `addons/design-system/lsr`, `addons/design-system/astro`, `addons/design-system/core`, `addons/design-system/lint`, `addons/design-system/ui-vue` (removed: `design-system/contract.css`; `tokens.css`, the CSS entry `app.css` or `global.css`, `stylelint.config.mjs`, `stylelint-preset.mjs`, `docs/design-system/README.md`, `docs/design-system/tokens.md`)

The kit has no separate token contract any more: it is a baseline the project edits in place, so keeping its defaults in one file and the project's values in another only duplicated them. `tokens.css` is the one token file. It holds a neutral value for every token the components read (the semantic and component tokens of the removed `design-system/contract.css`, and the primitives they reference: `--color-success-*` and `--color-warning-*` are new), and the project edits those values to its design, adds its own tokens and removes none that a component still reads. The CSS entry imports `design-system/layers.css`, then `tokens.css`; `referenceFiles` of stylelint lists `tokens.css` only; the stylelint preset allows literals in `tokens.css` only. `docs/design-system/tokens.md` lists every token of `tokens.css` with its value and design source; a token the design does not set keeps the neutral value and its row says "neutral, not in the design". The guideline detects the addon by `design-system/layers.css` (it was `contract.css`). A later kit change to a token arrives as an entry of this changelog, merged into `tokens.css` by hand.

Migration: copy every token of the project's `design-system/contract.css` that its `tokens.css` does not declare into `tokens.css` (same value, inside `@layer tokens`; the template's `tokens.css` shows the sections: primitives, semantic tokens, component tokens), then delete `design-system/contract.css`, drop `@import './design-system/contract.css';` from the CSS entry (`resources/css/app.css`, `assets/css/app.css` or `src/styles/global.css`, and the entry of any section) and its path from `referenceFiles` in `stylelint.config.mjs`; in `design-system/lint/stylelint-preset.mjs` drop `'**/contract.css'` from the `tokens.css` override. Add the tokens that `docs/design-system/tokens.md` lacks as rows. Skip any value the project already set in `tokens.css`: it wins.

### 2026-12-08: The `.prettierignore` of `lsr-inertia` keeps the agent-skill entries in the base

Affects: `lsr-inertia` / layer `lsr/base` (`.prettierignore`; the append of `addons/tailwind-shadcn/lsr` to it loses the same lines)

`lsr/base` ships a `.prettierignore` with the entries of the agent skills the eSoul skills installer writes (`.agents`, `.claude`, `.codex`, `skills-lock.json`); the `tailwind-shadcn` append of the same file keeps only its own line (`assets/js/design-system/ui/*`). Before, the entries came with that append, so an LSR project on the design system had no `.prettierignore` of the base and Prettier formatted its installed skills. A project on `tailwind-shadcn` ends with the same file as before.

Migration: an `lsr-inertia` project without the `tailwind-shadcn` addon makes sure its `.prettierignore` holds `.agents`, `.claude`, `.codex` and `skills-lock.json` (under the comment "Agent skills installed by the eSoul skills installer (and the lock file it writes)"); one with the addon does nothing.

### 2026-12-08: The module table of the design-system README is formatted by Prettier

Affects: addon `design-system` (variants `laravel-inertia`, `laravel-inertia-filament`, `laravel-lunar`, `lsr-inertia`, `astro-static`, `astro-cms-frontend`) / layer `addons/design-system/core` (`docs/design-system/README.md`)

The table of the two modules (`design-system`, `design-system-engine`) in the "CSS" section of `docs/design-system/README.md` is nested in a list item; the project's Prettier pads such a table and indents the lines of the list item, so `format:check` failed on it in every variant. The template now holds the formatted text. The content is the same.

Migration: copy the table and the two paragraphs that follow from the template's `docs/design-system/README.md`, or run `pnpm run format`; a project that did not take the entry "The design-system addon groups the component CSS and JS into two larger modules" has no such table and does nothing.

### 2026-12-08: The styling addons carry the CMS frontend's languages and 404 pages

Affects: `astro-static`, `astro-cms-frontend` with the `design-system` addon / layers `addons/design-system/astro`, `addons/design-system/astro-static`, `addons/design-system/astro-cms` (`src/layouts/BaseLayout.astro`, `src/pages/404.astro`, `src/pages/index.astro`, `src/components/SiteFrame.astro`, `NotFound.astro`, `Header.astro`, `Blocks.astro`, `src/pages/[...slug].astro`); `astro-static`, `astro-cms-frontend` with the `tailwind-shadcn` addon / layers `addons/tailwind-shadcn/astro`, `addons/tailwind-shadcn/astro-static`, `addons/tailwind-shadcn/astro-cms` (`src/pages/404.astro`, `src/components/SiteFrame.astro`, `NotFound.astro`)

The entry "The CMS frontend on contract v2: one site, its languages and fallback pages" changed the base layers; the styling addons overwrite some of those files, so they take the same change. `SiteFrame.astro` and `NotFound.astro` are in the `astro-cms` part of both addons (the `tailwind-shadcn` files moved there unchanged from `astro/cms-client`), and the `design-system` copies are on the kit: the language switcher in `Header.astro`, the fallback notice and the `lang` attributes of `Blocks.astro` and the CMS page `[...slug].astro`. `BaseLayout.astro` of both addons takes `lang` (required, `<html lang>`), `canonicalPath`, `alternates` (the `hreflang` links) and `skipLabel` (the skip link text). The static 404 page moved from the `astro` part to the `astro-static` part of both addons, so an `astro-cms-frontend` project keeps the CMS 404 pages (`404.astro`, `[locale]/404.astro` of `astro/cms-client`) instead of getting the static one.

Migration: a project of `astro-cms-frontend` with either styling addon copies the changed files of its addon from the template (the list above); it must have taken the contract v2 entry first. A project of `astro-static` adds `lang={siteLocale}` (`siteLocale` of `src/lib/site-pages.ts`) to the `BaseLayout` of every page, takes the new `BaseLayout.astro` of its addon and, when it still has the static `404.astro`, takes that one too. A project that changed these files keeps its edits and carries over the props and the `lang` attributes.

### 2026-12-07: The design-system addon groups the component CSS and JS into two larger modules

Affects: `laravel-inertia`, `laravel-inertia-filament`, `laravel-lunar`, `lsr-inertia` with the `design-system` addon / layers `addons/design-system/vue`, `addons/design-system/lsr`, `addons/design-system/core` (how-to).

A page of the Laravel and LSR variants linked one stylesheet (and loaded one script) per design-system component it used: a guest page of laravel-inertia loaded six CSS files, 12.5 requests in all against 8 with Tailwind in the benchmark. `vite.config.ts` has a second plugin, `design-system:chunks`, that puts the components under `design-system/ui/` into two modules by what pages use: `design-system` (every component but the menu: what the guest and public pages share, plus the dialog and the sidebar) and `design-system-engine` (`AppMenu` with `reka-ui` and the libraries it brings). A guest page of laravel-inertia now loads two CSS files (the global entry and `design-system`) and no `reka-ui`; a page with the menu adds `design-system-engine`. The side-effects plugin, the global entry first and the layer statement at the top of each CSS file are unchanged. The how-to (`docs/design-system/README.md`, "CSS") has the rule and how a project tunes the groups as its pages grow. Astro already built one stylesheet per page and is unchanged.

Migration: in `vite.config.ts` of a project that took the addon, add the block below to the `plugins` array, after the `design-system:side-effects` block; add the table and the two paragraphs of the "CSS" section of `docs/design-system/README.md` from the template. Then build and read `manifest.json`: a guest page lists two CSS files and no chunk with `reka-ui`. A project that has its own widgets under `ui/` checks which of them the menu group or a group of its own should hold.

```ts
{
    name: 'design-system:chunks',
    config: () => ({
        build: {
            rolldownOptions: {
                output: {
                    codeSplitting: {
                        groups: [
                            {
                                name: 'design-system-engine',
                                test: /\/design-system\/ui\/AppMenu\/|\/node_modules\/(reka-ui|@floating-ui|@internationalized|@tanstack\/vue-virtual|@vueuse|aria-hidden|defu|ohash)\//,
                                priority: 2,
                                includeDependenciesRecursively: false,
                            },
                            { name: 'design-system', test: /\/design-system\/ui\//, priority: 1, includeDependenciesRecursively: false },
                        ],
                    },
                },
            },
        },
    }),
},
```

### 2026-12-07: The muted text of the design-system addon passes AA in the dark scheme

Affects: addon `design-system` (variants `laravel-inertia`, `laravel-inertia-filament`, `laravel-lunar`, `lsr-inertia`, `astro-static`, `astro-cms-frontend`) / layers `addons/design-system/css`, `addons/design-system/vue`, `addons/design-system/lsr`, `addons/design-system/astro`, `addons/design-system/ui-vue`.

The neutral default of `--text-muted` in the dark scheme was `oklch(0.6 0 0)`: 4.98:1 on `--surface` but 4.36:1 on `--surface-raised`, which fails WCAG AA (1.4.3) for the hint of a checkbox or a field in a raised card (Lighthouse accessibility 95 on `/login`). It is `oklch(0.68 0 0)` now (6.8:1 on `--surface`, 6.0:1 on `--surface-raised`; the light value, 10.4:1 and 9.9:1, is unchanged) in `design-system/contract.css` and in the neutral `tokens.css`, where the primitive `--color-neutral-500` became `--color-neutral-400`. The stories scan did not catch it because every story sits on `--surface`; the new stories `AppCheckbox/WithHintOnRaisedSurface` and `AppTextField/WithHintOnRaisedSurface` put the hint (and the placeholder) in a raised card, so `test:a11y` scans that background in both schemes.

Migration: in `design-system/contract.css` set the dark value of `--text-muted` to `oklch(0.68 0 0)`. A project that still has the neutral `tokens.css` replaces `--color-neutral-500: oklch(0.6 0 0)` by `--color-neutral-400: oklch(0.68 0 0)` and the dark value of `--text-muted` by `var(--color-neutral-400)`; a project with its own palette checks that `--text-muted` is at least 4.5:1 on `--surface` and `--surface-raised` in both schemes. Copy the two stories (`WithHintOnRaisedSurface`) and run `pnpm run storybook:build` and `pnpm run test:a11y`.

### 2026-12-07: A page of the design-system addon loads only the components it imports

Affects: `laravel-inertia`, `laravel-inertia-filament`, `laravel-lunar`, `lsr-inertia` with the `design-system` addon / layers `addons/design-system/vue`, `addons/design-system/lsr`.

A page that imported from the entry point (`@/design-system`) also loaded every component the entry point re-exports: the build kept the components it does not use because each has a CSS import, a side effect. In the guest pages of laravel-inertia that meant `reka-ui` and `@floating-ui/dom` (the menu engine, 100 KiB raw, +26.7 KiB brotli) in the chunk shared by every page. `vite.config.ts` has a small plugin, `design-system:side-effects`, that marks the files under `design-system/ui/` as free of side effects except their CSS, so the build drops a component no page imports and the CSS only it brings; the whole app is not marked, so a module imported for its effect elsewhere is kept. The shared guest chunk of laravel-inertia is 7.9 KiB raw (was 100.5 KiB) and `reka-ui` is only in the layout that renders the user menu. Astro projects are not affected: their island entry (`components/ui/vue.ts`) lists only the components an island uses.

Migration: in `vite.config.ts` of a project that took the addon, add the block below to the `plugins` array (before the `vue(...)` call), and in the entry point `design-system/index.ts` take over the second sentence of the header comment. Nothing else changes; build and check that a guest page's chunks no longer hold `reka-ui`.

```ts
{
    name: 'design-system:side-effects',
    config: () => ({
        build: {
            rollupOptions: {
                treeshake: {
                    moduleSideEffects: (id: string) => !id.includes('/design-system/ui/') || /\.css(\?|$)/.test(id),
                },
            },
        },
    }),
},
```

### 2026-12-07: The design-system files are formatted by the project's Prettier; own widgets nest design-system components

Affects: `astro-static`, `astro-cms-frontend` / layers `astro/static`, `addons/design-system/astro`, `addons/design-system/core`, `addons/design-system/lint`.

The addon adds no Prettier ignore or override for the files it copies: the block the Astro layer of the addon appended to `.prettierignore` (`storybook-static`, which `.gitignore` covers anyway, and `docs/design-system`) is gone, and the `.prettierignore` of `astro/static` ignores `docs/project_guidelines` (the files the guidelines installer writes) instead of the whole `docs/`, so `docs/design-system/` is formatted like any other file. Every variant with a frontend ships a Prettier config and the scripts `format` and `format:check`. `docs/design-system/README.md` says so, and says that a widget a project needs (a carousel, a mega menu, a cookie banner) is an own component inside the design system, in `ui/<Name>/`, and that a design-system component composes other design-system components; the lint tests now cover a component importing its siblings (`design-system/no-deep-imports` and `no-engine-imports` apply outside the design-system folder only, as before).

Migration: in an Astro project that took the addon, delete the three lines of the addon block of `.prettierignore` (the comment, `storybook-static`, `docs/design-system`), replace the line `docs` by `docs/project_guidelines`, and run `pnpm run format`. Optional for every project: copy the two added paragraphs of `docs/design-system/README.md` and the nesting test of `lint/lint.test.ts`.

### 2026-12-07: The design-system addon is the kit: the components are the project's code, there is no package

Affects: `laravel-inertia`, `laravel-inertia-filament`, `laravel-lunar`, `lsr-inertia`, `astro-static`, `astro-cms-frontend` / layers `addons/design-system/core`, `addons/design-system/css`, `addons/design-system/polyfills`, `addons/design-system/lint`, `addons/design-system/ui-vue` (new), `addons/design-system/vue`, `addons/design-system/lsr`, `addons/design-system/astro`, `addons/design-system/astro-vue`, `addons/design-system/astro-cms`, `addons/design-system/astro-static`, `addons/design-system/vue-auth`, `addons/design-system/vue-welcome`; addon `design-system`.

The addon no longer depends on `@esoul-cz/ui`. The foundation and every component are copied into the project, which owns and edits them freely; fixes and new components arrive as changelog entries that `esoul-project-update` merges against the commit in `.esoul/template.json`. Where the files go:

- the Vue components, one folder each with `<Name>.vue`, `<Name>.css`, `<Name>.stories.ts` and, for a widget, `<Name>.a11y.spec.ts`: `resources/js/design-system/ui/` (Laravel), `assets/js/design-system/ui/` (LSR), `src/components/ui/vue/` (Astro, the islands); with `types.ts`, `a11y-harness.ts` and `stories.a11y.spec.ts` beside them. The Astro components are in `src/components/ui/<Name>/` (`AppAlert`, `AppButton`, `AppCard`, `AppCenter`, `AppCluster`, `AppGrid`, `AppLink`, `AppSidebar`, `AppStack`, each with a story) and import the CSS of the Vue component of the same name;
- the foundation CSS `layers.css`, `reset.css`, `base.css`, `layout.css`, `utilities.css` and `contract.css` in `<css-root>/design-system/` (`resources/css`, `assets/css`, `src/styles`); there is no `layer-order.css`: every CSS file starts with `@layer reset, tokens, base, layout, components, utilities;`;
- the polyfill loader `polyfills.ts` (each entry with `removeAfter`), `polyfills/anchor.ts`, `polyfills/closedby.ts` and the date test `polyfills.test.ts` in `<js-root>/design-system/` (Astro: `src/components/ui/`);
- the lint of the project in `<js-root>/design-system/lint/` (Astro: `src/components/ui/lint/`): the ESLint plugin (rule prefix `design-system/`: `no-engine-imports`, `no-deep-imports`, `no-inline-style`, `no-style-block`, `no-style-binding`), the ESLint config, the stylelint preset and their unit tests. `stylelint.config.mjs` extends the preset;
- the entries (`resources/js/design-system/index.ts`, `assets/js/design-system/index.ts`, `src/components/ui/index.ts` and `vue.ts`) re-export each component from its own file; the sample `AppSkipLink` (and `AppResponsiveNav` in Astro) moved into `ui/<Name>/`;
- `playwright.a11y.config.ts` and the script `test:a11y` (local only, against `storybook-static`), `reka-ui`, `@floating-ui/dom`, `@oddbird/popover-polyfill` and `invokers-polyfill` as dependencies, and `stylelint-declaration-strict-value`, `@playwright/test`, `@axe-core/playwright`, `vue-eslint-parser` (and `@storybook/vue3` in Laravel and LSR) as dev dependencies. The Storybook of every variant loads every `*.stories.ts` of the project and runs the polyfill loader; the Astro ESLint config lints `.vue` with the Vue parser.

Migration: none for a project built from the template after this change. A project that took the addon from the entries below it (the kit as a package): run `addon:apply design-system` (it adds the files above, the dependencies and the ESLint lines; `--no-install` skips `pnpm install`), then by hand (1) remove `@esoul-cz/ui` from `package.json`, the `@esoul-cz:registry` line from `.npmrc` (delete the file in LSR and Astro SSR if it holds nothing else), `minimumReleaseAgeExclude: ['@esoul-cz/*']` from `pnpm-workspace.yaml` and the kit's ESLint lines (`import esoulUi ...`, `esoulUi,`) from `eslint.config.js`; (2) in the CSS entry import `./design-system/layers.css` and `./design-system/contract.css` instead of `@esoul-cz/ui/css/layers.css` and `.../contract.css`; (3) in the design-system entry replace each `@esoul-cz/ui/vue/<Name>` line by `./ui/<Name>/<Name>.vue` (types from `./ui/AppMenu/types` and `./ui/types`; Astro `index.ts`: `./<Name>/<Name>.astro`; Astro `vue.ts`: `./vue/<Name>/<Name>.vue`) and move your own components into `ui/<Name>/`; (4) replace `stylelint.config.mjs` with the template's, and `.storybook/main.ts` and `preview.ts` (no `node_modules/@esoul-cz/ui/stories` entry; the preview loads the polyfills); (5) in Astro add the Vue parser block to the ESLint config (`eslint-imports` and `eslint-configs` of the addon show it); (6) `pnpm install`, then `pnpm run eslint`, `pnpm run stylelint`, `pnpm test`, `pnpm run storybook:build` and `pnpm run test:a11y`. Record each component you changed in `docs/design-system/components.md`.

### 2026-12-07: Registry wiring of the kit is removed

Affects: `laravel-cms`, `laravel-filament`, `laravel-inertia`, `laravel-inertia-filament`, `laravel-lunar`, `lsr-inertia`, `astro-static`, `astro-cms-frontend`, `astro-ssr` / layers `laravel/base` (`docker/production/Dockerfile`), `lsr/base` (`docker/Dockerfile`, `.npmrc`), `astro/ssr` (`Dockerfile`, `.npmrc`); addon `design-system` (layer `addons/design-system/core`).

The design system is not a private package any more, so nothing installs from a registry that needs a token. Reverted: the entry "Optional BuildKit secret `npmrc` on the `pnpm install` lines of the production Dockerfiles" (the `--mount=type=secret,id=npmrc` mounts are gone; LSR and Astro SSR no longer ship an `.npmrc` or copy it into the image; the Laravel image still copies the `.npmrc` it always had), the `.npmrc` line `@esoul-cz:registry=https://npm.pkg.github.com`, `minimumReleaseAgeExclude: ['@esoul-cz/*']` in `pnpm-workspace.yaml` and the manual steps and how-to sections about the read token, `NODE_AUTH_TOKEN` and the Jenkins slice J1. `allowBuilds: esbuild` stays: Storybook needs it.

Migration: in the Dockerfiles restore the template's `pnpm install` lines: `RUN --mount=type=cache,... pnpm install ...` without the secret mount, and `COPY package.json pnpm-lock.yaml pnpm-workspace.yaml /app/` (LSR) or `... ./` (Astro SSR) without `.npmrc`; delete the `.npmrc` of LSR and Astro SSR if it only has the two comment lines of the earlier entry. A project that does not install the design system's kit has nothing to change. Remove the `@esoul-cz` registry line and `minimumReleaseAgeExclude` as the entry above says.

### 2026-12-07: A layer of an addon can place its files per variant (`into`)

Affects: the builder (`build --addon`, `addon:apply`, the manifest of an addon layer); no variant's content changes by itself.

The `layer.json` of an addon layer may carry `"into": {"<variant>": "<directory>"}`: the `files/` of the layer land below the directory of the variant that is built or applied to, so one set of sources serves variants whose roots differ (the Vue components of the `design-system` addon are written once and land in `resources/js/design-system/ui/`, `assets/js/design-system/ui/` or `src/components/ui/vue/`). A variant that lists the layer without an entry, an entry for a variant that does not list it and an unsafe directory are errors when the addon is loaded. `merge/`, `append/` and `insert/` stay relative to the project root. The README has the rules ("Files per variant").

Migration: none; a layer without `into` behaves as before.

### 2026-12-07: The design-system entries re-export the kit from its per-component entries

Affects: addon `design-system` / layers `addons/design-system/vue`, `addons/design-system/lsr`, `addons/design-system/astro` (`index.ts`, `vue.ts`), `addons/design-system/core` (`docs/design-system/README.md`).

The design-system entry (`resources/js/design-system/index.ts`, `assets/js/design-system/index.ts`) no longer has `export * from '@esoul-cz/ui/vue'`: it re-exports each kit component and the types `Space` and `AppMenuItem` from `@esoul-cz/ui/vue/<Name>`, and so does `src/components/ui/vue.ts` of the Astro sites. A page, and an Astro page with a Vue island, loads only the CSS of the components it uses. Pages still import from the entry only. The how-to says that the Playwright keyboard and axe tests of a project's own interactive component, and the review screenshots, run locally and never in CI, and points to `frontend.md` › Project interactive components and `testing.md` › Design-system tests.

Migration: none for a project built from the template (the addon `design-system` is new in the same change). A project that took the addon: replace `export * from '@esoul-cz/ui/vue';` by one `export { AppX } from '@esoul-cz/ui/vue/AppX';` line for each kit component the project uses, and in Astro the import of `src/components/ui/vue.ts` the same way.

### 2026-12-07: The design-system account menu reads the signed-in user itself

Affects: `laravel-inertia`, `laravel-inertia-filament`, `laravel-lunar` with the `design-system` addon / layer `addons/design-system/vue-auth` (`UserMenu.vue`, `AuthenticatedLayout.vue`).

`UserMenu.vue` no longer takes a `user` prop: it reads `page.props.auth.user` from `usePage()` and exposes the page as `page` to the entries an addon adds at the slot `user-menu`, so an entry can depend on a shared Inertia prop (the connections page of the `ai-connector` addon is shown only to people who may open it). `AuthenticatedLayout.vue` renders `<UserMenu v-if="page.props.auth.user" />`.

Migration: none for a project built from the template (the addon `design-system` is new in the same change). A project that already copied the file: remove the `user` prop, add `const page = usePage<SharedData>();` and the label `page.props.auth.user?.name ?? ''`, and drop `:user` in the layout.

### 2026-12-07: A layer of an addon can wait for another addon (`whenAddon`)

Affects: the builder (`build --addon`, `addon:apply`, the manifest of an addon layer); no layer, so no variant's content changes.

The `layer.json` of an addon layer may carry `"whenAddon": "<addon name>"`: the layer is applied only to a project that has that addon, so an addon can bring one layer per styling addon (`design-system`, `tailwind-shadcn`) and the builder picks the one that fits. "Has" is the addons of the build (the default ones and the ones asked for, in any order) or, for `addon:apply`, the ones the project's `.esoul/template.json` records plus the addon being applied. A layer that is left out is not an error: `build` prints `skipped layer ...` and `addon:apply` lists it under "Skipped", and the unconditional layers of the addon still apply. Two layers of one variant that insert into the same slot of the same file are allowed when they wait for different addons (before, every such pair was an error); two that apply to the same project are an error, before anything is written. A layer left out is not applied later by itself: after a project takes the styling addon, `addon:apply` the addon again.

Migration: none; a layer without `whenAddon` behaves as before.

### 2026-12-07: Styling is an addon: design-system is the default, tailwind-shadcn keeps the earlier baseline

Affects: `laravel-inertia`, `laravel-inertia-filament`, `laravel-lunar`, `lsr-inertia`, `astro-static`, `astro-cms-frontend` / layers `laravel/inertia-vue`, `laravel/auth-inertia`, `laravel/filament`, `lsr/base`, `astro/static`, `astro/cms-client`; addons `design-system` and `tailwind-shadcn`; the builder

The base layers no longer carry a styling system: Tailwind, shadcn-vue, `components.json`, `cn()`, the `design-system/ui` primitives, `@theme`, the Tailwind Vite and Prettier plugins and the styled sample, sign-in and layout files moved into the addon `tailwind-shadcn` (exactly the earlier setup), and the addon `design-system` (the kit `@esoul-cz/ui`) brings the same files on the kit. The variants above list `design-system` in the new `defaultAddons`; `conflicts` in the manifests makes a project have one of the two. Builder: `build --no-default-addons`, an asked-for addon that conflicts with a default replaces it, two asked-for conflicting addons are an error, `addon:apply` refuses an addon that conflicts with a recorded one, `.prettierrc` can be filled by an addon. New slots: `eslint-ignores`, `astro-vite-plugins`, `pnpm-allow-builds`, `pnpm-audit-ignores`, `layout-styles`, `vite-entries` (the README has the table); the slot `user-menu` is now owned by the styling addons. `laravel/filament` installs `tailwindcss` and `@tailwindcss/vite` for the panel theme (the constraint of `laravel-filament` and `laravel-cms` goes from `^4.0.0` to `^4.3.3`), and `laravel/inertia-vue`'s Vite config loads the plugin only when a Filament theme exists. `astro/static` and `astro/cms-client` exclude `storybook-static` in `tsconfig.json`; `lsr/base` and `laravel/inertia-vue` run vitest with `passWithNoTests`. `astro-ssr` has plain CSS and no default addon.

Migration: a project made from the earlier template with Tailwind changes nothing but slots and the record. For each file below add the slot line named, wrap the Tailwind lines the project already has in `@esoul-addon tailwind-shadcn` and `@esoul-addon-end tailwind-shadcn` marker lines (same comment syntax as the slot, the block above its slot line), then run `bin/templates addon:apply tailwind-shadcn <project>` from an app-templates checkout: every file is found and kept, nothing is inserted twice, and the record `{"name": "tailwind-shadcn"}` and the guideline layer `package/tailwind-shadcn` are added (then `esoul-guidelines sync`). Apply first the slots of the entry "slots for the design-system addon" (`eslint-imports`, `eslint-configs`, `astro-imports`, `astro-integrations`) if the project lacks them.
- Laravel (`laravel-inertia`, `laravel-inertia-filament`, `laravel-lunar`), `eslint.config.js`: wrap the entry `'resources/js/design-system/ui/*',` of `ignores` and put `// @esoul-slot eslint-ignores` after it; wrap the two `no-restricted-imports` blocks (the one about `@/design-system/ui` and the one about the design system's imports) and put `// @esoul-slot eslint-configs` after them, before `prettier,`. `laravel-inertia` and `laravel-lunar`, `vite.config.ts`: wrap `import tailwindcss from '@tailwindcss/vite';` and `tailwindcss(),` (the slots `vite-imports` and `vite-plugins` exist). `laravel-inertia-filament` needs nothing in `vite.config.ts`.
- LSR, `eslint.config.js`: as above, the `ignores` list written one entry per line (`'assets/js/design-system/ui/*',` wrapped, then the slot); `vite.config.ts`: wrap the import and `tailwindcss(),`, write the `entry` list one entry per line, wrap `'assets/css/tailwind.css',` and put `// @esoul-slot vite-entries` after it; `templates/@layout.latte`: wrap `{asset 'assets/css/tailwind.css'}` with `{* @esoul-addon tailwind-shadcn *}` / `{* @esoul-addon-end tailwind-shadcn *}` and put `{* @esoul-slot layout-styles *}` after it; `pnpm-workspace.yaml`: wrap `'@tailwindcss/oxide': true` and put `# @esoul-slot pnpm-allow-builds` after it, wrap the comment and the three shadcn-vue GHSA entries and put `# @esoul-slot pnpm-audit-ignores` after them.
- Astro (`astro-static`, `astro-cms-frontend`), `astro.config.mjs`: wrap `import tailwindcss from '@tailwindcss/vite';`, write `vite.plugins` one entry per line (`plugins: [` newline `tailwindcss(),` newline `],`), wrap `tailwindcss(),` and put `// @esoul-slot astro-vite-plugins` after it.
Proof (byte comparison of each variant built from the commit before this change, migrated as above, then `addon:apply`): only the slot and marker lines, the three one-line lists written one per line (LSR `ignores` and `entry`, Astro `plugins`), `.esoul/template.json` and `esoul-guidelines.json` differ. A project that wants the kit instead follows "Migration from tailwind-shadcn" in `docs/design-system/README.md` (`addon:apply design-system` refuses a project that records `tailwind-shadcn`). A new project has `design-system` already; the kit needs the read token (J1) until it is published.

### 2026-12-07: `addon:apply --no-install` lists the commands it leaves out

Affects: the builder itself (`bin/templates addon:apply`); no layer, so no variant's content changes.

With `--no-install` the command printed nothing about the composer update, `pnpm install` and `esoul-guidelines sync` it skipped, so a project that applied the addon that way did not learn that its guideline files were not rendered. It now prints each one as `Not run (--no-install): <command>`.

Migration: none.

### 2026-12-07: Addon `design-system`: the kit `@esoul-cz/ui`, Storybook, stylelint and the token file

Affects: addon `design-system` / layers `addons/design-system/core`, `addons/design-system/vue`, `addons/design-system/lsr`, `addons/design-system/astro`, `addons/design-system/astro-vue`; variants `laravel-inertia`, `laravel-inertia-filament`, `laravel-lunar`, `lsr-inertia`, `astro-static`, `astro-cms-frontend` (`astro-ssr` is not declared: `storybook-astro` cannot build a project with Astro actions)

The design system on the own component library (ADR-0009, plan `docs/plan/design-system.md` in `esoul-infrastructure`). `core` (every declared variant) adds the registry line `@esoul-cz:registry=https://npm.pkg.github.com` to `.npmrc` (no token: pnpm 12 ignores a project-level credential that reads an environment variable), `minimumReleaseAgeExclude: ['@esoul-cz/*']` to `pnpm-workspace.yaml`, `storybook-static/` to `.gitignore`, the guideline layer `package/design-system` to `esoul-guidelines.json` and `docs/design-system/` (the how-to with the migration steps, the token inventory and the component map as skeletons). `vue` (Laravel), `lsr` and `astro` add `@esoul-cz/ui ~0.1.0`, Storybook, stylelint with `postcss-html`, the scripts `stylelint`, `storybook` and `storybook:build`, `.storybook/`, `stylelint.config.mjs`, the token file (`resources/css/tokens.css`, `assets/css/tokens.css`, `src/styles/tokens.css`) with the contract's neutral values and the kit's ESLint preset through the slots `eslint-imports` and `eslint-configs`; `astro` also adds `@astrojs/vue` and `vue`, `astro-vue` registers the integration in `astro-static` through the slots `astro-imports` and `astro-integrations`. An addon only adds: removing Tailwind, shadcn-vue, `components.json`, `cn()` and `@theme` and rewriting the CSS entry are manual steps (`docs/design-system/README.md`, the manifest `steps`). `astro` also adds `storybook-static` to the `exclude` of `tsconfig.json` (`astro check` would otherwise read the Storybook build), and `astro-vue` the Vue entries of `astro/cms-client` (`**/*.vue` in `include`, `jsx: preserve`, `jsxImportSource: vue`). Needs the slots of the entry "four new slots for the `design-system` addon", the Docker entry "optional BuildKit secret `npmrc`" and, in the Laravel variants, the entry "Laravel variants allow the build script of esbuild" below, `esoul-cz/guidelines` with the layer `package/design-system` (the build fails on an unknown layer until it is released), the published kit and, for CI and image builds, a read token for GitHub Packages. The Astro variants also need `astro` 7.4.9 or later (7.3.9 or later on the 7.3 line): `@astrojs/vue` declares `^7.0.0`, but an older astro fails the build on `virtual:astro:app-entrypoint/@astrojs/vue`.

Migration: for a project that wants it, first take the three entries below, then `bin/templates addon:apply design-system <project>`, set the token (`docs/design-system/README.md`, "Token") and carry out the migration section of that file. A project that does not take the addon does nothing.

### 2026-12-07: Four new slots for the `design-system` addon

Affects: `laravel-inertia`, `laravel-inertia-filament`, `laravel-lunar` / layer `laravel/inertia-vue`; `lsr-inertia` / layer `lsr/base`; `astro-static`, `astro-cms-frontend` / layers `astro/static`, `astro/cms-client`. New slots (README, "Slots and markers"): slot `eslint-imports` and slot `eslint-configs` (`eslint.config.js`; `laravel/inertia-vue`, `lsr/base`, `astro/static`, `astro/cms-client`), slot `astro-imports` and slot `astro-integrations` (`astro.config.mjs`; `astro/static`, `astro/cms-client`).

The slots are what the `design-system` addon inserts into: the kit's ESLint preset and the Vue integration of Astro. `eslint-imports` and `astro-imports` are import slots (nothing moves TypeScript or JavaScript imports); `eslint-configs` sits last in the config call (before `prettier` in the Vue variants). In `astro/static` the `integrations` array of `astro.config.mjs` becomes `[ <slot>, ...(noindex ? [] : [sitemap(...)]) ]`, which builds the same integrations as before. `astro/ssr` has no slots: `storybook-astro` cannot build its Astro actions.

Migration: add the slot lines of the table in the README to the files above, at the places given there (a project that edited those files keeps its edits and only adds the comment lines; without them `addon:apply design-system` stops and names the missing slot). In `astro-static`, change `integrations: noindex ? [] : [sitemap({...})]` to `integrations: [ // @esoul-slot astro-integrations` + newline + `...(noindex ? [] : [sitemap({...})]) ]`.

### 2026-12-07: Optional BuildKit secret `npmrc` on the `pnpm install` lines of the production Dockerfiles

Affects: every Laravel variant / `laravel/base` (`docker/production/Dockerfile`); `lsr-inertia` / `lsr/base` (`docker/Dockerfile`, new `.npmrc`); `astro-ssr` / `astro/ssr` (`Dockerfile`, new `.npmrc`)

The `pnpm install` commands of the image builds mount the optional secret `npmrc` as the build user's user-level `.npmrc` (`--mount=type=secret,id=npmrc,target=/root/.npmrc,required=false`), so an image can install a private package such as `@esoul-cz/ui` from GitHub Packages. pnpm 12 reads credentials only from user-level files, so the secret is a file that holds `//npm.pkg.github.com/:_authToken=<token>` (`docker build --secret id=npmrc,src=<file>`). The mount exists only for the command and is not part of a layer; without the secret it is skipped and nothing changes, and no `# syntax` line is needed. `lsr/base` and `astro/ssr` ship an `.npmrc` (comment only, as `laravel/base` does) and their Dockerfiles copy it next to `package.json`, so the registry line of the `design-system` addon reaches the image.

Migration: replace the `RUN ... pnpm install ...` lines by the template's (add `--mount=type=secret,id=npmrc,target=/root/.npmrc,required=false` to the existing `--mount` options). In `docker/Dockerfile` of LSR and `Dockerfile` of Astro SSR create the `.npmrc` (the two comment lines of the template) and add `.npmrc` to the `COPY package.json pnpm-lock.yaml pnpm-workspace.yaml` line of the stage that installs. Needed only when the project takes the `design-system` addon or another private npm package.

### 2026-12-07: Laravel variants allow the build script of esbuild

Affects: `laravel-inertia`, `laravel-inertia-filament`, `laravel-lunar` / layer `laravel/base` (`pnpm-workspace.yaml`, `README.md`); the other Laravel variants carry the file too

`allowBuilds` in `pnpm-workspace.yaml` lists `esbuild: true` instead of staying empty: Storybook of the `design-system` addon bundles with esbuild, whose install script pnpm 12 otherwise refuses (`ERR_PNPM_IGNORED_BUILDS`), and an addon cannot change a value the template owns. Nothing else in the Laravel variants has a build script, and an entry of a package that is not installed does nothing.

Migration: replace `allowBuilds: {}` in `pnpm-workspace.yaml` by `allowBuilds:` with `    esbuild: true` below it (only needed before taking the `design-system` addon).

### 2026-12-09: Czech plurals have their 2-4 form in Vue too (lsr-text-catalog 0.3)

Affects: `laravel-inertia`, `laravel-inertia-filament` with the i18n addon / addon part `addons/i18n/vue` (`merge/package.json`: `lsr-text-catalog ^0.3.0`; `resources/text-catalog/welcome.neon`; `resources/js/i18n/copy.test.ts`)

Completes the 2026-12-08 entry for the browser side. `lsr-text-catalog` 0.3 reads the `sourcePlurals` that `texts:cache:compile` exports, so `langTextPlural()` in Vue picks the Czech `few` form for 2-4 ("Zbývají 3 kroky nastavení") the same way Blade does. The starter `welcome.steps` gains its `few` leaf, which also silences its compile warning.

Migration: bump `lsr-text-catalog` to `^0.3.0` (needs `lsr/text-catalog ^0.5` on the PHP side), add `few` to `welcome.steps` if the project kept it, and recompile the texts.

### 2026-12-09: Publisher tests wait for the comparison and the rollback check instead of a fixed time

Affects: `astro-cms-frontend` / `astro/cms-client` (`publisher/incremental_test.go`, `publisher/rollback_test.go`)

Two publisher tests read the publisher's state a fixed 150 ms or 300 ms after its build script started, so on a loaded CI agent the
script had not ended yet and the Docker build of the site failed in `go test` ("next comparison in -1.08s"). They now wait for the
outcome: the comparison judged the release or put the next one off, and the check at start found the rollback. The publisher itself
did not change.

Migration: copy `publisher/incremental_test.go` and `publisher/rollback_test.go` from the template.

### 2026-12-08: CMS: a repeated late publish result is announced once, and English copy fixes

Affects: `laravel-cms` / `laravel/cms` (`app/Domain/Cms/Message.php`, `app/Domain/CQRS/Command/Cms/FinishPublishCommandHandler.php`, `tests/Feature/Cms/{PublishTest,FormsTest,FormsRecaptchaTest,FormsTestCase}.php`), addon part `addons/i18n/cms` (`lang/gettext/en_US/LC_MESSAGES/catalog.po`)

Fixes from a review of the catalog move:
- **Repeated results:** a late or unstable publish result that the publisher sends again is no longer written again or announced twice. Stored notes are now compared by value (`Message::same()`), not as objects. This also removes a PHPStan 2.3 report on the handler.
- **English copy:** the model labels inside Filament's phrases are lower case ("Create page"). Two page problems say "the social image" instead of the field name `og_image`. The mail status column of form submissions is "E-mail status".
- **Form tests:** they assert the answer's code and the offered contact address, or compare with the catalog in the page's language, instead of fixed message text.

Migration: take the listed files.
### 2026-12-08: i18n review fixes: the language switch, links in HTML copy, named route groups, Accept-Language q=0, Czech framework messages

Affects: addon `i18n` / layers `addons/i18n/core` (`app/Infrastructure/Http/Controllers/LocaleController.php`, `app/Infrastructure/Localization/{CatalogHtmlSanitizer,LocalizedRoutes}.php`, `app/Infrastructure/Http/Middleware/SetLocale.php`, `lang/gettext/cs_CZ/LC_MESSAGES/laravel.po`, `docs/i18n.md`, `tests/Feature/Addons/I18n/{CatalogHtmlSanitizerTest,LocaleRedirectTest,LocalizedPages,LocalizedRoutesTest,SwitchLocaleTest}.php`), `addons/i18n/vue` (`resources/js/i18n/sanitize.ts`, new `resources/js/i18n/sanitize.test.ts`)

Fixes from a review of the addon in a project:
- **Language switch:** a `Referer` that is not a URL (`http://:80`) answered `400`. The switch now returns the visitor to `/`, as it does for one from another host.
- **Links in HTML copy:** the PHP sanitizer kept link targets that the compiler refuses in a literal `href`. These were paths relative to the page (`kontakt`, `../x`) and the protocol-relative `//host`. Through an interpolated value, a link could leave the site. Now only `/path`, `#`, `?`, `https:`, `mailto:` and `tel:` stay, as in `sanitize.ts`. Both sanitizers also refuse `/\host`, which browsers read as `//host`.
- **Named route groups:** for `Route::localized()` inside a named group (`Route::name('account.')`), Laravel names the variants `account.contact` and `account.en.contact`. `URL::localizedRoute()`, the language switch and the hreflang alternates looked for `en.account.contact`, so they fell back to the default locale. They now keep the group's prefix in front.
- **Accept-Language:** a language the visitor refuses with `q=0` (`fr, en;q=0`) no longer redirects `/` to it.
- **Czech framework messages (`laravel.po`):** `any_of` and `in_array_keys` now start with a capital letter. `doesnt_start_with` and `doesnt_end_with` now say "nesmí" ("must not"), and `doesnt_start_with` loses a stray "Číslo". `lte.file` now says "menší nebo rovna" (it said "menší než"); `gte.file` and `lte.numeric` get the same wording fix. `alpha_dash` loses the claim that Czech letters are not supported: the rule accepts them unless it is given `ascii`.
- **docs/i18n.md:** the PHP helper `langText()` returns unescaped text, so print it with `{{ }}`. Only `catalog.po` is checked strictly at build: `translations:compile` drops fuzzy entries of `laravel.po` and accepts an incomplete one. The example of adding a locale uses `de_DE`, because `texts:locale:add` refuses a PO file that already exists.

Migration: take the listed files. A project test that asserts one of the changed Czech messages must expect the new wording.

### 2026-12-08: Czech plurals have their 2-4 form (lsr/text-catalog 0.5)

Affects: `laravel-cms`, `laravel-filament`, `laravel-inertia`, `laravel-inertia-filament`, `laravel-lunar` with the i18n addon / addon parts `addons/i18n/core` (`merge/composer.json`: `lsr/text-catalog ^0.5`; `docs/i18n.md`; `tests/Feature/Addons/I18n/{FixtureCatalog,CatalogRenderingTest}.php`), `addons/i18n/cms` (`resources/text-catalog/admin/{publish,sharedBlocks}.neon`, `lang/gettext/{cs_CZ,en_US}/LC_MESSAGES/catalog.po`)

A plural in the NEON copy takes the CLDR forms the source language needs next to `one` and `plural`. Czech adds `few` for 2-4, so Blade and PHP render "2 stránky" instead of "2 stránek": `lsr/text-catalog` 0.5 fills the Czech PO per form and warns at `texts:cache:compile` about a plural without one. This lifts the known limit of the CMS admin entry below: `admin.publish.change.revisions` and `admin.sharedBlocks.table.pages` drop their count-neutral wording ("revizí: 3", "Stránek: 3") for counted forms. The Vue side (`lsr-text-catalog` 0.3) follows in its own entry once pnpm's one-day release age admits it.

Migration: require `lsr/text-catalog ^0.5`, then add a `few` leaf to each Czech plural that `texts:cache:compile` names and recompile; the CMS takes the two NEON files and both `catalog.po` files. A plural copy reworded to avoid counts 2-4 can return to counted forms.

### 2026-12-08: The CMS admin speaks Czech and English from the text catalog

Affects: `laravel-cms` / addon part `addons/i18n/cms` (new, laravel-cms only: `resources/text-catalog/admin/*.neon`, `problems.neon`, `forms.neon`, `lang/gettext/{cs_CZ,en_US}/LC_MESSAGES/catalog.po`, `lang/gettext/en_US/LC_MESSAGES/laravel.po`, `lang/locales.json` gains `en_US`; `addons/i18n.json`), `laravel/cms` (`app/Domain/Cms/Message.php`, `app/Infrastructure/Localization/MessageText.php`, the domain exceptions, enums and handlers that carried English text, every file under `app/Infrastructure/Filament/`, `app/Infrastructure/Cms/{AutoPublishSite,PublishNotifications}.php`, `app/Infrastructure/Http/{FormResponder,Controllers/ExportController,Requests/SubmitContactFormRequest,Requests/PublishCallbackRequest}.php`, `app/Infrastructure/Mail/ContactFormMail.php`, `app/Infrastructure/Models/{Publish,PageRevision}.php`, `database/migrations/2026_12_08_000002_add_publish_message_key.php`, `resources/views/`, `docs/forms.md`, `README.md`, the tests; removed: `lang/{cs,en}/forms.php`)

Step 4 of the admin localisation (`docs/plan/cms-admin-localisation.md` in esoul-infrastructure). Every text of the admin, the domain problems it shows and the form answers to visitors is now catalog copy, written in Czech and translated into English. The admin runs in the language its user picks (step 0). How it works:
- **Domain text:** `App\Domain` holds no copy. Problems, refusals and the notes of a publish are `Message`s (a catalog key and its values), rendered at the edge. A problem with a place is rendered whole through `problems.located`. Domain enums give `textKey()` instead of `label()`.
- **Publish notes:** a publish stores its note as `message_key` and `message_values`, so it reads in each reader's language. `message` keeps the publisher's own output.
- **Export:** `problems` in the export answer stay strings, in the language of the request.
- **Forms:** a form answer to a visitor in a language the catalog does not list now comes in the catalog's default language (Czech), no longer in `APP_FALLBACK_LOCALE`.

Migration:
- Take the files and run the migration.
- Code that read `->problems` as strings, `getMessage()` of `PageRevisionNotRestorable`, or `label()` of `RevisionStatus`, `RevisionSource`, `PublishStatus` or `FormMailStatus` renders them through `MessageText::lines()`, `MessageText::render($e->problem)` or `langText($x->textKey())`.
- `lang/<language>/forms.php` of a project's own languages move into a catalog locale of that language. That locale is the whole catalog, so a site language other than `cs` and `en` costs a full translation (`docs/forms.md`).
- A project's own block types may set `labelKey` and `hintKey` on `BlockType` and `BlockField`; without them the admin shows the headline of the name.
- Known limit of `lsr/text-catalog` 0.4: a plural in the Czech source has only `one` and `plural`, so the copy avoids a count that needs the 2-4 form.

### 2026-12-08: laravel-cms always carries the i18n addon

Affects: `laravel-cms` (`variants/laravel-cms.json`: `"addons": ["i18n"]`, so every build applies the layers of `addons/i18n/core`) / `laravel/cms` (removed: `lang/cs/validation.php`; `docs/forms.md`, `tests/Feature/Cms/FormsTest.php`)

Step 3 of the admin localisation (option (c) of `docs/plan/cms-admin-localisation.md` in esoul-infrastructure). The CMS gets the text catalog in every build: `lsr/text-catalog`, `lsr/translations`, `lang/locales.json`, the `laravel` gettext domain, `langText()` and `langHtmlText()`, and the compiles in the image, in the Jenkinsfile and in CI. Its `.esoul/template.json` lists `i18n` among the `addons`. Nothing in `laravel/cms` uses the catalog yet: moving the admin copy into NEON is the next step, and it will rely on this one.

The form endpoint's Czech validation errors now come from the addon's `laravel.po`, which serves Laravel's validation messages for every locale in `lang/locales.json`. The partial `lang/cs/validation.php` no longer had any effect, so it was removed. The Czech errors now read, for example, `E-mail není platný formát.` and `Jméno musí být vyplněno.`.

Migration: from an `app-templates` checkout at this commit or later, run `bin/templates addon:apply i18n <project>`. It adds the catalog to the project and lists the addon in `.esoul/template.json`, then runs `composer update` for the new packages and `esoul-guidelines sync` (it adds `package/i18n`). Run `php artisan translations:compile` and `php artisan texts:cache:compile` once and commit the PO files they write under `lang/gettext`. The release image needs the `php-fpm-laravel` base with `ext-gettext` for the default `native` driver; `TRANSLATIONS_DRIVER=php` works without it. Delete `lang/cs/validation.php`, or move its wording into `lang/gettext/cs_CZ/LC_MESSAGES/laravel.po`. Take `docs/forms.md`, and in your tests expect the PO's wording for the validation errors. A project that already took the addon: only the `laravel/cms` files.

### 2026-12-08: The i18n addon's PHP part works without Inertia

Affects: addon `i18n` / layers `addons/i18n/core` (`app/Infrastructure/Localization/helpers.php`, `composer.json` `autoload.files`, `config/text-catalog.php`, `app/Infrastructure/Http/Middleware/SetLocale.php`, `docs/i18n.md`, `tests/Feature/Addons/I18n/{CatalogRenderingTest,LocalizedPages}.php`), `addons/i18n/vue` (`app/Infrastructure/Localization/LocaleProps.php`, `resources/text-catalog/welcome.neon`, `tests/Feature/Addons/I18n/SetLocaleMiddlewareTest.php`, the `inertia-shared-props` insert, all moved from `core`)

`addons/i18n/core` no longer needs Inertia or a JS build, so `addons/i18n.json` declares `laravel-cms` and `laravel-filament` with `core` alone. The Inertia pieces moved to `vue`, which every variant with Inertia applies together with `core`: the shared `locale` prop, its insert and test, and the starter `welcome.neon`. A project with the addon gets the same files there as before, apart from these changes:
- `langText()` and `langHtmlText()` are global PHP helpers, loaded through Composer's `autoload.files`, for code outside Blade. They call `TextTranslator`, and `langHtmlText()` returns an `HtmlString`.
- `text-catalog.frontend_directory` is null when the project has no `resources/js/i18n`, so a project without the Vue part compiles no TypeScript modules.
- `LocalizedPages` no longer registers the Inertia test route; `SetLocaleMiddlewareTest` registers it itself.

Migration: take `app/Infrastructure/Localization/helpers.php`, add it to `autoload.files` in `composer.json` and run `composer dump-autoload`. Take the `frontend_directory` line of `config/text-catalog.php`, `docs/i18n.md` and the two test files. Nothing else changes in a project that has the addon.

### 2026-12-08: A variant can carry addons

Affects: the builder (`bin/templates build`, `publish`, `list`, `variants --json`, `addons --json`; the optional `addons` key of `variants/*.json`) and the `Jenkinsfile`; no layer.

`"addons": ["<name>"]` in a variant's manifest names addons of this repository that every build of the variant applies after its layers, exactly as `--addon` does, and records in `.esoul/template.json`. Each one must declare the variant. `build --addon` refuses an addon the variant already carries and applies the carried ones first. `variants --json` gives the variant the `extraPrepareCommands` of the addons it carries, and `addons --json` lists those variants under `carriedBy`. The `Jenkinsfile` checks a carried addon in `Check <variant>` and gives it no separate `Check <variant> + <addon>` stage. An addon stage on such a variant runs the carried addons' compiles first. README, "Addons a variant carries".

Migration: none.

### 2026-12-08: The Filament panel runs in the language each user picks

Affects: `laravel-filament`, `laravel-inertia-filament`, `laravel-cms` / `laravel/filament` (`app/Domain/Providers/Filament/AdminPanelProvider.php`, `app/Infrastructure/Filament/PanelLanguage.php`, `app/Infrastructure/Http/Middleware/SetPanelLanguage.php`, `app/Infrastructure/Models/User.php`, `config/admin.php`, `database/migrations/0001_01_01_000005_add_locale_to_users_table.php`, `.env.example`, `README.md`, `tests/Feature/AdminPanelLanguageTest.php`), `laravel/cms` (`app/Infrastructure/Models/User.php`, the `@property` only); addon `i18n` / `addons/i18n/core` (`docs/i18n.md`)

Step 0 of the admin localisation (option (c) of `docs/plan/cms-admin-localisation.md` in esoul-infrastructure). The user menu of the panel lists the languages of the new `ADMIN_LOCALES` (`config/admin.php`, `.env.example` `en,cs`) by their own names. A pick is stored in the new nullable `users.locale`. The panel middleware `SetPanelLanguage`, also persistent for Livewire's requests, runs the panel in it. Without a choice, or with one the list no longer holds, the panel stays in `APP_LOCALE`. Filament's own interface follows from Filament's translation files. The project's own panel text stays as it is; moving it into the text catalog is a later step.

Migration: take the listed files and run the migration. In `AdminPanelProvider`, add `SetPanelLanguage` to `->middleware()` after `SubstituteBindings`, `->persistentMiddleware([SetPanelLanguage::class])` and `->userMenuItems(PanelLanguage::menuItems())`. Set `ADMIN_LOCALES` in every environment (a Czech client's project: `APP_LOCALE=cs`, `ADMIN_LOCALES=cs,en`); without it the panel stays in `APP_LOCALE` and the menu offers no languages.

### 2026-12-08: CMS rollback: an unknown outcome pauses, the release decides what ends a rollback

Affects: `laravel-cms` / `laravel/cms` (`app/Domain/Cms/{PublishStatus,RollbackRefusal}.php`, `app/Domain/CQRS/Cms/CurrentPublish.php`, `app/Domain/CQRS/Command/Cms/RollBackSiteCommandHandler.php`, `app/Infrastructure/Filament/{RollbackNotice,Pages/PublishWebsite}.php`, `app/Infrastructure/Console/Commands/PrunePublicMedia.php`, `README.md`, `tests/Feature/Cms/{RollbackTest,PrunePublicMediaTest}.php`)

Fixes from a second review of the admin rollback:
- **Unknown outcome:** a rollback whose answer was lost, and whose release the publisher cannot name, is recorded with the new status `unknown`. It pauses automatic publishing like a rollback, and the banner asks the administrator to check the site.
- **Pause always written:** the pause is written by a query, so a resume during the switch can no longer leave a fresh rollback unpaused.
- **What ends a rollback:** a build ends a rollback only when it installs a newer release than the one the rollback left. A late or repeated start report of an older build no longer ends it, and a publish started while the rollback was being recorded ends it once installed.
- **Media prune:** nothing is pruned from a site that may serve a release whose build the history does not hold.
- **Banner test:** a test shows that the banner escapes the site name.

Migration: take the listed files from the template. Code that matches on `PublishStatus` handles `unknown`, and `isFinished()` is true for it.

### 2026-12-08: The CMS asks the publisher which release a site serves

Affects: `laravel-cms` / `laravel/cms` (`app/Application/Contract/Cms/SiteRollback.php`, `app/Infrastructure/Cms/PublisherClient.php`, `app/Domain/CQRS/Command/Cms/RollBackSiteCommandHandler.php`, `README.md`, `tests/Feature/Cms/RollbackTest.php`), `astro-cms` / `astro-cms/root` (`docs/contract.md`)

After a rollback whose answer was lost, the CMS asks the site's publisher `GET /release`, on the project network with the site's publisher token. Before, it read the site's public `/.well-known/release`. A staging site behind basic auth answered that with `401`, so its rollback was always recorded as failed and automatic publishing did not pause.

Migration: take the listed files from the template, with a publisher that has `GET /release` (the entry "The publisher names the live release"). In a custom `SiteRollback`, `servedRelease()` takes the site key instead of the site URL.

### 2026-12-08: The publisher names the live release

Affects: `astro-cms-frontend` / `astro/cms-client` (`publisher/rollback.go`, `publisher/api.go`, `publisher/config.go`, `publisher/rollback_test.go`, `publisher/helpers_test.go`, `README.md`), `astro-cms` / `astro-cms/root` (`docs/contract.md`)

`GET /release` of the publisher (bearer `PUBLISHER_TOKEN`, project network only) answers `{"current": "r…"}`, the release the site
serves, or `null` before the first one. The CMS asks it after a rollback whose answer was lost: on a staging site behind basic auth,
`/.well-known/release` of the site answers `401`. `PUBLISHER_SITE_ROOT` (default `/site`) is the release layout, as for the build.

Migration: copy `publisher/` from the template and redeploy the publisher image.

### 2026-12-08: CMS rollback: lost answers, one lock with automatic publishing, the media of kept releases

Affects: `laravel-cms` / `laravel/cms` (new: `app/Application/Cms/SitePublishLock.php`, `database/factories/PublishFactory.php`; changed: `RollBackSiteCommandHandler`, `SiteRollback`, `PublisherClient`, `AutoPublishSite`, `PrunePublicMedia`, `PublishWebsite`, `Publish`, `README.md`, `tests/Feature/Cms/{RollbackTest,PrunePublicMediaTest}.php`), `astro-cms` / `astro-cms/root` (`docs/contract.md`)

Fixes from a project review of the admin rollback:
- **Lost answer:** when the publisher's answer to a rollback is lost, the site's `/.well-known/release` decides. If the site serves the release, the rollback is recorded and automatic publishing pauses; otherwise the failure says whether the release could be read.
- **One transaction:** the rollback row and the pause are written in one transaction.
- **One lock:** a rollback and an automatic publish of the same site share a lock (`SitePublishLock`), so an automatic publish no longer starts between the switch and the pause. A rollback that cannot get the lock within 15 s is refused as busy.
- **Resume publishing:** the dialog always lists the sites it resumes, and only the confirmed sites that are still paused are resumed.
- **Status:** a failed build before a rollback no longer shows the site as failed.
- **Media prune:** the prune keeps the files of every release the publisher keeps (the newest three, the active and the previous one), so a rollback never lands on missing images.
- **Tests:** they build publishes with the new `PublishFactory`.

Migration: take the listed files from the template. A custom `SiteRollback` implements `servedRelease()`.

### 2026-12-08: Roll a site back from the CMS admin, and pause automatic publishing after it

Affects: `laravel-cms` / `laravel/cms` (new: `app/Application/Contract/Cms/SiteRollback.php`, `app/Domain/Cms/{RollbackRefused,RollbackRefusal}.php`, `app/Domain/CQRS/Command/Cms/{RollBackSite,ResumeAutoPublish}Command{,Handler}.php`, `app/Infrastructure/Filament/RollbackNotice.php`, `resources/views/filament/cms/rollback-banner.blade.php`, `database/migrations/2026_12_08_000001_add_site_rollbacks.php`, `tests/Feature/Cms/RollbackTest.php`; changed: `PublisherClient`, `CurrentPublish`, `PublishTrigger`, `Publish`, `Site`, `QueueAutoPublish`, `AutoPublishSite`, `PublishWebsite`, `PrunePublicMedia`, the publish overview and changes queries, `CmsServiceProvider`, `README.md`, `tests/Feature/Cms/ScopedSiteModeTest.php`), `astro-cms` / `astro-cms/root` (`docs/contract.md`)

ADR-0010 Decision 7, the admin's part. With the publisher (`CMS_BUILD_TRIGGER=publisher`), an administrator rolls a site back from the Publish page: **Roll back to this release** on a successful build of the history, after a confirmation, calls the publisher's `POST /rollbacks {to}` with the site's publisher token.
- **History:** each attempt is a row of the history, with the trigger `rollback`, who, when, from → to (`previous_release` → `release`) and the result.
- **Refusals:** a busy publisher (409: a build runs or a publish waits) and a release the site no longer has (422) are told to the administrator.
- **Pause:** after a successful rollback, automatic publishing of the site is paused. Saves are recorded as unpublished changes but publish nothing. A banner above every admin page, and the site's section on the Publish page, names the release, until **Resume publishing** (administrators) ends the pause and publishes the current content. With `DEPLOY_SCHEME=manual` the banner warns that the next publish replaces the rollback. A successful build after the rollback ends it.
- **What the site serves:** the Publish page's status, the unpublished changes and the media prune follow the release the site serves (`CurrentPublish::live()`), not the newest build.

Migration: take the listed files from the template and run the migration (`publishes.previous_release`, `sites.auto_publish_paused`). A project that overrides `PublishWebsite`, `QueueAutoPublish`, `AutoPublishSite` or `CurrentPublish` carries the changes over. `CurrentPublish::lastSuccessful()` no longer counts rollback rows; code that means "what the site serves" calls `live()`.

### 2026-12-08: A deploy ends a rollback, a restart keeps it

Affects: `astro-cms-frontend` / `astro/cms-client` (`publisher/publisher.go`, `publisher/config.go`, `publisher/rollback.go`, `publisher/rollback_test.go`, `publisher/helpers_test.go`, `README.md`), `astro-cms` / `astro-cms/root` (`docs/contract.md`)

A redeploy of the same image on a rolled back site built nothing at start, so the stack's post-deploy hook, which waits for a release
of the deployed commit, failed the deploy. The publisher now tells a restart from a deploy by its container (the hostname, the
container's id in Docker): a restart of the same container (a crash, a host reboot) keeps the rollback, and every deploy creates a new
container, which builds at start and so ends it. The test of the restart cases goes through the state file.

Migration: copy `publisher/` from the template and redeploy the publisher image. A stack that sets `hostname:` on the publisher
would make every deploy look like a restart: leave it unset.

### 2026-12-08: A restart of the publisher keeps a rollback

Affects: `astro-cms-frontend` / `astro/cms-client` (`publisher/publisher.go`, `publisher/rollback.go`, `publisher/rollback_test.go`, `README.md`), `astro-cms` / `astro-cms/root` (`docs/contract.md`, `README.md`)

The build at start undid a rollback when the same publisher image restarted (a crash, a host reboot). The publisher now records which
image rolled the site back, or found it rolled back, and a restart of that image builds nothing; a deploy of another image still
builds at start. The build at start of the image that installed the live release also checks that the site still serves it, so a
rollback a person made on the server survives a restart too. The docs name the default target of `POST /rollbacks` exactly (the
release that was live before the current one), and both READMEs name `POST /rollbacks` instead of `rollbackStaticSite` for the files.

Migration: copy `publisher/` from the template and redeploy the publisher image.

### 2026-12-08: CMS tests from a third project review

Affects: `laravel-cms` / `laravel/cms` (`tests/Feature/Cms/FormsAdminTest.php`, `tests/Feature/Cms/SharedBlockTest.php`)

The form submission scope test now checks the second member's list against a submission of the other site that still exists. The test that compared the generated SQL of a shared-block delete is removed: the testing guideline proves concurrency by design and review, and the delete's locking order is documented in `DeleteSharedBlockCommandHandler`.

Migration: take the two test files from the template.
### 2026-12-08: The publisher rolls a site back, and its guards leave a rolled back site alone

Affects: `astro-cms-frontend` / `astro/cms-client` (`publisher/rollback.go`, `publisher/publisher.go`, `publisher/api.go`, `publisher/rollback_test.go`, `scripts/publish-build.sh`, `README.md`), `astro-cms` / `astro-cms/root` (`docs/contract.md`)

`/site` belongs to the publisher's user, so Jenkins' `rollbackStaticSite` cannot switch it (ADR-0010, Decision 7). The publisher now
answers `POST /rollbacks` (`{"to": "<release>"}`, default the release before the live one): `200 {previous, current}`, `409` while a
build runs or a publish waits, `422` for a release the site does not have. With `PUBLISHER_INCREMENTAL=1` the nightly forced build and
the comparison run only while the site serves the release the publisher installed: after a rollback, through the API or by a person
on the server, they wait for the next publish instead of undoing it or logging a false difference.

Migration: copy `publisher/` and `scripts/publish-build.sh` from the template and redeploy the publisher image. The CMS can offer the
rollback in its admin through `POST /rollbacks`; until then a person rolls back on the server as the publisher's user (the
static-publisher README of esoul-infrastructure).

### 2026-12-08: CMS fixes from a second project review: shared-block delete, last failed publish try, migration rerun

Affects: `laravel-cms` / `laravel/cms` (`app/Domain/CQRS/Command/Cms/DeleteSharedBlockCommandHandler.php`, `app/Infrastructure/Cms/AutoPublishSite.php`, `database/migrations/2026_12_07_000002_move_content_onto_sites.php`, `.env.example`, `README.md`, tests)

- **Deleting a shared block** reads the block's translation key before its transaction. The first read inside the transaction is now the lock of every variant. Under REPEATABLE READ (MySQL, MariaDB) the earlier plain read fixed the snapshot, so a page saved while the delete waited for the lock was not seen as using the block, and the variant it needed was deleted.
- **Automatic publishing:** a change saved while the publisher refused the last try is no longer ended with the burst that gave up. It starts a burst of its own, which its job publishes.
- **Site data migration:** run again after a rollback of only that migration, it places the pages that the single-site CMS wrote during the rollback (pages without a language) on the site again.
- `CMS_AUTO_PUBLISH_DEBOUNCE` and `CMS_AUTO_PUBLISH_MAX_WAIT` are documented as positive integers, which is what is accepted.
- The tests check access to form submissions with two members, and no longer compare the text of error messages.

Migration: take the listed files from the template. Call `DeleteSharedBlockCommand` outside of any other database transaction, as the admin does.

### 2026-12-08: Publisher builds keep CMS images in Astro's image cache

Affects: `astro-cms-frontend` / `astro/cms-client` (`publisher/gateway.go`, `publisher/gateway_test.go`), `astro-cms` / `astro-cms/root` (`docs/contract.md`)

The publisher's gateway serves `/_cms/<name>` with `Cache-Control: public, max-age=31536000, immutable` and `ETag: "<name>"` (the name is
the content's hash) instead of `Last-Modified` from the file's mtime. The CMS touches every media file it exports, so a site that
optimizes CMS images with `astro:assets` revalidated them on each publish, got them again and encoded every AVIF/WebP variant anew. Warm
publishes now reuse the cache.

Migration: copy `publisher/gateway.go` and `publisher/gateway_test.go` from the template and redeploy the publisher image. The first
publish after it fetches each image once more (the cache entries of the old gateway carry no ETag); later publishes reuse them.

### 2026-12-08: CMS fixes from a project review: auto-publish races, form access, origins, migration rerun

Affects: `laravel-cms` / `laravel/cms`

Fixes found by a review of a project built from the template:
- **Automatic publishing.** Each burst has an identity: a failure or an end of an older burst no longer counts on a newer one. Burst state is changed only under its lock. A finished burst leaves a marker, so a duplicate job neither starts the tries again nor notifies twice. The pause after a failed try holds for every copy of the job. The job's retry window grows with `CMS_AUTO_PUBLISH_MAX_WAIT`, so a long debounce no longer lets it expire before its first run.
- **Form submissions.** In the `shared` mode a site member now reads only the form submissions of their own sites; before, they read those of every site.
- **CMS tokens.** The token of site `0123` no longer runs under site `123` (exact key match).
- **Form origins.** A site URL with the default port (`https://b.example:443`) now matches the origin the browser sends (`https://b.example`), so its posts reach its own recipients.
- **Pages.** A page whose language or sites change without new blocks is checked against its stored shared blocks.
- **Shared blocks.** Concurrent deletes of two variants can no longer remove the last one a page needs. Restoring a revision refreshes the open edit form, so a later Save no longer overwrites the restore.
- **Site data migration.** `2026_12_07_000002_move_content_onto_sites` run again after a rollback of only that migration keeps a deleted site's submissions without a site and keeps the existing site's default language.

Migration: take the layer's files from the template. A project that overrides any of these must carry the changes over:
- `AutoPublishBurst`: `failedOnce()` takes a third argument `array $backoff` and returns `?AutoPublishBurst`, and the constructor has a new first argument `string $id`. A burst cached before the upgrade still reads.
- `EditSharedBlock` / `SharedBlockRevisionsRelationManager`: the `REVISION_RESTORED` event and its listener.
- `FormSubmissionResource`: the `CmsAdmin::scopeByMemberSites()` query.

Site URLs or extra origins that differ only by a default port now collide and are refused, like any duplicate origin. A page save that changes only the language or the sites is now refused when a stored shared block has no variant for the new language or site.

### 2026-12-08: Publisher gateway and export checks from a project review

Affects: `astro-cms-frontend` / `astro/cms-client` (`publisher/gateway.go`, `publisher/fastcgi.go`, `scripts/publish-build.sh`, `src/lib/cms/schema.ts`), `astro-cms` / `astro-cms/root` (`docs/contract.md`)

Fixes found by the review of a project built from the template. The publisher's gateway forwards no header of one connection (RFC
9110, 7.6.1: the fixed ones and those that `Connection` names) in either direction, and a CGI `Status` of white space only is an
error instead of a crash. `publish-build.sh --compare` reads the export from `CMS_CACHE_DIR` like the build. The export check lets a
home page take any slug (it is rendered at its language's root) and rejects a page slugged `index`, whose Markdown would be the home
page's `index.md`; `docs/contract.md` lists the reserved slugs.

Migration: copy `publisher/gateway.go`, `publisher/fastcgi.go`, `scripts/publish-build.sh` and `src/lib/cms/schema.ts` from the
template (with `publisher/gateway_test.go`, `publisher/fastcgi_test.go` and `src/lib/cms/schema.test.ts`). A page slugged `index`
other than a home page now fails the build: rename it in the CMS.

### 2026-12-08: The i18n language switch passes PHPStan 2.4

Affects: `laravel-inertia`, `laravel-inertia-filament`, `laravel-lunar` with the `i18n` addon / `addons/i18n/core` (`app/Infrastructure/Http/Controllers/LocaleController.php`)

`LocaleController` returns early when there is no referer instead of testing a `Request` that cannot be null, which PHPStan 2.4 reports as `identical.alwaysFalse`. Behaviour is unchanged.

Migration: a project with the `i18n` addon takes the file, or removes the `$page === null` test itself once it updates to PHPStan 2.4.

### 2026-12-08: The CMS docs describe publishing through the publisher

Affects: `astro-cms` / `astro-cms/root` (`README.md`, `docker/nginx.example`), `laravel-cms` / `laravel/cms` (`README.md`, `docs/forms.md`), `astro-cms-frontend` / `astro/cms-client` (`.env.example`, `README.md`)

The monorepo README's "Publish flow" now describes the publisher (`DEPLOY_SCHEME` auto and manual, what the editor sees, failures, rollback, sites and their `CMS_SITE_<KEY>_*` tokens) instead of the Jenkins job; the Jenkins publish is the new subsection "Jenkins fallback", and the section "Publisher and project network" is folded into "Publish flow". The setup checklist names the site tokens and the manifest keys. `docker/nginx.example` refuses `/cms-api/` and serves `site/current`. The texts that put the build agent in `CMS_API_ALLOWED_IPS` or named `CMS_EXPORT_TOKEN` now say that the allowlist stays empty and name the site's export token.

Migration: none for the code. A project that has moved to the publisher takes the README text and the `/cms-api/` refusal of `docker/nginx.example`; a project on the Jenkins fallback keeps routing `/cms-api/`.

### 2026-12-07: Incremental publisher builds behind `PUBLISHER_INCREMENTAL`

Affects: `astro-cms-frontend` / `astro/cms-client` (`astro.config.mjs`, `src/lib/cms/site.ts`, `src/pages/[...slug].astro`, `src/pages/[...slug].md.ts`, `scripts/publish-build.sh`, `publisher/`, `README.md`)

With `PUBLISHER_INCREMENTAL=1` the publisher builds with Astro's `experimental.incrementalBuild` (ADR-0010, Decision 10): each page and Markdown version returns a cache key (the digest of its export entry and a hash of everything else it renders), so a publish renders only what changed. The build at start and one build every `PUBLISHER_FORCE_INTERVAL` (24 h) are forced, and when idle the publisher compares each new incremental release, at most every `PUBLISHER_COMPARE_INTERVAL` (7 days), with a forced build of the same content (`publish-build.sh --compare`); a difference is logged as an error and forces the next build. Off by default.

Migration: none required (off by default). A project that took the publisher takes the files above; a site turns it on with `PUBLISHER_INCREMENTAL=1` in its manifest's `env`.
### 2026-12-07: The CMS publishes every change with DEPLOY_SCHEME=auto

Affects: `laravel-cms` / `laravel/cms` (new: `app/Infrastructure/Cms/{AutoPublishSite,AutoPublishBurst,QueueAutoPublish,PublishNotifications}.php`, `app/Application/Cms/{SitesChanged,PublishFinished}.php`, `app/Domain/Cms/{DeployScheme,PublishTrigger}.php`, `app/Domain/CQRS/Command/Cms/RecordStartPublishCommand*.php`, `app/Infrastructure/Http/{Controllers/PublisherStartController,Requests/PublisherStartRequest}.php`, the migration `2026_12_07_000005_add_publish_trigger_and_notifications.php`, `docker/production/supervisor-queue-worker.conf`, `tests/Feature/Cms/AutoPublishTest.php`; changed: `ContentChanges`, `CmsSettings`, `CmsServiceProvider`, `BuildTrigger` and its clients, the publish commands, `Publish`, `PublishWebsite`, the page, shared block and settings pages, `routes/cms-api.php`, `config/cms.php`, `.env.example`, `README.md`); `astro-cms` / `astro-cms/root` (`docs/contract.md` sections 2 and 3)

`DEPLOY_SCHEME=auto`, the default of new projects, publishes every accepted content change of a site a few seconds after the last one (ADR-0010 Decision 9): debounce `CMS_AUTO_PUBLISH_DEBOUNCE` (3 s), longest wait `CMS_AUTO_PUBLISH_MAX_WAIT` (30 s), trigger `auto`, no publish when the site already has the content or a build in progress is taking it, one publish per burst across several workers (a lock per site), a new burst measured from the change that arrived during the previous publish, a `sync` queue that publishes at once without debounce or retries (the debounce needs a real queue), the change announced and its job queued only after the commit, the export hash deciding when the cache lost the pending change, the live release the newest by its name, "Saved. Publishing…" only when the save changed what a site shows, a repeated callback notifying once, database notifications for "live", "failed" and content that cannot be published, retries of an unreachable publisher. The Publish page shows each site's state and **Rebuild now**; publishes record their trigger (`auto`, `manual`, `start`), and `POST /cms-api/v1/publishes` records a publisher's start build. The queue worker polls every second. `auto` with `CMS_BUILD_TRIGGER=jenkins` stops the application.

Migration: take the layer's files from the template and run `php artisan migrate` (it creates `notifications` when missing). A project that keeps the Publish button, or still uses Jenkins, sets `DEPLOY_SCHEME=manual`; with the publisher, `auto` needs the queue worker running. Code that implements `BuildTrigger` takes the `PublishTrigger` in `triggerBuild()`; `StartPublishCommand` takes an optional user and trigger.

### 2026-12-07: The CMS frontend on contract v2: one site, its languages and fallback pages

Affects: `astro-cms-frontend` / `astro/cms-client` (`src/lib/cms/schema.ts`, `routes.ts`, `site.ts`, `loader.ts`, `client.ts`, `env.ts`, `sitemap.ts`, `markdown.ts`, `integration.ts`, `src/content.config.ts`, `src/i18n/`, `src/pages/[...slug].astro`, `[...slug].md.ts`, `404.astro`, `[locale]/404.astro`, `llms.txt.ts`, `src/components/SiteFrame.astro`, `Header.astro`, `NotFound.astro`, `Blocks.astro`, `scripts/verify-extra.mjs`, `contract/`, `src/lib/cms/fixture.json`, `e2e/cms.spec.ts`, `astro.config.mjs`, `.env.example`, `README.md`); `astro-static` / `astro/static` (`src/layouts/BaseLayout.astro`, `src/lib/site-pages.ts`, `src/pages/index.astro`, `src/pages/404.astro`, `src/lib/seo/llms.ts`, `scripts/verify-dist.mjs`, `e2e/serve.mjs`); `astro-cms` / `astro-cms/root` (`docs/contract.md` v2, `README.md`)

The frontend accepts only contract v2 (ADR-0011 and ADR-0012 of esoul-infrastructure): the export of one site (`site`, checked against `SITE_KEY` when set) with its languages (`locales[]`, settings per language) and pages per language (`translationKey`, `inMenu`, `fallback`). The default language is at the root and every other one under `/<code>/`; one routes module (`src/lib/cms/routes.ts`) gives the URLs, the menu (pages with `inMenu`), the language switcher, `hreflang` with `x-default`, canonical links, Markdown versions, sitemap alternates and `llms.txt` grouped by language. A page shown in place of a missing translation keeps its language's interface, marks its content with `lang`, shows a notice and names the original as canonical, and stays out of `hreflang`, the sitemap and `llms.txt`. Interface texts are typed dictionaries per language (`src/i18n/`); a language without one fails the build. Each language has its 404 page (`/<code>/404.html`). `astro/static`: `BaseLayout` takes `lang` (no more hard-coded `en`), `canonicalPath`, `alternates` and `skipLabel`, `llms.txt` can group pages by section, and `verify-dist` treats `<prefix>/404` as an error page and keeps pages whose canonical is another page out of the sitemap and `llms.txt`.

Migration: an `astro-cms-frontend` project moves together with its backend, in the same template update (contract v2 needs the `laravel-cms` exporter v2): take the files listed above from the template, keep your own components and texts, add `src/i18n/<code>.ts` for each language of your site and run `pnpm contract:sync`. An `astro-static` project passes `lang` to `BaseLayout` (`siteLocale` of `src/lib/site-pages.ts`) on every page and takes `scripts/verify-dist.mjs`, `src/lib/seo/llms.ts` and `e2e/serve.mjs`.

### 2026-12-07: The CMS frontend deploys its publisher (astroPipeline publisher mode)

Affects: `astro-cms-frontend` / `astro/cms-client` (`Jenkinsfile`, `Dockerfile` comment, `README.md`), `variants/astro-cms-frontend.json` (description)

The `Jenkinsfile` calls `astroPipeline` with `mode: 'publisher'` (jenkins-libraries `4bbe547`): every build checks the fixture without credentials, and a deploy branch builds `publisher/Dockerfile` with the commit as `GIT_COMMIT`, pushes it and deploys the `static-publisher` stack, whose hook waits for the release of that commit. A publish of the CMS no longer reaches Jenkins. `mode: 'image'` in the same file stays the Jenkins fallback (`CMS_BUILD_TRIGGER=jenkins`, `static-image` stack, the root `Dockerfile`).

Migration: change `mode: 'image'` to `mode: 'publisher'` in the `Jenkinsfile` only together with the move of the site to the publisher (its manifest to `static-publisher` and the backend to `CMS_BUILD_TRIGGER=publisher`, ADR-0010 Migration); until then keep `mode: 'image'`. Take the README's "Delivery" text.

### 2026-12-07: The CMS publisher: a Go listener that builds and installs the site on publish

Affects: `astro-cms-frontend` / `astro/cms-client` (new `publisher/` with its `Dockerfile`, new `scripts/publish-build.sh`, `README.md`); `astro-cms` / `astro-cms/root` (`README.md`, `docs/contract.md` section 7 "Publisher API")

The frontend ships the publisher of ADR-0010 (esoul-infrastructure): a static Go binary, process 1 of its own image (`publisher/Dockerfile`, built from the repository root), that idles at a few MB and, when the CMS posts `POST /publishes`, runs `scripts/publish-build.sh` (`astro build` from the export, read over FastCGI from the CMS container, `verify-dist`, `static-site-release.sh install`), then reports the release id and content hash back to the CMS. Publishes during a build are coalesced, the state survives restarts, a build over 10 minutes is killed, and the publisher builds the current content at start. The contract's new section 7 is the wire contract with the CMS. The `Jenkinsfile` and the root `Dockerfile` are unchanged until `astroPipeline` has its publisher mode, so nothing changes for a deployed site yet.

Migration: none required now. A project that will move to the publisher copies `publisher/` and `scripts/publish-build.sh` from the template and the "Publisher" section of `README.md`; the move itself (stack shape `static-publisher`, the CMS's `CMS_BUILD_TRIGGER=publisher`, the publisher mode of the `Jenkinsfile`) comes with the later entries of this programme.
### 2026-12-07: The CMS publishes through the site's publisher

Affects: `laravel-cms` / `laravel/cms` (new: `app/Infrastructure/Cms/PublisherClient.php`, `app/Application/Contract/Cms/CoalescingBuildTrigger.php`, `app/Domain/Cms/BuildTriggerKind.php`, the migration `2026_12_07_000004_rename_publish_build_columns.php`, `tests/Feature/Cms/PublisherTriggerTest.php`; changed: `BuildTrigger`, `JenkinsClient`, `CmsSettings`, `CmsServiceProvider`, the publish commands and handlers, `CurrentPublish`, `PublishOutcome`, `PublishCallbackRequest`, `Publish`, `PublishWebsite`, `config/cms.php`, `.env.example`, `README.md`, the publish tests)

The Publish button asks the site's publisher (ADR-0010 Decision 4): `CMS_BUILD_TRIGGER=publisher` is the default (`POST {CMS_PUBLISHER_URL}/publishes` with `CMS_SITE_<KEY>_PUBLISHER_TOKEN`), a publish may start while another one runs, the callback records the installed `release`, and the texts say "a few seconds". `CMS_BUILD_TRIGGER=jenkins` keeps the Jenkins job, one publish at a time. `publishes.jenkins_queue_url` and `jenkins_build_url` are renamed to `build_ref` and `build_url`, and `CMS_PUBLISH_TIMEOUT` defaults to 10 minutes.

Migration: take the layer's files from the template and run `php artisan migrate`. A project that stays on Jenkins until its publisher runs sets `CMS_BUILD_TRIGGER=jenkins` (and `CMS_PUBLISH_TIMEOUT=30` if its builds take longer than 10 minutes); one that moves sets `CMS_SITE_<KEY>_PUBLISHER_TOKEN` (= `PUBLISHER_TOKEN` of the publisher) and, off the default address, `CMS_PUBLISHER_URL`. Code that read `PublishOutcome::$queueUrl` reads `$buildRef`; a `BuildTrigger` of the project implements `triggerBuild(string $siteKey, int $publishId)` and returns `release` and `message` from `buildStatus()`.

### 2026-12-07: Translating in the CMS admin, forms in the page's language

Affects: `laravel-cms` / `laravel/cms` (new: `app/Infrastructure/Filament/Translations/`, `app/Infrastructure/Http/Middleware/UseFormLocale.php`, `lang/en/forms.php`, `lang/cs/{forms,validation}.php`, `tests/Feature/Cms/TranslationAdminTest.php`; changed: `PageResource`, `EditPage`, `SharedBlockResource`, `EditSharedBlock`, `SiteSettingResource`, `EditSiteSetting`, `FormSubmissionResource`, `FormOutcome`, `FormResponder`, `SubmitContactFormRequest`, `SubmitFormCommand`, `FormMessage`, `LastResortFile`, `FormSubmission`, `CmsServiceProvider`, `README.md`, `docs/forms.md`, the form and admin tests)

With more than one language the admin gets the translation UX of ADR-0012 Decision 5: a language switcher in the header of a page and a shared block (**Translate to …** creates the unpublished page; for a shared block it opens the create form filled with the default language's content, nothing is saved before the editor saves it), the default language's version beside a translation (only when it is on the site in view in the `scoped` mode), a **Languages** status column (languages per site: a page needs a translation only into a language that a site of it has next to its default), a **Needs translation in** filter, and site settings with a tab per language (the list shows one row per site). The form endpoint takes the page's language as `locale`, answers in it (messages in `lang/<language>/forms.php`, `cs` and `en` shipped) and records it on the submission. An unpublished translation shows as a draft (the site falls back there, so the filter keeps listing the page), a deleted page version is opened from the switcher, not translated again, and the contact e-mail offered in a failed answer is looked up in this order: the settings of the page's language (a language the site has), the settings of the site's default language, `CMS_FORMS_RECIPIENTS`.

Migration: take the layer's files from the template. `FormOutcome::message()` is removed (the texts are in `lang/<language>/forms.php`): project code that calls it must read `__("forms.outcomes.<code>", ['alternative' => …])` instead, passing `__('forms.alternative', ['contact' => $email])` or `''` as `FormResponder` does (else the text keeps a literal `:alternative`), and a project that changed the wording there moves it to the lang files. A custom `FormRecipients` implementation must accept the new optional `?string $locale = null` of `contact()` (the page's language; fall back to the default language's address when it has none); a project with other languages adds `lang/<language>/forms.php` (and `validation.php`) for them. Its frontend posts the page's language as `locale`.

### 2026-12-07: Shared blocks in the CMS

Affects: `laravel-cms` / `laravel/cms` (new: `app/Infrastructure/Models/{SharedBlock,SharedBlockRevision}.php`, `app/Domain/CQRS/Command/Cms/{Save,Delete}SharedBlockCommand*.php`, `app/Domain/Cms/InvalidSharedBlock.php`, `app/Infrastructure/Filament/Resources/SharedBlocks/`, the migration `2026_12_07_000003_create_shared_blocks_tables.php`, `tests/Feature/Cms/SharedBlockTest.php`; changed: `BlockCatalogue`, `BlockField`, `BlockFieldType`, `PageContent`, `PageBlocks`, `ExportContentQueryHandler`, `README.md`, the golden export and its tests); `astro-cms-frontend` / `astro/cms-client` (`contract/content-export.golden.json`, `src/lib/cms/fixture.json`, `e2e/cms.spec.ts`)

A shared block is a named list of blocks that pages of any site include with the new block type `shared` (ADR-0011 Decision 6), edited under **Shared blocks** with its own history. It has one variant per language linked by a translation key; the export inlines the variant in the page's language, else the default language's variant with `lang` on its blocks, so the content contract keeps its block types (an inlined block may carry the optional `lang`). A page includes a shared block only when one of these variants exists, a variant a page still needs is not deleted, and creating a deleted variant again brings it back. Saving a shared block changes every site that uses it, and in the `scoped` mode only a member of every site that uses it edits it.

Migration: take the layer's files from the template and run `php artisan migrate`. A project that added block types of its own keeps them: `BlockCatalogue::standard()` now ends with `shared`. A frontend takes the golden export and runs `pnpm contract:sync` (its sample content changed); it already renders an optional `lang` on a block as the `lang` attribute of its element.

### 2026-12-07: Installed agent skills are not linted or formatted

Affects: every variant with ESLint or Prettier / `astro/ssr`, `astro/static`, `astro/cms-client`, `laravel/inertia-vue`, `lsr/base` (`eslint.config.js`, `.prettierignore`)

`.agents/` and `.claude/` (where `npx skills add` installs a project's agent skills) and `.codex/` are excluded from ESLint and Prettier, and `skills-lock.json` from Prettier, so `eslint .` and `prettier --check .` no longer read the skills. The templates ship no stylelint.

Migration: add `.agents/`, `.claude/` and `.codex/` to the ignores of `eslint.config.js` and add `.agents`, `.claude`, `.codex` and `skills-lock.json` to `.prettierignore` (and to the ignores of stylelint, if the project added it).

### 2026-12-07: Sites and languages in the CMS, content contract v2

Affects: `laravel-cms` / `laravel/cms` (new: `app/Infrastructure/Models/{Site,SiteLocale,User}.php`, `app/Infrastructure/Models/Concerns/ReadsPlacement.php`, `app/Application/Cms/{CmsSettings,SiteSecrets}.php`, `app/Domain/Cms/{SiteMode,SiteVariable,SiteKey,ContentLocale,InvalidSiteLocales}.php`, `app/Domain/CQRS/Cms/Placement.php`, `app/Domain/CQRS/Command/Cms/SaveSiteLocalesCommand*.php`, `app/Infrastructure/Console/Commands/{CreateSite,CheckSiteMode}.php`, `app/Infrastructure/Filament/CmsAdmin.php`, `app/Infrastructure/Filament/Resources/Sites/`, two migrations `2026_12_07_*`, `tests/Support/Sites.php`; changed: the models, the export, the publish, change-tracking, form and admin classes, `config/cms.php`, `.env.example`, `README.md`, `docs/forms.md`, the golden export and the tests); `astro-cms-frontend` / `astro/cms-client` (`contract/content-export.golden.json`, the copy of the golden only); the README's slot table (`laravel/cms` owns `user-traits` and `user-interfaces`)

The CMS publishes one or more sites, each in one or more languages, with one site in one language as the N=1 case (ADR-0011 and ADR-0012 of esoul-infrastructure). `sites` (key, name, URL, other origins), `site_locales` (the languages of a site in order, the first the default, each with its home page; `pages.is_home` is gone), `page_site` (the sites of a page with its order and menu flag; `pages.sort` is gone), `site_user` (members), and `site_settings`, `publishes` and `form_submissions` per site. A page is in one language (`pages.locale`), its translations share its `translation_key`, `offer_in_other_locales` keeps it out of the other languages' fallback, and its slug is unique per site and language. `CMS_SITE_MODE=shared` (default: one admin, a page on one or more sites) or `scoped` (Filament tenancy per site at `/admin/<key>/…`, a page on exactly one site, `site_user` members edit their sites, administrators get **Publish all sites**). The secrets are per site in env, `CMS_SITE_<KEY>_EXPORT_TOKEN`, `_CALLBACK_TOKEN`, `_PUBLISHER_TOKEN` and `_JENKINS_JOB_URL`, and the token of the export or the callback chooses the site. The export is contract v2 per site: `site`, `locales` with their settings (empty fields fall back to the default language), and the pages of every language with `locale`, `translationKey`, `inMenu` and `fallback`, including a fallback entry for each published default-language page a language has not translated. Publishing, change tracking (the export hash against the last successful publish), the Publish page and the form endpoint (the site from the request's origin, recipients from the site's settings) are per site. New commands: `cms:site:create <key> --url= --locale=` and `cms:site-mode <mode>`; administrators manage sites, languages and members under **Sites**. `laravel/cms` now owns `app/Infrastructure/Models/User.php` (it implements Filament's `HasTenants`), and a member of a site may open the admin.

Migration: take the layer's files from the template (a project that changed one of them merges its changes into the new version) and run `php artisan migrate`. The migration `2026_12_07_000002` creates site 1 with the key `CMS_SITE_KEY` (default: `APP_NAME`, slugged) and the language `CMS_CONTENT_LOCALE` (default: `APP_LOCALE`), moves the settings, pages, home page, order, publishes and submissions onto it and makes the administrators its members; check the site's URL under **Sites** (it is the first `CMS_FORMS_ALLOWED_ORIGINS` entry, else `APP_URL`). Rename the secrets in the stack and 1Password: `CMS_EXPORT_TOKEN` to `CMS_SITE_<KEY>_EXPORT_TOKEN`, `CMS_JENKINS_CALLBACK_TOKEN` to `CMS_SITE_<KEY>_CALLBACK_TOKEN`, `CMS_JENKINS_JOB_URL` to `CMS_SITE_<KEY>_JENKINS_JOB_URL` (same values; no alias is kept). `CMS_FORMS_ALLOWED_ORIGINS` is now only for extra origins, and the form recipients come from the site's settings first (**Form recipients**, else its contact e-mail) with `CMS_FORMS_RECIPIENTS` as the fallback: a project whose `CMS_FORMS_RECIPIENTS` differs from its contact e-mail enters them in the site's **Form recipients**. The frontend must move to contract v2 in the same update (the `astro-cms-frontend` entry of the v2 frontend); a project's own code that called the changed signatures (`ExportContentQuery`, `StartPublishCommand`, `GetPublishOverviewQuery`, `GetChangesSincePublishQuery`, `BuildTrigger`, `FormRecipients`, `ContentChanges`, `SiteSetting::current()`) passes the site.

### 2026-12-07: Instance slots survive Symfony Process and log a missing slot

Affects: every Laravel variant / `laravel/base` (`app/Infrastructure/Telemetry/ServiceInstanceSlot.php`, `README.md`, `tests/Unit/Infrastructure/Telemetry`)

`ServiceInstanceSlot` sets `OTEL_RESOURCE_ATTRIBUTES` and `OTEL_RESOURCE_ATTRIBUTES_WITHOUT_SLOT` in `$_SERVER` as well as with `putenv()`, so a command the scheduler starts through Symfony Process takes `<instance>-1` instead of nesting the slot (`<instance>-0-1`) when `variables_order` has no `E`. A process that cannot take a slot logs `OpenTelemetry: no instance slot in …` with `error_log()`.

Migration: copy `app/Infrastructure/Telemetry/ServiceInstanceSlot.php` and its test from the template, and add the README paragraph on a missing slot under "OpenTelemetry".

### 2026-12-06: Delta metrics with a `service.instance.id` slot per PHP process

Affects: every Laravel variant / `laravel/base` (`app/Infrastructure/Telemetry/ServiceInstanceSlot.php`, `bootstrap/telemetry.php`, `composer.json` `autoload.files`, `.env.example`, `README.md`, `tests/Unit/Infrastructure/Telemetry`)

Metrics leave with delta temporality, and each PHP process (a php-fpm request, an artisan command, the scheduler, a queue worker) reports `service.instance.id=<instance>-<slot>`: the lowest slot no other process of the container holds, an `flock()` taken at Composer's autoload and held until the request or the process ends. Processes that shared the container's instance wrote one stream, and the collector's `deltatocumulative` dropped the points of two exports that arrived swapped. `.env.example` adds `OTEL_EXPORTER_OTLP_METRICS_TEMPORALITY_PREFERENCE=delta` and `OTEL_PHP_DETECTORS=env,host,sdk,composer`; nothing changes while `OTEL_PHP_AUTOLOAD_ENABLED` is false.

Migration: copy `ServiceInstanceSlot.php`, `bootstrap/telemetry.php` and the test, add `"files": ["bootstrap/telemetry.php"]` to `autoload` in `composer.json` and run `composer dump-autoload`. A project that exports metrics sets the two variables in `.env.example` and in the stack's environment, keeps `OTEL_PHP_EXPERIMENTAL_AUTO_ROOT_SPAN` off, and sums its Prometheus queries over `instance` (each container now has one `instance` per slot, `<host>-0`, `<host>-1`, …). Update the README section "OpenTelemetry".

### 2026-12-01: Add the `i18n` addon

Affects: addon `i18n` / layers `addons/i18n/core`, `addons/i18n/vue`; `laravel-inertia` / layer `laravel/auth-inertia` (a test only)

Internationalisation on the LSR text catalog (ADR-0007) for `laravel-inertia`, `laravel-inertia-filament` and `laravel-lunar`: NEON copy with typed keys, gettext PO translations, the same strings in Blade, PHP and Vue,
and a build that fails on an incomplete translation. `core` adds `lsr/text-catalog ^0.4`, `lsr/translations ^0.2` and `symfony/html-sanitizer`; `lang/locales.json` (the one list of locales, Czech for source and default)
read by the published `config/text-catalog.php` and `config/lsr-translations.php`; the `TRANSLATIONS_DRIVER` key (`native` or `php`); starter copy; the Czech PO of Laravel's own messages (`lsr-translations.laravel`);
`Route::localized()` (the default locale unprefixed, every other locale under its URL segment, per-locale route names) and `URL::localizedRoute()`; the `SetLocale` middleware, `POST /locale`, the shared `locale` prop with
`hreflang` alternates; the HTML sanitizer; `texts:cache:compile` and `translations:compile` in the production image and in the pipeline's prepare step; `docs/i18n.md`; feature tests (both drivers). `vue` adds
`lsr-text-catalog`, `vue3-gettext` and `dompurify`, `resources/js/i18n`, `useLocale()`, the `textCatalog` Vite plugin and the catalog bootstrap in the Inertia entry. Needs the slots of the entry "eight new slots for the `i18n`
addon" below, and `esoul-cz/guidelines ^0.9` (the layer `package/i18n`, see the entry "Render guidelines 0.9.0").

An application with the addon answers in the default locale (Czech), also on the routes it does not wrap in `Route::localized()`, so a test that asserts English text of the sign-in fails. The sign-in lock tests of
`laravel/auth-inertia` compare with the message of the locale the request ran in now.

Migration: none: only projects that take the addon, from an `app-templates` checkout: `bin/templates addon:apply i18n <project>`, then the steps it prints (compile the catalog and commit the PO files, wrap the routes in
`Route::localized()`, rebuild the image). A project with the sign-in tests of an earlier template changes the two assertions of `tests/Feature/Auth/LoginTest.php` that match `Too many sign-in attempts` to
`$this->assertStringStartsWith(Str::before(__('sign-in.throttle'), ':seconds'), session('errors')->first('email'))` before taking the addon.

### 2026-12-01: Render guidelines 0.9.0

Affects: `laravel-inertia`, `laravel-inertia-filament`, `laravel-filament`, `laravel-cms`, `laravel-lunar`, `lsr-inertia`, `astro-cms` / layers `laravel/base`, `lsr/base`, `astro-cms/root`

`esoul-cz/guidelines` is required at `^0.9` (it was `^0.8`) by the three layers that ship a framework `composer.json` and by the builder, and the repository's own `esoul-guidelines.lock` is rendered with it. 0.9.0 adds the
guideline layer `package/i18n` (internationalisation), which the `i18n` addon selects, so the version is required before taking that addon. The variants themselves keep the same layers.

Migration: raise `esoul-cz/guidelines` to `^0.9` and run `composer update esoul-cz/guidelines -W` (it re-renders `docs/project_guidelines/` through `esoul-guidelines sync`). Required before `addon:apply i18n`.

### 2026-12-01: eight new slots for the `i18n` addon, and the flag `PHP_ARTIFACTS_PREGENERATED` replaces `WAYFINDER_TYPES_PREGENERATED`

Affects: `laravel-inertia`, `laravel-inertia-filament`, `laravel-lunar` / layers `laravel/base`, `laravel/inertia-vue`, `laravel/auth-inertia`; `lsr-inertia` / layer `lsr/base`; `laravel-filament` and `laravel-cms` get the slots of `laravel/base` only. New slots (README, "Slots and markers"): slot `vite-imports` and slot `vite-plugins` (`vite.config.ts`; `laravel/inertia-vue`, `lsr/base`), slot `app-imports`, slot `app-bootstrap` and slot `vue-plugins` (`resources/js/app.ts`; `laravel/inertia-vue`), slot `inertia-shared-props` (`app/Infrastructure/Http/Middleware/HandleInertiaRequests.php`; `laravel/inertia-vue`, `laravel/auth-inertia`), slot `web-middleware` (`bootstrap/app.php`; `laravel/base`, `laravel/inertia-vue`, `laravel/auth-inertia`) and slot `php-build` (`docker/production/Dockerfile`; `laravel/base`). No slot is moved or removed. The flag is renamed in `laravel/inertia-vue` (`vite.config.ts`) and `laravel/base` (`docker/production/Dockerfile`, `Jenkinsfile`).

The slots are what the `i18n` addon (ADR-0007) inserts into: a Vite plugin before `vue(...)`, the catalog bootstrap and Vue plugin in the Inertia entry, the shared props and the locale middleware on the PHP side, and a build step in the PHP stage of the production image. `resources/js/app.ts` gains an explicit `setup` (it creates the Vue app, `.use(plugin)`, then mounts), which behaves as Inertia's default one. `vite-imports` and `app-imports` are import slots because nothing moves TypeScript imports the way Pint does for PHP. In `laravel/base` the `web-middleware` slot sits in an otherwise empty `$middleware->web(append: [...])` list, which is valid PHP and does nothing. `PHP_ARTIFACTS_PREGENERATED=true` means the PHP stage already generated every file a Vite plugin would call PHP for (the Wayfinder files today, the text catalog with the addon), not only the Wayfinder types.

Migration: add the slot lines of the table in the README to the files above, at the places given there (a project that edited those files keeps its edits and only adds the comment lines; without them `addon:apply i18n` stops and names the missing slot). `resources/js/app.ts`: add the explicit `setup` as in the template (`const app = createApp({ render: () => h(App, props) }).use(plugin)`, the `vue-plugins` slot, `if (el) { app.mount(el); }`) and the two import lines (`createApp`, `h` from `vue`). Rename `WAYFINDER_TYPES_PREGENERATED` to `PHP_ARTIFACTS_PREGENERATED` in `vite.config.ts`, the `ENV` line of the `node_build` stage of `docker/production/Dockerfile` and in the `env` of the `Build` entry of the `Jenkinsfile`, if they are there. The CI pipeline (jenkins-libraries) sets both flags during the transition, so projects can be migrated one by one.

### 2026-11-30: laravel-inertia: a sign-in (layer `laravel/auth-inertia`)

Affects: `laravel-inertia` / new layer `laravel/auth-inertia` (listed after `laravel/inertia-vue`). `laravel-inertia-filament` and `laravel-lunar` are not affected (Filament and Lunar sign in at their panels). It overwrites `app/Infrastructure/Models/User.php`, `bootstrap/providers.php`, `bootstrap/app.php`, `routes/web.php`, `app/Infrastructure/Http/Middleware/HandleInertiaRequests.php` and `tests/Feature/ExampleTest.php` (every `@esoul-slot` and all content of the layer below is kept), deletes `resources/js/pages/Welcome.vue` and `tests/Feature/WelcomePageTest.php`, and appends to `.env.example` and `README.md`. No slot is added, moved or removed.

Every application signs in (decision of 2026-11-30), so the sign-in is part of the variant, based on plemenna_kniha and the earlier `laravel/auth-inertia` of Tomáš Drvota (which used Fortify and dropped the slots), and it unblocks the `ai-connector` addon for `laravel-inertia` (a session sign-in for its consent page, `users.is_admin` for its admin-only defaults). Laravel's own session guard, no Fortify, no Sanctum, no registration route, no e-mail verification.

- **Sign-in.** `/login` (throttled per e-mail and client address, per account and per client address across accounts; new session id), `POST /logout` (invalidates the session, regenerates the CSRF token, clears the Inertia history, which is encrypted in the browser by the `EncryptHistory` middleware), `/forgot-password` and `/reset-password/{token}` (one generic answer for every address and for a bad token; throttled; the reset sets `must_change_password` to false and does not sign in), `/settings/password` (current password, different, `Password::defaults()` of 12+ characters with the leaked-password check in production; ends the account's other sessions and rotates the remember token), `/` (login for a guest, the `dashboard` page for a signed-in user). The session cookie settings are in `.env.example` (`SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax`).
- **Accounts.** `php artisan user:create <email> [--name=] [--admin] [--must-change-password]` asks for the password with hidden input and prints and mails nothing. `users.is_admin` (the same migration file as `laravel/filament`, byte for byte) and `users.must_change_password`, `users.last_login_at` (migration `0001_01_01_000004`); `is_admin` and `must_change_password` are not mass assignable.
- **Middleware** in `bootstrap/app.php`: `authenticateSessions()` (a password change or reset signs the other devices out), `EnsurePasswordIsChanged` (a user with `must_change_password` reaches only the password settings and the sign-out), `PreventCachingForAuthenticatedPages` (`Cache-Control: no-store` for signed-in pages). `SignInServiceProvider` (listed in `bootstrap/providers.php`) records `last_login_at` and sets the password rule. `HandleInertiaRequests` shares `auth.user` (`id`, `name`, `email`, `is_admin`) and `translations`.
- **Frontend.** Pages `auth/{Login,ForgotPassword,ResetPassword}`, `settings/Password` and `Dashboard`, `AuthLayout` and `AuthenticatedLayout` (user menu with the password page and the sign-out), plain accessible Tailwind components in `resources/js/components/sign-in` (the design system stays empty), Wayfinder routes and actions, vitest tests (new dev dependency `happy-dom`). Texts come from `lang/<locale>/sign-in.php` (`en` and `cs`; the default locale stays `en`) through the shared prop `translations` and `useTranslations()`; `lang/cs.json` translates the reset mail.
- `addons/pulse` documentation now says `laravel-inertia` has the `is_admin` column.

Migration: for a `laravel-inertia` project created earlier. Most have their own sign-in (Breeze, Fortify or hand-made), and then there is nothing to take over: compare your sign-in with the layer's files, take what you lack (the throttle per account, `AuthenticateSession` with `logoutOtherDevices` in the password change, the generic answers of the reset, the `Cache-Control` middleware, the `Secure` session cookie of `.env.example`), and decline the entry: add `{"title": "laravel-inertia: a sign-in (layer `laravel/auth-inertia`)", "reason": "The project keeps its own sign-in (see its ADR)."}` to `declined` in `.esoul/template.json`, so the update skill skips it. A project that has none: let the update skill apply the layer, then (1) run `php artisan migrate` (adds `is_admin`, `must_change_password` and `last_login_at`; skip the `is_admin` migration if your own migration already added it, the file name is `0001_01_01_000003_add_is_admin_to_users_table.php`), (2) create the first user with `php artisan user:create <email> --admin` in the container, (3) set `SESSION_SECURE_COOKIE=true` in the stack's environment and name it in the deploy notes, (4) move your pages behind `Route::middleware('auth')` and give every route an authorization decision, (5) replace the Welcome page and its test (the layer deletes them; `/` redirects). A project that already added `users.is_admin` through `laravel/filament`'s file skips only the migration `0001_01_01_000003_add_is_admin_to_users_table.php`; it still runs `php artisan migrate` (step 1), which adds `must_change_password` and `last_login_at` (`0001_01_01_000004_add_sign_in_columns_to_users_table.php`).

### 2026-11-29: laravel-cms: block catalogue, page revisions, draft pages and pending revisions

Affects: `laravel-cms` / layer `laravel/cms` only (`app/Domain/Cms/`, `app/Domain/CQRS/{Cms,Command/Cms,Query/Cms}/`, `app/Application/Dto/Cms/`, `app/Infrastructure/Models/{Page,PageRevision}.php`, `app/Infrastructure/Filament/{Pages,Resources/Pages}/` (incl. `AcceptRevisionAction`), `resources/views/filament/cms/`, `app/Domain/Providers/CmsServiceProvider.php`, two migrations, tests, `layer.json`, README). No other layer and no variant list changes; the content export contract v1 and the golden export are unchanged (no frontend change). Slice AC3 of [ADR-0004](https://github.com/eSoul-cz/esoul-infrastructure/blob/main/docs/adr/0004-client-ai-connector.md) (Decision 9); there is no AI code, no `laravel/mcp` and no Passport in the layer.

The groundwork for a client's assistant (the `ai-connector` addon, eSoul-cz/laravel-ai-connector) and useful without one: a change that cannot reach the live site unreviewed, and a history of who wrote what. It replaces the `laravel/cms` part of the unmerged PR #6.

- **Block catalogue.** `BlockCatalogue::standard()` is the one list of block types, fields, required flags and maximum lengths. The Builder of the page form (`PageBlocks`) is generated from it, `BlockValidator` checks every write, and `describe()` and `blocksJsonSchema()` give the types and the JSON schema of the blocks to the tools that write through the commands. Every text field now has a maximum length: a `text` body at most 20000 characters (it had none), an `image` path at most 255 characters and a file directly in `images/` (`^images/[A-Za-z0-9][A-Za-z0-9._-]{0,200}$`: no sub-folder, no `..`); a test runs the same shapes through the form and the validator.
- **One writer.** `pages` is written only by `PageWriter`, through `SavePageCommand` (admin forms, system), `ApprovePageRevisionCommand` and `RestorePageRevisionCommand`. Every write checks the content (`PageContent`: title 255, slug 100 and its shape and uniqueness among all pages, deleted ones included, description 300, the blocks) and throws `InvalidPageContent` with the problems; the limits are in `PageLimits`. A save that changes nothing records no revision.
- **Revisions.** `page_revisions` keeps a snapshot per write with the author, `source` (`admin`, `assistant`, `system`), the assistant's name and `status` (`applied`, `pending`, `rejected`); the history reads "Jana Nováková via Claude" when a command was given an assistant name. Pages are soft deleted and the history survives (Trashed filter in the page list). The page History tab restores any revision in one step; a restore is a new revision and keeps the history.
- **Draft pages and pending revisions.** `CreateDraftPageCommand` creates a page with `is_published` set to false by the command itself (never the home page, never `noindex`). `ProposePageRevisionCommand` stores a change of an existing page, published or not, as the one pending revision of the page (title, slug, description, blocks only; the slug of a published page or the home page cannot change); it is never written to `pages` and never read by the export. `ApprovePageRevisionCommand` (a person accepts, naming the content hash they were shown so that a proposal an assistant replaced meanwhile is refused, not accepted unseen: the pending row becomes the history entry, dated now, still attributed to "user via assistant", with who accepted it) and `RejectPageRevisionCommand`. `RestorePageRevisionCommand` with the source `assistant` is a proposal too; `SavePageCommand` refuses the source `assistant`. Reads: `ListPagesQuery`, `GetPageQuery`, `ListPageRevisionsQuery`, `GetPageRevisionQuery`, `ListBlockTypesQuery`, `GetPendingRevisionsQuery`.
- **Admin.** New page **Pending changes** (navigation badge with the count): each proposal with its author, the fields it changes, a diff (`See changes`) and Accept or Reject; the page History offers the same. The Publish page lists the changes accepted since the last successful publish with their source, and the pending changes apart. Pending revisions and draft pages are not unpublished changes (no Publish badge): `Page` no longer marks the content as changed when a page that is not published (and was not) is saved, deleted or restored, and `GetChangesSincePublishQuery` skips such pages.

Migration: for a `laravel-cms` project created earlier (it has no revisions, no soft delete and no block catalogue):

1. Take the files of `layers/laravel/cms/files` that this entry names: `app/Domain/Cms/` (`Blocks/`, `Diff/`, `InvalidPageContent`, `PageLimits`, `PageRevisionNotRestorable`, `RevisionAuthor`, `RevisionSource`, `RevisionStatus`), `app/Domain/CQRS/Cms/` (`PageContent`, `PageRevisions`, `PageWriter`, `RevisionDtos`), the commands and queries named above with their handlers in `app/Domain/CQRS/{Command,Query}/Cms/` (`SavePage*`, `CreateDraftPage*`, `ProposePageRevision*`, `ApprovePageRevision*`, `RejectPageRevision*`, `RestorePageRevision*`, `ListPages*`, `GetPage*`, `GetPageRevision*`, `ListPageRevisions*`, `ListBlockTypes*`, `GetPendingRevisions*`, `GetChangesSincePublish*`), the changed `GetPublishOverviewQueryHandler` (the estimate without a cache ignores draft pages) and `ExportContentQueryHandler` (a directory is not an image file), `app/Application/Dto/Cms/` (`PageChange`, `PageDetail`, `PageSummary`, `PendingRevision`, `RevisionSummary`, `SavedPage`), `app/Infrastructure/Models/Page.php` (soft deletes, `revisions()`, `scopeAffectingTheSite`, the changed `booted()`) and `PageRevision.php`, `app/Domain/Providers/CmsServiceProvider.php` (binds `BlockCatalogue` as a singleton) and the tests (`tests/Feature/Cms/*`, `tests/Unit/Domain/Cms/*`, `tests/Support/{BlockShapes,PageFixtures}.php`).
2. Migrations (new, copy both and run `php artisan migrate`): `2026_11_29_000001_add_soft_deletes_to_pages_table` adds `pages.deleted_at`; `2026_11_29_000002_create_page_revisions_table` creates `page_revisions` and gives every existing page a baseline revision (`source` `system`, `status` `applied`) dated at its `updated_at`, so no page counts as changed since the last publish. Both have a `down()`. Existing data that the catalogue now refuses fails the next save of that page with the problem named (nothing is lost): check `text` blocks longer than 20000 characters (split them) and `image` paths that are not `images/<file name>` (move the file and the path, or add the path shape to `BlockField`).
3. Filament: take `PageResource` (the Builder comes from `PageBlocks`, deleted pages stay reachable through the Trashed filter, the `History` relation manager, the shared maximum lengths), `PageBlocks`, `RevisionActions`, `RelationManagers/RevisionsRelationManager`, `Pages/CreatePage` and `Pages/EditPage` (they dispatch `SavePageCommand` and show the problems of `InvalidPageContent`), `Pages/PublishWebsite` (changes since the last publish, pending changes), the new `Pages/PendingChanges` (discovered by the panel, no registration) and `resources/views/filament/cms/revision-diff.blade.php`. A project that changed these files merges by hand; a block type of its own goes into `BlockCatalogue::standard()` (type, fields, maximum lengths, icon) instead of into the Builder, and into the exporter and the frontend as before.
4. Code that writes a `Page` model directly (a seeder, an import, a command) still works but records no revision; dispatch `SavePageCommand` with the source `system` instead. Code that deletes pages now soft deletes them, and `Page::query()` leaves deleted pages out (`Page::withTrashed()` has them).
5. No new package, no environment key, no change to `bootstrap/providers.php`, the content export contract or the frontend. A project that already took parts of PR #6 (never merged) renames `RevisionSource::Ai` to `Assistant` (stored `ai` to `assistant`), `Discard` to `Reject` (`discarded` to `rejected`), `InvalidPageBlocks` to `InvalidPageContent` and `PendingDraft` to `PendingRevision`, and replaces its three migrations dated 2026-11-27 by the two above.

### 2026-11-29: Variants declare their checks; the CI checks come from the Jenkins libraries

Affects: the builder (`bin/templates variants`, the `ci` key of every `variants/*.json`) and the `Jenkinsfile`; no layer, so no variant's content changes.

What a variant's own CI checks is now data of the variant: the `ci` key of `variants/<name>.json` (`kind`, and `js`/`wayfinder` for `laravel`, `env`/`extra` for `astro`), with the values the `publishable` map of the `Jenkinsfile` held. `bin/templates variants [--json]` lists the variants that have the key; a variant without it is neither checked nor published. The `Jenkinsfile` no longer defines the checks: it reads that list and calls `templateVariantChecks` of the shared Jenkins libraries (`pipelines`), the step the CI of an external addon calls too (`templateAddonPipeline`), so a variant is checked the same way wherever it is built. The stages and the commands are the same as before; the variants are checked in the order of their names.

Migration: none for projects. A new variant adds the `ci` key to its manifest instead of an entry in the `Jenkinsfile`. An external addon replaces its hand-written CI with `templateAddonPipeline(package: true, nightly: true)` (or without `package` when it is not a Composer package).

### 2026-11-29: Production start hands storage to www-data after the root commands

Affects: every Laravel variant / `laravel/base` (`docker/production/start`).

The entrypoint ran `chown -R www-data:www-data storage bootstrap/cache` before the `artisan` commands it runs as root. On a first deploy with `storage` mounted from the host (empty), the first of them created `storage/framework/cache/discovery` (the CQRS discovery cache) as root, php-fpm could not write to it, and every page answered `500` while `/up` stayed `200` (doglead, 2026-11-29). The `chown` now runs last, just before Supervisor starts. An image run without the mount did not show it: the directories of the image belong to `www-data`.

Migration: move the `chown` line in `docker/production/start` below the migrations, as in the template. A stack that already shows the error is repaired on the server without a restart: `sudo chown 82:82 <run directory>/storage/framework/cache/discovery`.

### 2026-11-28: Render guidelines 0.8.0

Affects: every variant / every layer that renders the guidelines; the layers that require the package (`laravel/base`, `lsr/base`, `astro-cms/root`) now require `^0.8`; every Laravel variant selects `package/mariadb` (`laravel/base`, `merge/esoul-guidelines.json`); the builder.

The builder and the variants render with `esoul-cz/guidelines` v0.8.0. It adds the engine layers `package/mariadb` and `package/postgres` (identifier limits, enum storage and the MariaDB pitfalls of a Laravel project), OTLP over HTTP/protobuf as the default transport, demo accounts on an instance that holds only invented data, a rollback sentence (fix forward when the previous release cannot read what the current one wrote), the date-time versus calendar-date rule, the default export of a module a lazy resolver loads, and corrections to the Laravel tools text. The Laravel variants select `package/mariadb` after `framework/laravel`; the other variants render the `general` changes only.

Migration: raise the constraint and update in one command, `composer require --dev esoul-cz/guidelines:^0.8 -W` (below 1.0 `^0.7` stops before 0.8.0). The command runs the `post-update-cmd` (`esoul-guidelines sync`). A Laravel project adds the engine layer after `framework/laravel` in `esoul-guidelines.json`: `package/mariadb` for MariaDB or MySQL, `package/postgres` for PostgreSQL (or reruns `esoul-guidelines init`), then runs `esoul-guidelines sync`; commit `composer.json`, `composer.lock`, `esoul-guidelines.json` and the rewritten `docs/project_guidelines/`, `AGENTS.md` and `esoul-guidelines.lock`. An Astro project (no Composer dependency) installs the 0.8.0 PHAR or image and runs `sync`.

### 2026-11-28: Identifier-length test checks the limit of the engine

Affects: every Laravel variant / `laravel/base` (`tests/Feature/Architecture/DatabaseIdentifierLengthTest.php`).

The test checks every generated table, column, index and foreign key name against the limit of the project's engine: 64 characters on MariaDB and MySQL (the default, as before), 63 bytes on PostgreSQL ([eSoul-cz/guidelines#30](https://github.com/eSoul-cz/guidelines/issues/30)). PostgreSQL is taken from the test connection (a run on the production engine) or from `package/postgres` in `esoul-guidelines.json`. The test method is now `test_every_identifier_the_migrations_create_fits_the_production_engine`.

Migration: copy the file into a project that has its own copy. A project on PostgreSQL adds the `package/postgres` layer (guidelines 0.8) to `esoul-guidelines.json` so the 63-byte limit applies; a MariaDB project needs nothing.

### 2026-11-28: OpenTelemetry over OTLP/HTTP in the Laravel template

Affects: every Laravel variant / `laravel/base` (`.env.example`, `README.md`).

The OpenTelemetry placeholders follow the guidelines ([eSoul-cz/guidelines#26](https://github.com/eSoul-cz/guidelines/issues/26)): traces and metrics go over OTLP/HTTP (`OTEL_EXPORTER_OTLP_PROTOCOL=http/protobuf`, endpoint `http://host.docker.internal:4318`), which needs no `grpc` PHP extension; gRPC (`:4317`) is optional per project. `OTEL_LOGS_EXPORTER` is `none`, because logs go to standard output and error. Nothing is exported until a project switches the SDK on (`OTEL_PHP_AUTOLOAD_ENABLED=false`).

Migration: in `.env.example` (and the stack's environment, where it names the collector) set `OTEL_EXPORTER_OTLP_PROTOCOL=http/protobuf`, `OTEL_EXPORTER_OTLP_ENDPOINT=http://host.docker.internal:4318` and `OTEL_LOGS_EXPORTER=none`; a project that exports over gRPC on purpose keeps its values. Update the README section "OpenTelemetry" the same way.

### 2026-11-28: Render guidelines 0.7.0

Affects: every variant / every layer that renders the guidelines; the layers that require the package (`laravel/base`, `lsr/base`, `astro-cms/root`) now require `^0.7`; the builder.

The builder and the variants render with `esoul-cz/guidelines` v0.7.0, which adds guideline sources (private and third-party guideline repositories, ADR-0006). The bundled layers do not change, so the rendered `docs/project_guidelines/` stays the same; `esoul-guidelines.lock` moves to schema 2 and records the new version.

Migration: raise the constraint and update in one command, `composer require --dev esoul-cz/guidelines:^0.7 -W`: below 1.0 `^0.6` stops before 0.7.0, so `composer update esoul-cz/guidelines` alone leaves the project on 0.6.x. The command runs the `post-update-cmd` (`esoul-guidelines sync`); commit `composer.json`, `composer.lock` and the rewritten `esoul-guidelines.lock`. A repository without Composer syncs with the v0.7.0 PHAR or image. `sync`, `update` and `source:add` now need `git`; `check` (CI) does not.

### 2026-11-28: Check every addon in CI

Affects: the builder and the `Jenkinsfile` of this repository.

`bin/templates addons [--json]` lists the addons of `addons/*.json` and the variants each declares. On `main` the `Jenkinsfile` reads that list and, after the checks of
the variants, runs the stage `Check <variant> + <addon>` for each addon on each of its variants that is published: `build <variant> --addon=<addon> --out=build/checks`
and the checks of the variant's `kind` (ADR-0005, Decision 8). A failure blocks `Publish variants` like a failing variant. Each addon is checked alone, not in combinations.

Migration: none for projects.

### 2026-11-28: Add the Pulse addon

Affects: addon `pulse` / layers `addons/pulse/core`, `addons/pulse/filament`, `addons/pulse/nginx`

The first addon (ADR-0005, Decision 9; app-templates#5): Laravel Pulse, the monitoring dashboard at `/pulse`. It supports `laravel-inertia`, `laravel-filament`,
`laravel-inertia-filament`, `laravel-cms` and `astro-cms`. For a Laravel backend it adds `laravel/pulse ^1.11`, `config/pulse.php` (the published configuration plus a `viewers`
key), the migration of the `pulse_*` tables, `App\Domain\Providers\PulseServiceProvider` with the `viewPulse` gate (administrators, a true `is_admin`, and the emails of
`PULSE_VIEWERS`; others get 403), the `PULSE_ENABLED` and `PULSE_VIEWERS` keys in `.env.example`, the Supervisor program `laravel-pulse` (`php artisan pulse:check`) in
the production image, `docs/pulse.md` linked from the README, a feature test and, in the Filament variants, a `Pulse` navigation item. For `astro-cms` it adds the `/pulse`
location to `docker/nginx.example`. Needs the slots of the entry "Add addon slots" below; the `pulse` addon of a project that lacks them is refused.

Migration: none: only projects that take the addon. In a project of one of those variants, from an `app-templates` checkout: `bin/templates addon:apply pulse <project>`
(for `laravel-cms` and its `astro-cms` root: once in each repository), then the steps it prints (`php artisan migrate`, `PULSE_VIEWERS` in the stack's environment, rebuild
the image, reload NGINX; a backend served under `/admin` of the site's domain sets `PULSE_PATH=admin/pulse`).

### 2026-11-28: Add addon slots

Affects: every variant / layers `laravel/base`, `laravel/filament`, `laravel/cms`, `laravel/lunar`, `laravel/inertia-vue`, `lsr/base`, `astro/static`, `astro/ssr`, `astro/cms-client`, `astro-cms/root`

The files that addons extend carry slot lines now (ADR-0005, Decision 4; the list is in the README, "Slots and markers", and it is a public contract: removing or renaming a slot
is a breaking change). A slot is a comment line `@esoul-slot <name>`; an addon inserts its block before it. Nothing changes at run time. `laravel/base` now ships
`routes/web.php` itself (the skeleton's file plus the slot line: the skeleton copy is not touched, and the next `skeleton:sync` strips it because `laravel/base` ships it).
`laravel/base`'s `pint.json` has two more rules, so that the multi-line `implements` list of the `User` model, which addons insert interfaces into, is neither collapsed
nor sorted by Pint (the builder formats the PHP an addon inserted, see the entry "Builder applies addons").

Migration: a project needs these lines before it can take an addon (`bin/templates addon:apply` refuses a project without the slot it inserts into and names this entry).
Add each line once, exactly as written, where the file exists:

- slot `providers`: `bootstrap/providers.php` of every Laravel variant: as the last line inside the returned array, before `];`: `    // @esoul-slot providers`.
- slot `routes`: `routes/web.php` of every Laravel variant: at the end of the file, after a blank line: `// @esoul-slot routes`.
- slot `user-traits`: `app/Infrastructure/Models/User.php` of every Laravel variant: after the `use HasFactory, ...;` line (the trait `use` of the class), after a blank line: `    // @esoul-slot user-traits`.
- slot `user-interfaces`: the same file: make the class line a multi-line `implements` list whose first line is the slot and whose last entry is an existing interface:
  `class User extends Authenticatable implements` / `    // @esoul-slot user-interfaces` / `    FilamentUser` / `{` in `laravel-filament`, `laravel-inertia-filament` and
  `laravel-cms`; `    LunarUserInterface` (the alias the file imports) in `laravel-lunar`; `    \Illuminate\Contracts\Auth\Authenticatable` in `laravel-inertia`. A project that
  implements more interfaces keeps them after the slot line, comma separated, the last one without a comma.
- `pint.json` of every Laravel variant (needed by the two slots above): add `"ordered_interfaces": false,` and a `"single_space_around_construct"` rule whose
  `constructs_followed_by_a_single_space` list is the rule's default list without `implements` (copy it from `layers/laravel/base/files/pint.json` of this repository).
- slot `pipeline-options`: `Jenkinsfile` of every variant, as the last line inside the pipeline call's argument list, before the closing `)`, after an entry that ends with a comma:
  `    // @esoul-slot pipeline-options`.
- slot `supervisor-programs`: `docker/production/Dockerfile` of every Laravel variant, on the line after the `COPY docker/production/supervisor-scheduler.conf ...` line and before the
  `RUN sed` that sets `autostart`: `# @esoul-slot supervisor-programs`.
- slot `php-locations`: `docker/nginx.example` of `astro-cms`, in the active server (the backend's, in the default layout), after the `location ~ ^/(admin|cms-api|forms|livewire[^/]*)...` block:
  `    # @esoul-slot php-locations`. The commented path layout has no slot.
- slot `addons`: `README.md` of every variant: a section `## Addons` with the sentence "The addons this project took are listed in `.esoul/template.json`; their documentation
  is linked below.", a blank line and `<!-- @esoul-slot addons -->`; before `## Troubleshooting` in the Laravel and LSR variants, at the end of the file in the others.

### 2026-11-28: Builder applies addons

Affects: the builder itself.

The builder learns addons (ADR-0005, part 1 of app-templates#5): optional capabilities with a manifest `addons/<name>.json` (or `addon.json` in an external
repository) that add files, fill-only JSON merges, appended lines and `insert/<slot>/<path>` blocks to a project, in the layers the addon declares for the
project's variant. `bin/templates addon:apply <name|path|url> <project>` applies an addon to an existing project and records it in `.esoul/template.json`
(`addons`); `bin/templates build <variant> --addon=<name>` builds the variant and applies the addon with the same code. See the README, "Addons". After the operations
are written, both format the PHP files that received an `insert/` in that run (`vendor/bin/pint` of the project, or a Pint installed into a temporary directory with the
`pint.json` of the project or build; nothing runs without a `pint.json` and a `vendor/bin/pint`, or for a file that is not PHP; `--no-install` does not skip it), so an addon may
insert idiomatic PHP such as `\X\Y::class,` or `use \X\Trait;` and Pint moves the names into imports outside the markers. A second apply inserts and formats nothing.
There is no addon and no `@esoul-slot` line in any layer yet, and a build without `--addon` is byte-identical to before.

Migration: none for existing projects; nothing changes until a project takes an addon. The record gains `addons` only then.

### 2026-11-26: Render guidelines 0.6.2

Affects: every variant / every layer that renders the guidelines (`general`, `framework/laravel`, `framework/lsr`, `framework/astro`); the builder.

The builder and the variants render with `esoul-cz/guidelines` v0.6.2. 0.6.2 says that the pipelines leave out what a build's changed files cannot affect (`changeFilter` of `laravelPipeline`, `lsrPipeline` and `astroPipeline`), and that the framework-free core of a Laravel application may use `App\Application\Dto` (interfaces that core types implement live in `App\Domain`; fix B of "Fixing a layer-dependency violation" is the DTO with a `fromModel()` factory). The rendered text of `general`, `framework/laravel`, `framework/lsr` and `framework/astro` changes accordingly; the layer test of the Laravel variants follows in the entry below.

Migration: `composer update esoul-cz/guidelines` (the `post-update-cmd` runs `esoul-guidelines sync`); commit `composer.lock`, the changed `esoul-guidelines.lock` and `docs/project_guidelines/`. A Laravel project also takes the layer-test change of the entry below. A repository without Composer syncs with the v0.6.2 PHAR or image.

### 2026-11-26: The layer test lets the domain core use application DTOs

Affects: every Laravel variant / layer `laravel/base` (`tests/Support/Architecture/LayerRules.php`, `tests/Unit/Architecture/LayerRuleDetectionTest.php`).

The framework-free domain core may import `App\Application\Dto` (plain data); contracts, events and anything else of `App\Application` stay forbidden there, as before. Follows the guidelines' `framework/laravel` architecture rule (Unreleased, owner decision 2026-11-26). The detection test has samples for a contract, an event, a namespace that only starts like `Dto`, and an allowed DTO.

Migration: take `LayerRules.php` (the `DTO` constant and the allowed list of `frameworkFreeDomain`) and the samples. A project with a list of layer-dependency exceptions drops its "application DTOs in the domain core" entries.

### 2026-11-26: Render guidelines 0.6.1

Affects: every variant / every layer that renders the guidelines; the layers that require the package (`laravel/base`, `lsr/base`, `astro-cms/root`) now require `^0.6`; the builder.

The builder and the variants render with `esoul-cz/guidelines` v0.6.1. 0.6.0 adds the layer `package/laravel-inertia-react` (a Laravel + Inertia project on React; no template uses it, the Vue output is unchanged) and a targeted replace marker for the installer; 0.6.1 lets an application that renders on the server and has its own admin (`B-admin`) keep the redirects from an old site in the application instead of the host NGINX map, which the `astro-ssr` variant already implements (the entry below, `/admin/redirects`). The rendered text of `general` and `framework/astro` changes accordingly.

Migration: raise the constraint and update in one command, `composer require --dev esoul-cz/guidelines:^0.6 -W`: below 1.0 `^0.5` stops before 0.6.0, so `composer update esoul-cz/guidelines` alone leaves the project on 0.5.x. The command runs the `post-update-cmd` (`esoul-guidelines sync`); commit `composer.json`, `composer.lock`, the changed `esoul-guidelines.lock` and `docs/project_guidelines/`. A repository without Composer syncs with the v0.6.1 PHAR or image.

### 2026-11-26: Astro SSR: admin-managed redirects from the old site

Affects: `astro-ssr` / layer `astro/ssr` (`src/server/redirect-input.ts`, `src/server/Redirects.ts`, `src/server/migrations/0002_redirects.ts`, `src/server/start.ts`, `src/middleware.ts`, `src/actions/index.ts`, `src/pages/admin/redirects.astro`, `src/layouts/AdminLayout.astro`, `tests/`, `e2e/redirects.spec.ts`, `README.md`).

The admin gets a Redirects page (`/admin/redirects`) with the old addresses of the previous site: `301` to a new address of the site or `410`, exact or a `*` prefix rule. A row is applied only where the response would be a 404, so it never hides a live page; a 301 keeps the query string, a 410 renders the 404 page. Paths are normalised in one place for the form and the lookup (the trailing slash follows `trailingSlash`), and external targets (and a target with `?` or `#`), loops, chains and an address other rows lead to are refused. Rules are cached in memory (a row that is not in the canonical form, e.g. from a project migration, is skipped and logged), hits are counted in memory and written every 10 s and on SIGTERM. `recordSlugChange(db, oldPath, newPath)` is for a project to call when a slug changes. The table starts empty: a project adds its old-site list as its own migration. The rule is in eSoul-cz/guidelines, Unreleased (PR #22), released in the next version.

Migration: an existing `astro-ssr` project takes `src/server/redirect-input.ts`, `src/server/Redirects.ts` and `src/server/migrations/0002_redirects.ts`, and registers the migration in `src/server/migrations/index.ts` (take the next free id above its own migrations if `2` is used, and rename the file and `id`); adds the `flushRedirectHits(getDatabase())` call before `closeDatabase()` in `src/server/start.ts`; merges the redirect lookup of `guard` (and `findRedirect`, `answerWithRedirect`) into its `src/middleware.ts`; adds the `redirects` actions to `src/actions/index.ts`, the page `src/pages/admin/redirects.astro` and its link in `src/layouts/AdminLayout.astro`; sets `trailingSlash` in `src/server/redirect-input.ts` to the value of its `astro.config.mjs`; and takes the tests (`tests/redirect-input.test.ts`, `tests/redirects.test.ts`, `e2e/redirects.spec.ts`). Redirects the project already keeps elsewhere (a hard-coded list in the middleware, NGINX) become rows through its own migration. A static site (`astro-static`, `astro-cms-frontend`) is not affected: it keeps its redirects in NGINX.

### 2026-11-26: The README says a new project's frontend is Vue

Affects: no variant / `README.md` (Choosing a variant).

React is not eSoul's primary framework (owner decision): the chooser says every variant's frontend is Vue (Inertia pages, Astro islands), there is no React variant, and a new project does not choose React. A project already on React keeps it; guidelines 0.6.0 have its layer.

Migration: none.

### 2026-11-25: Laravel: the README says to commit `pnpm-lock.yaml`

Affects: every Laravel variant (`laravel-inertia`, `laravel-filament`, `laravel-inertia-filament`, `laravel-lunar`, `laravel-cms`) / layer `laravel/base` (`README.md`, Setup).

A template has no lock file, and nothing told a new project to commit the one its first start writes. Without it the release image cannot be built (`pnpm install --frozen-lockfile` fails with `ERR_PNPM_FROZEN_LOCKFILE_WITH_OUTDATED_LOCKFILE`), and pull-request builds do not show it, because their tests run `pnpm install` before the test image is built. Found on `doglead_eshop`, whose first three builds of `main` built no image. The README's Setup now says so.

Migration: a project without a committed `pnpm-lock.yaml` runs `pnpm install` with the pinned pnpm and commits the file. Nothing else.

### 2026-11-25: Lunar: the admin panel's assets are published

Affects: `laravel-lunar` / layer `laravel/lunar` (`composer.json`, `.gitignore`, `tests/Feature/LunarAdminTest.php`, `README.md`).

The variant does not include `laravel/filament`, whose `composer.json` runs `filament:upgrade`, and had no such script of its own. Nothing published the stylesheets, scripts and fonts of Filament and of the Lunar panel, so each of them was a 404 in the release image and `/admin` loaded without styles and scripts. `post-autoload-dump` now runs `@php artisan filament:upgrade`, the published directories (`public/css/filament`, `public/css/lunarphp`, `public/fonts/filament`, `public/js/app`, `public/js/filament`) are ignored by git, and a test checks that every asset the admin login links is a file under `public/`.

Migration: add `"@php artisan filament:upgrade"` to `scripts.post-autoload-dump` in `composer.json`, add the five directories to `.gitignore`, and take `test_the_assets_of_the_admin_login_are_published_files` from the template's `tests/Feature/LunarAdminTest.php`. Then `composer dump-autoload`.

### 2026-11-25: Render guidelines 0.5.5

Affects: every variant: `deployment.md` (The production start entrypoint: which seeders may run in staging and production); the Laravel variants (`laravel-inertia`, `laravel-filament`, `laravel-inertia-filament`, `laravel-lunar`, `laravel-cms`): `deployment.md` (Migrations and seeders); `lsr-inertia`: `deployment.md` (Stack runtime: `app:install` drops undeclared indexes); the builder itself.

The builder and the variants render with `esoul-cz/guidelines` v0.5.5, which clarifies the seeder rule of v0.5.3 (owner correction): in staging and production any deliberate seeder may run, by hand (the production seeder, demo seeders), only the general random-data seeder is local-only, and a deliberate seeder avoids Faker. The rendered text now matches the Laravel `DatabaseSeeder` of the entry below. The LSR deployment text also says that `app:install` drops indexes `migrations.neon` does not declare.

Migration: `composer update esoul-cz/guidelines` (a patch release, the constraint `^0.5` already allows it); the command runs the `post-update-cmd` (`esoul-guidelines sync`), commit the changed `docs/project_guidelines/` files and `esoul-guidelines.lock`. A project that guarded a demo seeder because of 0.5.3 removes the guard from the demo seeder (see the DatabaseSeeder entry below); an LSR project declares every index in `migrations.neon`.

### 2026-11-25: Laravel: DatabaseSeeder is the general local seeder, DemoSeeder is gone

Affects: every Laravel variant (`laravel-inertia`, `laravel-filament`, `laravel-inertia-filament`, `laravel-lunar`, `laravel-cms`) / layer `laravel/base` (`database/seeders/DatabaseSeeder.php`, removed `database/seeders/DemoSeeder.php`, `README.md`).

Corrects the previous Laravel entry of this date: the guard "refuse outside `local` and `testing`" sat on `DemoSeeder`, but a demo seeder is one of the specialised seeders that may run in staging or production by hand (deliberate demo content, no account with credentials outside local development); only the general seeder is local-only. `DatabaseSeeder` is now that general seeder: it throws outside `local` and `testing` and creates the development account (`test@example.com`, factory password) itself, so `php artisan db:seed` without `--class` fails in staging and production. `DemoSeeder` is removed because its only content was that account; a project that has deliberate demo content adds its own `DemoSeeder`, run by hand with `--class=DemoSeeder`. The README says which seeders may run where. The rule is in guidelines `general` › The production start entrypoint (rendered since guidelines 0.5.5, see "Render guidelines 0.5.5" above).

Migration: move the account creation and the environment guard from `DemoSeeder::run()` into `DatabaseSeeder::run()` (`if ( ! app()->environment('local', 'testing')) { throw new RuntimeException(...); }`) and delete `database/seeders/DemoSeeder.php`, or keep a `DemoSeeder` for real demo content without the guard; a seeder that creates an account outside local development loses that part. A project that guarded its own demo seeder with the 0.5.3 rule removes the guard from the demo seeder and keeps it on `DatabaseSeeder`.

### 2026-11-25: Render guidelines 0.5.4

Affects: the Laravel variants (`laravel-inertia`, `laravel-filament`, `laravel-inertia-filament`, `laravel-lunar`, `laravel-cms`): `cqrs.md` and `requests-and-validation.md`; the builder itself. The other variants render the same files as with 0.5.3.

The builder and the variants render with `esoul-cz/guidelines` v0.5.4, which relaxes the command-construction wording of v0.5.3 (owner correction): a command's constructor holds the promoted properties (SHOULD hold only them), creating a command from another object is best done by a `to<Something>()` method on that object (a form request's `toCommand()`), and a public static factory method on the command is valid but not recommended. The templates' commands already follow it.

Migration: `composer update esoul-cz/guidelines` (a patch release, the constraint `^0.5` already allows it); the command runs the `post-update-cmd` (`esoul-guidelines sync`), commit the changed `docs/project_guidelines/` files and `esoul-guidelines.lock`. A project that already changed a command to a named static constructor because of 0.5.3 needs no change.

### 2026-11-25: Render guidelines 0.5.3

Affects: every variant / the layers that render the guidelines: `deployment.md` (new sections "Monitoring a deployment" and "The production start entrypoint") and `workflow.md` (From issue to merge) in every variant, `requests-and-validation.md`, `cqrs.md` and `deployment.md` (Migrations and seeders) in the Laravel variants (`laravel-inertia`, `laravel-filament`, `laravel-inertia-filament`, `laravel-lunar`, `laravel-cms`), `deployment.md` (Stack runtime) in `lsr-inertia`, `architecture.md`, `content.md` and `deployment.md` in the Astro SSR variant; the builder itself.

The builder and the variants render with `esoul-cz/guidelines` v0.5.3. The production start entrypoint is quick (heavy data tasks run in the background), applies forward-only migrations whose failure is logged and does not block the deployment, and never runs a seeder; only a production seeder runs in staging or production, by hand, and Faker seeders are local-only. Every production deployment is monitored by the person who started it. 0.5.3 also tightened the command-construction wording (a named static constructor for another source); 0.5.4 above relaxes it. The three entries below (Astro SSR, LSR, Laravel) are the code side of these rules.

Migration: `composer update esoul-cz/guidelines` (a patch release, the constraint `^0.5` already allows it); the command runs the `post-update-cmd` (`esoul-guidelines sync`), commit the changed `docs/project_guidelines/` files and `esoul-guidelines.lock`. Then read the project's start script and seeders against the rules: no seeder in the start script, a Dockerfile or a Komodo hook, a failing migration logged and not exiting the container, heavy data tasks in the background, and Faker seeders guarded for `local` and `testing`. The start-script changes are in the three entries below.

### 2026-11-25: Astro SSR: the start never seeds and a failed migration does not stop the server

Affects: `astro-ssr` / layer `astro/ssr` (`src/server/start.ts`, `prepare.ts`, `migrate.ts`, `admin-create.ts`, new `seed.ts`, `package.json`, `Dockerfile`, `README.md`, `tests/prepare.test.ts`, `e2e/app.ts`, `e2e/app.spec.ts`).

`pnpm start` (the image's command) validates the settings, applies the migrations and starts the server; it no longer runs the seeds, and a failing migration is logged as `MIGRATION FAILED` and no longer exits the container (an invalid setting still does). The seeds run only by hand: the new `pnpm seed` (and `pnpm dev`, locally) or `node src/server/seed.ts` in the deployed container. `pnpm migrate` applies migrations only. `prepare.ts` splits into `migrateDatabase`, `migrateDatabaseOrLog` (the start), `migrateDatabaseOrExit` (scripts) and `seedDatabase`. E2E: the helper seeds explicitly, and new specs check that the start does not seed and survives a failing migration.

Migration: copy `src/server/prepare.ts`, `seed.ts`, `migrate.ts`, `start.ts` and the `admin-create.ts` import, add `"seed": "node --env-file-if-exists=.env src/server/seed.ts"` and `"dev": "pnpm migrate && pnpm seed && astro dev"` to `package.json`, and update the Dockerfile comments and the README. A deployed stack that relied on the start to seed (first deploy, a new seed) runs `docker compose exec -u app app node src/server/seed.ts` once per deployment that adds a seed; a monitored deploy reads the log for `MIGRATION FAILED`.

### 2026-11-25: LSR: a failed `app:install` does not stop the container

Affects: `lsr-inertia` / layer `lsr/base` (`docker/prepare-runtime.sh`, `README.md`).

`prepare-runtime.sh` runs `app:install` (forward-only, never `--fresh`, seeds nothing) and, when it fails, writes `app:install failed` to standard error and goes on, so RoadRunner starts and the person monitoring the deployment reads the log; before, `set -e` exited the container. The start script runs no seeder and no heavy data task. The README gets a "Production start" section. The same script serves `startDev.sh`, so a failing `app:install` no longer stops the development container either.

Migration: replace the last line of `docker/prepare-runtime.sh`, `php bin/console app:install`, with the `if ! php bin/console app:install; then echo '...' >&2; fi` block; a project with its own seeders or heavy steps in `/prepare-runtime` or `startProd.sh` removes the seeders (run them by hand in the container) and moves the heavy tasks to a background process after `rr serve` starts.

### 2026-11-25: Laravel: a clear migration failure line, a local-only DemoSeeder

Affects: every Laravel variant (`laravel-inertia`, `laravel-filament`, `laravel-inertia-filament`, `laravel-lunar`, `laravel-cms`) / layer `laravel/base` (`docker/production/start`, `docker/dev/start`, `database/seeders/DatabaseSeeder.php`, `database/seeders/DemoSeeder.php`, `README.md`).

The production start keeps running the migrations where `RUN_MIGRATIONS=true` and keeps starting Supervisor when they fail, but now writes `MIGRATION FAILED (exit code N)` and says the schema may be behind the code, instead of `Migration failed`. It never seeds (the script says so). `DatabaseSeeder` is the local seeder: it calls `DemoSeeder`, which uses a factory and creates an account, and `DemoSeeder` throws outside `local` and `testing` (before, `DatabaseSeeder` skipped it silently outside `local`, so a production `db:seed` was a no-op). The template has no `ProductionSeeder` (it has no data every environment needs); a project that has such data adds one, idempotent and create-only, and runs it by hand in the container. The README gets a "Production start" section.

Migration: in `docker/production/start` replace the migration line with the block that sets `MIGRATE_STATUS` and writes `MIGRATION FAILED`; in `DemoSeeder::run()` add `if ( ! app()->environment('local', 'testing')) { throw new RuntimeException(...); }` and make `DatabaseSeeder::run()` call `DemoSeeder` without the `isLocal()` check; guard every other Faker or factory seeder the same way. A start script, Dockerfile or Komodo hook that runs `db:seed` or `migrate --seed` loses it: seeding is done by hand (`docker exec <container> php artisan db:seed --class=ProductionSeeder --force`), and production data that sits in `DatabaseSeeder` moves to a `ProductionSeeder`.

### 2026-11-25: Render guidelines 0.5.2

Affects: every variant / the layers that render the guidelines: `deployment.md` (Rollback and the exception to "never by hand in Komodo") and `workflow.md` (Hotfix) in every variant, `requests-and-validation.md`, `architecture.md` and `cqrs.md` in the Laravel variants (`laravel-inertia`, `laravel-filament`, `laravel-inertia-filament`, `laravel-lunar`, `laravel-cms`), `frontend.md` in the `laravel-inertia` variants, `deployment.md` of the Astro variants; the builder itself.

The builder and the variants render with `esoul-cz/guidelines` v0.5.2. A rollback in an incident is the named exception to "never by hand in Komodo": devops set the stack's `image_tag` to `previous-<stack>` and deploy the stack, the hotfix issue records it, and the stack returns to the manifest's `image_tag` with the next deploy of the fix through Jenkins. An enum field of a form request holds the backing value (`Rule::enum()`, `value-of<EnumClass>`, `EnumClass::from()` in the mapping method), and a form request SHOULD map itself to a DTO through a public `to<Something>()` method. The template's own request classes already follow both rules (`SubmitContactFormRequest::toCommand()` has no enum field; the publish callback moved into a form request in the entry above).

Migration: `composer update esoul-cz/guidelines` (a patch release, the constraint `^0.5` already allows it); the command runs the `post-update-cmd` (`esoul-guidelines sync`), commit the changed `docs/project_guidelines/` files and `esoul-guidelines.lock`. A Laravel project reads its form requests against the rules: an enum field is annotated `value-of<EnumClass>` and converted in the mapping method, and the controller dispatches `$request->toCommand()` instead of building the command itself.

### 2026-11-25: The publish callback validates in a form request

Affects: `laravel-cms` / `laravel/cms`

`POST /cms-api/v1/publishes/{publish}/status` validated inside `PublishCallbackController` with `$request->validate()` and built `FinishPublishCommand` there. It now follows the guidelines' requests rule: the new `PublishCallbackRequest` (`App\Infrastructure\Http\Requests`) holds the rules and maps itself to the command with `toCommand(Publish $publish)`, and the controller only dispatches what it returns. The behaviour is the same (`UNSTABLE` is success with a note); a new test covers a body without a result.

Migration: a project that kept the template's callback moves the `validate()` call and the command construction from `PublishCallbackController` into a `PublishCallbackRequest` as in the template; a project that changed the callback keeps its version.

### 2026-11-25: Render guidelines 0.5.1

Affects: every variant / the layers that render the guidelines: `deployment.md` (Rollback) and `workflow.md` (Hotfix) in every variant, `requests-and-validation.md` in the Laravel variants (`laravel-inertia`, `laravel-filament`, `laravel-inertia-filament`, `laravel-lunar`, `laravel-cms`); the builder itself.

The builder and the variants render with `esoul-cz/guidelines` v0.5.1. A rollback deploys `previous-<stack>`, the image the pipeline (`jenkins-libraries`: `laravelPipeline`, `lsrPipeline`, `astroPipeline` in image mode) tags after a successful `Deploy`; images of a build whose `Deploy` failed are never recorded. A form request transforms and merges only the fields the client sent and keeps a sent `null` as `null`, so the partial update rule holds.

Migration: `composer update esoul-cz/guidelines` (a patch release, the constraint `^0.5` already allows it); the command runs the `post-update-cmd` (`esoul-guidelines sync`), commit the changed `docs/project_guidelines/` files and `esoul-guidelines.lock`. A Laravel project reads its form requests against the new rule: a `passedValidation()` that merges every property gets the `has()` guard.

### 2026-11-25: CodeRabbit skips the agent tooling and the eSoul records

Affects: every variant / `common`

`.coderabbit.yaml` also excludes `.codex/**`, `.cursor/**`, `.junie/**`, `skills-lock.json`, `.esoul/**` and `esoul-guidelines.lock` from review, next to `.agents/**`, `.ai/**` and `.claude/**`: installed skills, agent configuration and generated records are not reviewable code. `docs/project_guidelines/` stays reviewed, because its project part is written by hand.

Migration: copy the `path_filters` list of `.coderabbit.yaml` into the project's file (keep any project-specific filters).

### 2026-11-24: Render guidelines 0.5.0

Affects: every variant / every layer that renders the guidelines (`workflow.md`, `documentation.md`, `domain.md`, `dependencies.md`, `deployment.md` and, per stack, `tools.md` of the Laravel, LSR, Astro and Laravel-Inertia layers); the layers that require the package (`laravel/base`, `lsr/base`, `astro-cms/root`) now require `^0.5`; the builder.

The builder and the variants render with `esoul-cz/guidelines` v0.5.0. The title shape is `Context: Result` and the commit standard is the developer's own; a section "Hotfix" (workflow), a Rollback bullet (deployment), a section "Project exceptions" (documentation: a rule the project deliberately does not follow is recorded in `esoul-guidelines.json` `exceptions` with the accepted ADR, and `esoul-guidelines check` validates it), the recorded small-admin decision (workflow), numbers and calculations only from the client's materials (domain), known pitfalls in the Laravel, LSR, Astro and Laravel-Inertia `tools.md`, and the `Guidelines check` stage of `laravelPipeline`, `lsrPipeline` and `astroPipeline` (deployment; `testDockerBuild: [noCache: true]` is no longer offered).

Migration: raise the constraint and update in one command, `composer require --dev esoul-cz/guidelines:^0.5 -W`: below 1.0 `^0.4` stops before 0.5.0, so `composer update esoul-cz/guidelines` alone leaves the project on 0.4.x. The command runs the `post-update-cmd` (`esoul-guidelines sync`); commit `composer.json`, `composer.lock`, the changed `esoul-guidelines.lock` and `docs/project_guidelines/`. A repository without Composer syncs with the v0.5.0 PHAR or image.

### 2026-11-24: "Getting started" names `git lfs pull`, GitHub and Komodo, and treats the skills as committed

Affects: every variant / layers `common` (`CONTEXT.md`), `laravel/base`, `lsr/base`, `astro/static`, `astro/ssr`, `astro/cms-client`, `astro-cms/root` (`README.md`).

Step 1 adds `git lfs pull` where the project keeps `assets/` or `.pen` files in LFS, step 2 says the project commits `skills-lock.json` and `.agents/skills/` (so the skills come with the clone and `npx skills experimental_install` only restores or refreshes them), and the access list of step 4 now names the GitHub repository and Komodo (read-only) next to Freelo, Jenkins and 1Password.

Migration: optional. Take the three changed lines into the project's `README.md` and `CONTEXT.md`; a project that does not want them lists the entry as declined.

### 2026-11-24: A "Getting started" section in every README and in `CONTEXT.md`

Affects: every variant / layers `common` (`CONTEXT.md`), `laravel/base`, `lsr/base`, `astro/static`, `astro/ssr`, `astro/cms-client`, `astro-cms/root` (`README.md`; the other Laravel variants inherit `laravel/base`).

A developer who joins a project had no single list of what to do first. The `common` `CONTEXT.md` gets a section `## Getting started` and each stack README a short one with the same four steps: clone, `npx skills experimental_install` (optional per-user layers with `npx @esoul-cz/skills install project helpers`), the local environment of that stack, and the access to ask for (Freelo, Jenkins, 1Password).

Migration: optional. Copy the section into the project's `README.md` (adjust step 3 to the project's local setup) and `CONTEXT.md`; a project that does not want it lists the entry as declined. The lifecycle skill keeps the section when it fills `CONTEXT.md`.

### 2026-11-24: Every variant ignores `_reference/`

Affects: every variant / layers `astro/static`, `astro/ssr`, `astro-cms/root`, `laravel/base`, `lsr/base` (`.gitignore`; `astro-cms-frontend` inherits `astro/static`, the other Laravel variants `laravel/base`).

`general/security-and-data.md` of the guidelines allows a gitignored local folder `_reference/` for non-anonymised client material, but no template `.gitignore` listed it, so such a folder could be committed by accident. Each stack layer owns its root `.gitignore` (a file of a later layer replaces the `common` one), so each lists `/_reference/`.

Migration: add `/_reference/` to the project's `.gitignore`; when material was already committed, remove it from the index (`git rm -r --cached _reference`) and tell the project lead, because history still holds it.

### 2026-11-24: The Renovate migration names the case of a project without `renovate.json5`

Affects: documentation only (this changelog).

The migration line of "Renovate commits carry a Gitmoji prefix" said to copy two keys into the project's `renovate.json5`, which a project that has none cannot do; it now says to create the file from the `common` layer.

Migration: none.

### 2026-11-24: `laravelPipeline` and `lsrPipeline` run the guidelines check by themselves

Affects: `laravel-inertia`, `laravel-filament`, `laravel-inertia-filament`, `laravel-lunar`, `laravel-cms`, `lsr-inertia` / layers `laravel/base`, `laravel/inertia-vue`, `lsr/base` (`Jenkinsfile`, comment only).

The shared pipelines now run `esoul-guidelines check` as the stage `Guidelines check` among the static checks, from the project's own `vendor/bin/esoul-guidelines` (the PHAR of the version in `esoul-guidelines.lock` when the package is not installed), whenever the project has `esoul-guidelines.lock`. The template `Jenkinsfile` needs no configuration for it and the Jenkinsfile comment says so. The Laravel and LSR `phpunit.xml` already write `.ci/junit/phpunit.xml`, which is what the pipelines publish, so nothing else changes.

Migration: delete a hand-written `extraChecks` item named `Guidelines check` (`vendor/bin/esoul-guidelines check` through `runCommandInTest`); it keeps working next to the new stage, but runs the check twice. `guidelinesCheck: false` in the call opts out.

### 2026-11-24: Laravel variants ignore `boost.json` and `.mcp.json`

Affects: `laravel-inertia`, `laravel-filament`, `laravel-inertia-filament`, `laravel-lunar`, `laravel-cms` / layer `laravel/base` (`.gitignore`).

`framework/laravel/tools.md` of the guidelines says Laravel Boost's `boost.json` and `.mcp.json` are gitignored (every developer runs `php artisan boost:install` once after cloning), but the template `.gitignore` did not list them, so the first `boost:install` left two untracked files that were easy to commit by accident. Both are now ignored.

Migration: add `/boost.json` and `/.mcp.json` to the project's `.gitignore`; when one of them is already committed, remove it from the index (`git rm --cached boost.json .mcp.json`).

### 2026-11-24: The `astro-cms` setup commands name `dev-main`

Affects: `astro-cms` / layer `astro-cms/root` (`README.md`).

The Setup section ran `composer create-project esoul-cz/template-astro-cms-frontend` and `composer create-project esoul-cz/template-laravel-cms` without a version. Every variant is published as `dev-main` only, so Composer found no stable version and refused. The commands now end in `:dev-main`.

Migration: none.

### 2026-11-24: The Render guidelines migrations name the constraint command; the README says `^0.4`

Affects: documentation only (this changelog, `README.md`); no variant or layer.

Below 1.0 Composer's `^0.3` stops before 0.4.0, so the migration line of a "Render guidelines" entry that said `composer update esoul-cz/guidelines` left a project on the old minor. Each of those entries now names the command (`composer require --dev esoul-cz/guidelines:^0.4 -W` for 0.4.0), and the README no longer says the layers require `^0.3`; it also says that `astroPipeline` runs the Astro guidelines check itself instead of describing the replaced `Guidelines` item of `extraChecks`.

Migration: none for a project; a project that is still on 0.3.x raises the constraint with the command of the 0.4.0 entry.

### 2026-11-24: `.esoul/template.json` gains a `declined` list

Affects: every variant / every layer (`.esoul/template.json`, written by the builder); the builder; `README.md` ("Updating existing projects").

The builder writes `"declined": []` next to `variant` and `commit`. A project lists the changelog entries it deliberately never takes there (`{"title": "<entry title without the date>", "reason": "<why>"}`); the update skill skips them instead of offering them on every run, and they no longer hold back the recorded `commit`. A record without the key means the same.

Migration: none. Add an entry to `declined` only when the project decides never to apply it; the update skill offers to do so when the user declines an entry.

### 2026-11-24: Render guidelines 0.4.0

Affects: every variant / every layer that renders the guidelines (`workflow.md`, `code-review.md`, `documentation.md` and, per stack, `architecture.md`, `requests-and-validation.md` and the Inertia-Vue `frontend.md`); the layers that require the package (`laravel/base`, `lsr/base`, `astro-cms/root`) now require `^0.4`; the builder.

The builder and the variants render with `esoul-cz/guidelines` v0.4.0. Gitmoji is a recommended commit format: English, descriptive commit messages and pull request titles are required, a developer may use their own commit standard. New rules: a section "Fixing a bug" (workflow), the server-boundary and one-source-of-truth findings (code review), "Code comments" (documentation), "Schema changes only in migrations" and "Queries that stay correct on real data" (Laravel; the queries section also in LSR), "Partial updates: not sent or cleared" (Laravel requests) and composables with module-level state (Inertia-Vue frontend).

Migration: raise the constraint and update in one command, `composer require --dev esoul-cz/guidelines:^0.4 -W`: below 1.0 `^0.3` stops before 0.4.0, so `composer update esoul-cz/guidelines` alone leaves the project on 0.3.5. The command runs the `post-update-cmd` (`esoul-guidelines sync`); commit `composer.json`, `composer.lock`, the changed `esoul-guidelines.lock` and `docs/project_guidelines/`. A repository without Composer syncs with the v0.4.0 PHAR or image.

### 2026-11-24: The commit convention in CONTEXT.md says Gitmoji is recommended

Affects: every variant / layer `common` (`CONTEXT.md`, section "Commit convention"); this repository's own `CONTEXT.md`.

The section states what the guidelines require (commit messages are English and describe what the commit does) and that the project uses the recommended Gitmoji format, which a developer MAY replace with their own commit standard; the agents of a developer who has none use the Gitmoji format. The example and the format rules stay.

Migration: a project created earlier replaces the first paragraph and the last paragraph of its "Commit convention" section with the new wording, or records its own convention there.

### 2026-11-24: Renovate commits carry a Gitmoji prefix

Affects: every variant / layer `common` (`renovate.json5`).

Renovate pull requests and their squash commits start with `:arrow_up: [deps]` (`commitMessagePrefix`, with `semanticCommits` disabled so the prefix is not replaced by a semantic one), for example `:arrow_up: [deps] Update dependency x to v2`, the recommended Gitmoji format of the guidelines.

Migration: copy `commitMessagePrefix: ':arrow_up: [deps]'` and `semanticCommits: 'disabled'` into the project's `renovate.json5`; a project that has no `renovate.json5` creates it from the `common` layer (`layers/common/files/renovate.json5` of this repository, or the file of a freshly built variant); a project with its own commit standard sets its own prefix instead.

### 2026-11-24: Render guidelines 0.3.5

Affects: every variant / every layer that renders the guidelines (the Laravel and Lunar variants change in `architecture.md`); the builder.

The builder renders with `esoul-cz/guidelines` v0.3.5: `architecture.md` of the Laravel layer has a section "Fixing a layer-dependency violation" (persistence or a framework call in the domain core moves into the CQRS layer, a DTO the domain logic works with becomes a value object in `App\Domain\ValueObjects\<Module>`, a handler's side effect goes behind a contract in `App\Application\Contract`; an exception to the layer rule is recorded in the project part of the file and in the layer test). The Lunar layer adds "Classes Lunar stores by name": such a class is not moved or renamed without a data migration and is a recorded exception where its location breaks the layer rules. The rendered `docs/project_guidelines/architecture.md` changes accordingly.

Migration: update within `^0.3` (`composer update esoul-cz/guidelines`) or, when the constraint is older, raise it with `composer require --dev esoul-cz/guidelines:^0.3 -W`; the `post-update-cmd` runs `esoul-guidelines sync`. Commit the changed `esoul-guidelines.lock` and `docs/project_guidelines/`.

### 2026-11-23: Astro CI checks the guidelines with the version the project recorded

Affects: `astro-static`, `astro-cms-frontend`, `astro-ssr` / layers `astro/static`, `astro/cms-client`, `astro/ssr` (`Jenkinsfile`, `README.md`); `astro-cms` / layer `astro-cms/root` (`README.md`).

`astroPipeline` now runs `esoul-guidelines check` itself, as the stage `Guidelines check` among the static checks, whenever the project has an `esoul-guidelines.lock`: it downloads the PHAR of the release recorded in the lock (`package_version`), verifies its checksum and runs it in the PHP test image, so a guidelines release never breaks the check of a project that has not synced to it. The `Guidelines` item of `extraChecks` (the `esoul-guidelines:0.3` Docker image) is removed from the three `Jenkinsfile`s. The README "Guidelines" sections say that CI needs nothing from you and that locally you use Composer global, the PHAR of the recorded version, or the Docker image (now optional).

Migration: in an existing Astro project delete the `Guidelines` item from `extraChecks` in the `Jenkinsfile` (the library's stage runs without it; until deleted both run, and the old one keeps the image's version) and update the "Guidelines" README section. Nothing else: the check needs `esoul-guidelines.lock` in the repository, which the template already has.

### 2026-11-23: Render guidelines 0.3.4

Affects: every variant / every layer that renders the guidelines; the builder.

The builder renders with `esoul-cz/guidelines` v0.3.4: the skill `esoul-review` replaces `final-pr-review` and `pre-pr-review` (`code-review.md`, `workflow.md`); the issue-first rule has an exception for small administrative work (`workflow.md`); a new project's issue, task and pull request share one English title, while a project with Czech tracker titles keeps them and gets an English commit-style pull request title (`workflow.md`); a gitignored local folder `_reference/` MAY hold non-anonymised client material (`security-and-data.md`); a project MAY name its decision register in `CONTEXT.md` (`documentation.md`, `domain.md`). The rendered `docs/project_guidelines/` change accordingly.

Migration: update within `^0.3` (`composer update esoul-cz/guidelines`) or, when the constraint is older, raise it with `composer require --dev esoul-cz/guidelines:^0.3 -W`; the `post-update-cmd` runs `esoul-guidelines sync`. Commit the changed `esoul-guidelines.lock` and `docs/project_guidelines/`.

### 2026-11-23: Astro projects run `esoul-guidelines` without PHP, and CI checks it

Affects: `astro-static`, `astro-cms-frontend`, `astro-ssr` / layers `astro/static`, `astro/cms-client`, `astro/ssr` (`README.md`, `Jenkinsfile`); `astro-cms` / layer `astro-cms/root` (`README.md`).

The three Astro layers have no Composer dependency, so `vendor/bin/esoul-guidelines` does not exist in a project created from them. Each README has a "Guidelines" section with the three ways of the guidelines package for repositories without PHP (Composer global, the PHAR of the release, the Docker image `rg.fr-par.scw.cloud/testing-images/esoul-guidelines:0.3`), Docker recommended for CI and Composer global or the PHAR locally. Each `Jenkinsfile` gets an `extraChecks` item `Guidelines` that runs `esoul-guidelines check` in that image (`options: '--entrypoint='`, because the image's entrypoint is the command and the step runs `/bin/sh -c <command>`); a drifted or outdated `docs/project_guidelines/`, `AGENTS.md` block or lock now fails the build. The `astro-cms` root has a `composer.json` (so `vendor/bin/esoul-guidelines` works) and no pipeline; its README says how to run `check`.

Migration: in an existing Astro project add the `Guidelines` item to `extraChecks` in the `Jenkinsfile` (copy it from the template) and the "Guidelines" README section; run `check` once first (`docker run --rm -v "$PWD:/app" -w /app --user "$(id -u):$(id -g)" rg.fr-par.scw.cloud/testing-images/esoul-guidelines:0.3 check`), and `sync` if it reports outdated content. The `0.3` tag of the image carries the release that eSoul-cz/ci-images pins (`guidelinesVersion`); while that is older than the release the project was rendered with, `check` reports outdated content, so bump it in ci-images first.

### 2026-11-23: Render guidelines 0.3.2

Affects: every variant / every layer that renders the guidelines; the builder.

The builder renders with `esoul-cz/guidelines` v0.3.2: an anonymised sample of faulty records MAY go into an issue or task and exports of public data are covered by the public data exception; an agent MAY write to local data with approval, MUST NOT write to production data and SHOULD NOT write to staging data; the legacy severity names (Blocker, High, Medium, Low) map to Critical, Major, Minor, Nitpick; a committed generated PDF is removed with `git rm --cached`. The rendered `docs/project_guidelines/` (`code-review.md`, `documentation.md`, `security-and-data.md`, `workflow.md`) change accordingly.

Migration: update within `^0.3` (`composer update esoul-cz/guidelines`) or, when the constraint is older, raise it with `composer require --dev esoul-cz/guidelines:^0.3 -W`; the `post-update-cmd` runs `esoul-guidelines sync`. Commit the changed `esoul-guidelines.lock` and `docs/project_guidelines/`.

### 2026-11-23: Every variant is published; the `Check <variant>` stage knows four kinds of checks

Affects: every variant (publishing: `lsr-inertia`, `laravel-cms`, `astro-static`, `astro-cms-frontend`, `astro-cms`, `astro-ssr` join the list); the builder (`Jenkinsfile`).

The `publishable` list of the builder `Jenkinsfile` now holds every variant. Each entry declares its `kind`, and one function (`variantChecks`) defines the checks of a kind, in the PHP or Node testing image: `laravel` (as before; `laravel-cms` is one, asset build only), `lsr` (`composer install`, `phpstan:ci`, `cs`, `test`, then `pnpm` install, `eslint`, `format:check`, `tsc`, `test`, `build`), `astro` (`pnpm` install, `eslint`, `format:check`, `check`, `test`, `build`, `verify`; `astro-cms-frontend` builds from the committed fixture with `CMS_SOURCE=fixture` and adds `pnpm run fixture:check`) and `root` (`astro-cms`: `bin/add-submodules` parses and prints its usage, `docs/contract.md` exists and is linked from the README). `pnpm` installs with `--no-frozen-lockfile` because a template has no lock file. Publishing still needs the empty `eSoul-cz/template-<variant>` repositories, their Packagist packages and webhooks (README, "Publishing flow").

Migration: none for a project; the repositories `template-lsr-inertia`, `template-laravel-cms`, `template-astro-static`, `template-astro-cms-frontend`, `template-astro-cms` and `template-astro-ssr` must exist and accept pushes from the `github-app-esoul` installation before the next build of `main`, or that build fails at `Publish variants`.

### 2026-11-23: `astro-ssr` uses the one-call `astroPipeline`

Affects: `astro-ssr` / layer `astro/ssr` (`Jenkinsfile`, `README.md`).

The composed scripted pipeline is replaced by one call of `astroPipeline` in image mode with `useVerifiedBuild: false` (the `Dockerfile` builds from source, target `production`, with the build argument `SITE_URL`, which `buildArgs` and `env` set to the same origin). The checks are the step's: install, audit, lint, format, `pnpm check`, tests, build, `pnpm verify`, then the multi-architecture image and the Komodo deployment. What the step does not offer: a `siteUrl` and tag set per deploy rule (one origin, the tags `latest` plus Git tags and one stack per job; a second environment with its own domain is a second job) and the `RUN_E2E` parameter (the Playwright specs run in the pipeline only with `checks.smoke` and a pinned Playwright image; otherwise locally with `pnpm build && pnpm test:e2e`).

Migration: replace `Jenkinsfile` with the template's, keep your values (`image`, `stack`, the origin in `env` and `buildArgs`, deploy branches), and add the `pipelines` library to the job (`@Library(['dockerHelpers', 'testing', 'deploy', 'pipelines'])`). A project with several deploy rules (staging and production on different domains) keeps its composed Jenkinsfile.

### 2026-11-23: Render guidelines 0.3.1

Affects: every variant / every layer that renders the guidelines; the builder.

The builder renders with `esoul-cz/guidelines` v0.3.1 (PHAR support): the managed block of `AGENTS.md` now says to run `esoul-guidelines sync` (with `vendor/bin/esoul-guidelines sync` named for a Composer dependency), so a v0.3.0 render is reported outdated by a v0.3.1 `check`.

Migration: update within `^0.3` (`composer update esoul-cz/guidelines`) or, when the constraint is older, raise it with `composer require --dev esoul-cz/guidelines:^0.3 -W`; the `post-update-cmd` runs `esoul-guidelines sync`. Commit the changed `AGENTS.md`, `esoul-guidelines.lock` and `docs/project_guidelines/`.

### 2026-11-23: One-call Jenkinsfiles (`lsrPipeline`, `astroPipeline`) and the verified-build image of `astro-cms-frontend`

Affects: `lsr-inertia`, `astro-static`, `astro-cms-frontend`, `astro-cms` (documentation only) / layers `lsr/base`, `astro/static`, `astro/cms-client`, `astro-cms/root`.

The Jenkinsfiles are now one call of the pipelines the eSoul Jenkins libraries ship: `lsr/base` calls `lsrPipeline` (smoke test with `docker-compose.ci.yml`, a deploy rule for `main` / `master`, no stack until set), `astro/static` calls `astroPipeline` in static mode and `astro/cms-client` calls it in image mode with the CMS publish callback (`cms`). The Astro pipeline builds once, verifies that build (`pnpm verify`), runs the Playwright specs in a pinned Playwright image (`checks.smoke.image`, `mcr.microsoft.com/playwright:v1.65.1-noble`) and delivers exactly that `dist/`. `@playwright/test` is pinned to `1.65.1` in `astro/static` (the image and the package must be the same version; change both together). The `astro-cms-frontend` `Dockerfile` is `FROM scratch` + `COPY dist/ /dist/` (no build stage, no `CMS_API_TOKEN` build argument; the token exists only in the check containers of a build that deploys), its `.dockerignore` lets only `dist` into the context, and the image keeps the build under `/dist` as the Komodo hook expects. `e2e/cms.spec.ts` runs only for `CMS_SOURCE=fixture`: a build that deploys tests the real export, whose pages it cannot know. Images are tagged `latest` and the Git tags of the commit (the build-number tag is gone).

Migration: replace `Jenkinsfile` (and, for `astro-cms-frontend`, `Dockerfile` and `.dockerignore`) with the template's, keep your values (image, stack, URLs, credential ids, `noindex`), and add the `pipelines` library to the job (`@Library(['dockerHelpers', 'testing', 'deploy', 'pipelines'])`). Pin `@playwright/test` to the version of the Playwright image; `astro-cms-frontend` also adds the `test.skip` line of `e2e/cms.spec.ts`. The Komodo hook of an existing `astro-cms-frontend` stack that copied the image root must copy `/dist` (`deploy/static-site-release.md` in the libraries). `astro-ssr` keeps its composed Jenkinsfile.

### 2026-11-23: Guidelines 0.3 and the Lunar guideline layers

Affects: `laravel-inertia`, `laravel-filament`, `laravel-inertia-filament`, `laravel-lunar`, `laravel-cms`, `lsr-inertia`, `astro-cms` / layers `laravel/base`, `lsr/base`, `astro-cms/root`, `laravel/lunar`; the builder.

The builder renders with `esoul-cz/guidelines` `^0.3` (v0.3.0), and the layers require it in `require-dev`, so `composer update` keeps the
rendered docs and the installed installer in step. `laravel-lunar` declares `package/filament` (Lunar owns a Filament panel) and the new
`package/lunar` (`merge/esoul-guidelines.json`), so its `docs/project_guidelines/` gain the Lunar sections of architecture, testing and
integrations.

Migration: in `composer.json` raise `esoul-cz/guidelines` to `^0.3`, run `composer update esoul-cz/guidelines` (its `post-update-cmd` runs
`esoul-guidelines sync`) and commit the result. A `laravel-lunar` project that is still on `^0.2` adds `package/filament` and
`package/lunar` to `esoul-guidelines.json` first.

### 2026-11-23: `laravel-lunar` calculates cart lines in integer minor units; the "no Lunar guideline layer" note is dropped

Affects: `laravel-lunar` / layer `laravel/lunar` (`config/lunar/cart.php`, `app/Infrastructure/Lunar/Cart/CalculateLines.php`, `tests`, `README.md`, `layer.json`).

`config/lunar/cart.php` replaces Lunar's `CalculateLines` cart pipeline step with `App\Infrastructure\Lunar\Cart\CalculateLines`: a line's sub total is `value * quantity / unitQty` in integer minor units, rounded once half away from zero (`Money::proportion()`, `Money::ROUNDING`). Lunar's step multiplies floats and truncates, so the two differ only when the unit quantity does not divide `value * quantity` (2.5 minor units: Lunar 2, the project 3). Tests pin the project step against Lunar's on amounts where they cannot differ, and pin the `cart` pipeline to Lunar's default with only that step replaced, so a Lunar update that changes the steps fails the suite. A shop currency must be a case of `App\Domain\ValueObjects\Currency`. The "no Lunar guideline layer yet" note of the README and the layer description is gone: `package/lunar` is written (its declaration in `esoul-guidelines.json` comes with guidelines 0.3).

Migration: copy the config, the step and its tests, make sure the shop's currencies are `Currency` cases, and remove the note from the README. Existing orders are unaffected; only carts that calculate lines with a unit quantity above 1 can round differently.

### 2026-11-23: `laravel-lunar` registers Lunar's panel in its own provider

Affects: `laravel-lunar` / layer `laravel/lunar` (`app/Domain/Providers/Filament/LunarPanelProvider.php`, `bootstrap/providers.php`, `app/Domain/Providers/AppServiceProvider.php`).

`LunarPanel::panel(...)->register()` moved from `AppServiceProvider` into `App\Domain\Providers\Filament\LunarPanelProvider`, listed in `bootstrap/providers.php` after `AppServiceProvider` (the layer no longer overrides `AppServiceProvider`, which is the base's empty one again). Lunar keeps its default theme; a brand logo or render hooks go into the panel callback of the provider.

Migration: create `LunarPanelProvider` with the registration, add it to `bootstrap/providers.php` and remove the registration from `AppServiceProvider`.

### 2026-11-23: `Money::proportion()`

Affects: `laravel-inertia`, `laravel-filament`, `laravel-inertia-filament`, `laravel-lunar` (and the backend of `laravel-cms`) / layer `laravel/base` (`app/Domain/ValueObjects/Money.php`).

`Money::proportion($numerator, $denominator)` takes an exact fraction of an amount (a pack price bought in quantities) and rounds once with `Money::ROUNDING`; the division keeps 40 digits so no float and no early rounding is involved.

Migration: optional; copy the method (and its tests) from the template's `Money`.

### 2026-11-23: Laravel variants write a JUnit log of the PHP tests

Affects: `laravel-inertia`, `laravel-filament`, `laravel-inertia-filament`, `laravel-lunar` (and the backend of `laravel-cms`) / layer `laravel/base` (`phpunit.xml`, `.gitignore`, `.dockerignore`).

`phpunit.xml` logs JUnit to `.ci/junit/phpunit.xml` (also under `composer test` and Paratest), so the shared pipeline can publish per-test times (jenkins-libraries#8). `.ci/` is gitignored and kept out of the image build context.

Migration: add `<logging><junit outputFile=".ci/junit/phpunit.xml"/></logging>` to `phpunit.xml`, `/.ci/` to `.gitignore` and `.ci` to `.dockerignore`.

### 2026-11-23: LSR writes a JUnit log and the `Jenkinsfile` names the `lsrPipeline` call

Affects: `lsr-inertia` / layer `lsr/base` (`phpunit.xml`, `append/.gitignore`, `Jenkinsfile`).

`phpunit.xml` has `<logging><junit outputFile=".ci/junit/phpunit.xml"/></logging>`, so the shared pipeline can read per-test times (jenkins-libraries#8), and `.ci/`
is gitignored. The marked comment of the composed `Jenkinsfile` now holds the exact one-call replacement planned in jenkins-libraries#10 (`image`, `smoke`, `deploy`;
the step does not accept `images`); the file still runs the composed steps until that step is released.

Migration: add the `<logging>` block to `phpunit.xml` and `/.ci/` to `.gitignore`; keep the `Jenkinsfile` until `lsrPipeline` exists.

### 2026-11-23: LSR runs PHPStan at level 10

Affects: `lsr-inertia` / layer `lsr/base` (`phpstan.neon`, `include/constants.php`, `src/Core/Info.php`, `src/Install/DbInstall.php`, `src/Http/Templates/AutoFillParameters.php`).

`level: 8` became `level: 10` with no baseline. The 10 errors the shipped code had are fixed in the code: the environment, database and cache values are
checked before they are used (`UPLOAD_DIR`, the foreign-key setting, the index names and foreign-key names read from the database), the cache tag key is the
`Cache::Tags` constant, `getTableNameFromClass()` uses `is_subclass_of()` and `AutoFillParameters` takes any array key and copies only string keys.

Migration: set `level: 10` in `phpstan.neon`, run `composer phpstan` and fix what it reports the same way (no `@phpstan-ignore`, no baseline); copy the fixes
above into the files you did not change.

### 2026-11-23: LSR application clock is UTC

Affects: `lsr-inertia` / layer `lsr/base` (`include/constants.php`, `include/load.php`, `config/di/environment.php`, `tests/Config/EnvironmentTest.php`).

`include/load.php` set `Europe/Prague` as the PHP time zone, against the rule that the application clock stays UTC. The constant `APP_TIMEZONE` (`UTC`) in
`include/constants.php` now sets it, and the database session is pinned to `+00:00` through the PDO init command in `config/di/environment.php`, so `NOW()` and
`TIMESTAMP` columns agree with PHP and the setting survives a reconnect. `lsr/db` and `lsr/orm` have no time-zone handling of their own. The business time zone
goes into `CONTEXT.md` and is applied only where a date is shown or a calendar boundary is cut.

Migration: new applications need nothing. An existing application keeps `Europe/Prague` until it migrates, because its stored `DATETIME` values are local
wall-clock times: to migrate, take the three files above, convert the stored `DATETIME` values (`CONVERT_TZ(column, 'Europe/Prague', 'UTC')`; `TIMESTAMP` columns
need no conversion), and apply the business time zone where dates are displayed.

### 2026-11-23: LSR serves FastCGI and keeps the jobs queue in boltdb

Affects: `lsr-inertia` / layer `lsr/base` (`.rr.yaml`, `docker/nginx/nginx.conf`, `docker/Dockerfile`, `docker/prepare-runtime.sh`, `docker/http-smoke.php`, `docker-compose.ci.yml`).

`.rr.yaml` has the FastCGI listener (`http.fcgi.address: tcp://0.0.0.0:9000`) next to the HTTP listener on 8001, which stays for the health check and the smoke
test. The `tasks` pipeline uses the `boltdb` driver with the file `/app/temp/queue/tasks.db`, inside the persistent `./temp` mount, so queued tasks survive a
restart; `cache:clean`, the other cache commands and `prepare-runtime.sh` do not touch `temp/queue/`. The dev NGINX uses `fastcgi_pass app:9000` with the production
parameters (`HTTP_HOST`, `HTTPS`, `X-Forwarded-*` replaced), so development exercises the production path, and `docker/http-smoke.php` sends FastCGI requests to
`/up` and `/` (`HTTP_SMOKE_FASTCGI_ADDRESS`, set in `docker-compose.ci.yml`).

Migration: copy the changes of the files above. In a deployed stack the run directory's `.rr.yaml` is mounted over the image's: give it the `fcgi` listener (if
it has none) and the `boltdb` pipeline with the same file path, and create `./temp/queue` there; tasks that are only in the old `memory` queue are lost at the
switch. Never delete `temp/queue/` together with the caches.

### 2026-11-23: LSR CSRF check does not read `X-Forwarded-*`

Affects: `lsr-inertia` / layer `lsr/base` (`src/Http/Middleware/BrowserCsrfMiddleware.php`, `tests/Http/BrowserCsrfMiddlewareTest.php`).

Checked against RoadRunner over FastCGI: the middleware worked behind NGINX, but it preferred `X-Forwarded-Proto` and `X-Forwarded-Host` over the request, so a
client could forge them whenever the proxy did not replace them (a plain `include fastcgi_params` does not). It now takes the public origin from the request itself:
the scheme of the request URI and the `Host` header, which RoadRunner builds from the `HTTPS` and `HTTP_HOST` FastCGI parameters.

Migration: replace the middleware and its test. The NGINX in front of the application must pass `HTTPS` and `HTTP_HOST` (the host's `lsr-fastcgi.conf` and the dev
`nginx.conf` do); a proxy that terminates TLS and talks plain HTTP to RoadRunner would now fail the origin check.

### 2026-11-23: LSR HTTP client service and a network guard in the tests

Affects: `lsr-inertia` / layer `lsr/base` (`composer.json`, `phpunit.xml`, `config/di/services-common.neon`, `src/Http/Client`, `tests/Support`, `tests/Fixtures`, new tests).

The outgoing HTTP client is the DI service `http.client` (`App\Http\Client\CurlHttpClient`, PSR-18, typed `Psr\Http\Client\ClientInterface`), and a test replaces
it with `Tests\Support\Http\FakeHttpClient::install(App::getContainer())`. The PHPUnit extension `Tests\Support\Network\NetworkGuardExtension` (registered in
`phpunit.xml`) makes every `http(s)` stream request to a host other than localhost throw; raw sockets and cURL are not intercepted. `phpunit.xml` excludes the
groups `sandbox` and `quarantine`. `composer test` and `test:parallel` no longer set `XDEBUG_MODE=coverage`; `composer test:coverage` does. `ext-curl` is required.

Migration: copy `src/Http/Client`, `tests/Support`, `tests/Fixtures`, the `http.client` service and the new tests, add the `<groups>` and `<extensions>` blocks to
`phpunit.xml`, `ext-curl` to `composer.json` and the three scripts, and replace direct HTTP calls in the code by a service that depends on `ClientInterface`.

### 2026-11-23: LSR frontend tree, scripts and checks follow the Inertia Vue guideline

Affects: `lsr-inertia` / layer `lsr/base` (`assets/js`, `components.json`, `eslint.config.js`, `vitest.config.ts`, `.prettierignore`, `package.json`).

`assets/js/components/ui` moved to `assets/js/design-system/ui`, `assets/js/lib/utils.ts` (and its test) to `assets/js/utils/classes.ts`, and a curated
`assets/js/design-system/index.ts` exports `AppButton`; `Home.vue` imports it from `@/design-system`. `components.json` aliases point there (`utils` is
`@/utils/classes`, `ui` is `@/design-system/ui`, the `lib` alias is gone). ESLint restricts imports (application code must not import `@/design-system/ui`;
the design system must not import Inertia, pages, components or layouts), `vitest.config.ts` has the `shared`/`isolated` project split of the Laravel template, and the
`lint` script became `eslint:fix`, so the scripts are `eslint`, `eslint:fix`, `format:check`, `format`, `tsc`, `build` and `test`.

Migration: move the folders and fix the imports (`@/lib/utils` becomes `@/utils/classes`, `@/components/ui/...` becomes `@/design-system/ui/...` inside the design
system and an `App*` export of `@/design-system` elsewhere), update `components.json`, `.prettierignore` and the ESLint ignore path, copy the two
`no-restricted-imports` blocks and the Vitest config, rename `lint` to `eslint:fix` and update scripts or CI that call it.

### 2026-11-23: LSR pnpm install hardening and `pnpm audit` in CI

Affects: `lsr-inertia` / layer `lsr/base` (`pnpm-workspace.yaml`, `Jenkinsfile`).

`pnpm-workspace.yaml` gets `minimumReleaseAge: 1440` and `auditConfig.ignoreGhsas` (the existing `allowBuilds` stays). `pnpm audit` runs in CI. Five advisories in
dev-only packages (Vite's optional `stylus` peer and the shadcn-vue CLI) cannot be fixed yet and are listed with the reason and the review date 2026-12-23.

Migration: add the two settings to `pnpm-workspace.yaml`, run `pnpm audit` and fix or list (with reason and review date) what it reports.

### 2026-11-23: LSR `Jenkinsfile` is composed from the existing steps

Affects: `lsr-inertia` / layer `lsr/base` (`Jenkinsfile`).

`lsrPipeline` does not exist yet (plan J4), so the file composes the library steps that do: `fullPhpTest` (PHPStan, `composer cs`, tests, `composer audit`),
`fullNodeTest` (ESLint, Prettier, `tsc`, Vitest, `pnpm audit`, build), a local build of the production image with `dockerComposeSmokeTest`, then
`dockerBuildMultiArch` and `deployKomodoStack` from `main` and `master`. A comment names the planned one-call `lsrPipeline`; set `image` and `stack` in the file.

Migration: replace the `Jenkinsfile` and set `image` (and `stack` to deploy). When `lsrPipeline` is released, the file becomes that one call.

### 2026-11-23: LSR guidelines 0.2, sync on `composer update`, no Satis, MariaDB 12.3, LFS carve-out and an operations README

Affects: `lsr-inertia` / layer `lsr/base` (`merge/composer.json`, `merge/esoul-guidelines.json`, `append/.gitattributes`, `docker-compose.yml`, `docker-compose.ci.yml`, `README.md`).

`esoul-cz/guidelines` is `^0.2`, and `composer.json` has `"post-update-cmd": ["esoul-guidelines sync"]`. The guideline layers now include `package/mutation-testing`
(the template requires `infection/infection`). The `repositories` entry for `packages.esoul.cz` is gone: every dependency resolves from Packagist. The dev and CI
MariaDB is `12.3`, the series of the production server. `.gitattributes` re-includes `assets/js/**` and `assets/css/**` out of Git LFS, where `common` sends
`assets/**` (the Vite sources live there). The application gets an operations `README.md` (ports, commands, the persistent paths `./upload`, `./logs`, `./temp`
and `./temp/queue/tasks.db`).

Migration: `composer require --dev esoul-cz/guidelines:^0.2`, add the `post-update-cmd`, add `package/mutation-testing` to `esoul-guidelines.json` and run
`esoul-guidelines sync`; remove the `repositories` entry and run `composer update --lock`; use `mariadb:12.3` in both compose files; append the two lines to
`.gitattributes` (files already committed to LFS stay there until `git lfs migrate export --include="assets/js/**,assets/css/**"`); write the operations README.
### 2026-11-23: The Laravel skeleton is re-synced

Affects: layer `laravel/skeleton` (no variant output changes).

`bin/templates skeleton:sync` strips `tests/TestCase.php`, which `laravel/base` overwrites anyway (the committed skeleton still had it).

Migration: none.

### 2026-11-23: `laravel-lunar` is published with a "no Lunar guideline layer yet" note

Affects: `laravel-lunar` / layer `laravel/lunar` (`layer.json`, `README.md`).

There is no `package/lunar` guideline layer (it is written from the first Lunar project, Indcom, plan G3); `esoul-guidelines` skips the detected layer. The project README and the layer description say so and state what applies until then: the Laravel rules, with Lunar specifics decided in ADRs. The variant is otherwise unchanged (Lunar 1.x with its Filament 4 panel).

Migration: none.

### 2026-11-23: Filament variants: a generated panel theme

Affects: `laravel-filament`, `laravel-inertia-filament` (and the backend of `laravel-cms`) / layers `laravel/filament` (`resources/css/filament/admin/theme.css`, `AdminPanelProvider`), `laravel/base` and `laravel/inertia-vue` (`vite.config.*`, `tests/TestCase.php`).

The admin panel is themed as the Filament guideline asks: `resources/css/filament/admin/theme.css` (generated with `php artisan make:filament-theme admin --pm=pnpm`, with the `@source` of `app/Infrastructure/Filament`) is a Vite entry and registered with `viteTheme()`. Both Vite configs build every `resources/css/filament/*/theme.css` they find, so a second panel's theme needs no config change. `laravel/base` now ships its own `vite.config.js` (the upstream one plus that glob), and `tests/TestCase.php` calls `withoutVite()` for every variant (the PHP tests run before the assets are built).

Migration: copy the theme file, add `->viteTheme('resources/css/filament/admin/theme.css')` to the panel, add `...globSync('resources/css/filament/*/theme.css')` to the `input` of the Vite config (`import { globSync } from 'node:fs'`), call `$this->withoutVite()` in `TestCase::setUp()`, and run `pnpm install && pnpm build`.

### 2026-11-23: `laravel/inertia-vue`: script names, Wayfinder form variants, preload cap

Affects: `laravel-inertia`, `laravel-inertia-filament`, `laravel-lunar` / layer `laravel/inertia-vue` (`package.json`, `vite.config.ts`, `bootstrap/app.php`, `components.json`).

The `lint` script (an alias of `eslint`) is removed; the scripts are `eslint`, `eslint:fix`, `format:check`, `format`, `tsc`, `build` and `test`. The Wayfinder plugin runs with `formVariants: true`, matching `wayfinder:generate --with-form` of the production image. `bootstrap/app.php` caps the preload `Link` headers with `AddLinkHeadersForPreloadedAssets::using(limit: 25)` (a safety net against oversized FastCGI response headers, not a budget). The shadcn `lib` alias is dropped from `components.json`; `utils` already points at `@/utils/classes`.

Migration: delete the `lint` script (use `pnpm eslint`), pass `{ formVariants: true }` to `wayfinder()` in `vite.config.ts`, add the middleware to `$middleware->web(append: [...])`, remove `"lib": "@/lib"` from `components.json`.

### 2026-11-23: Laravel variants: local-only seed data, UTC for plain PHP, LFS assets out of the build context, pinned Mailpit

Affects: `laravel-inertia`, `laravel-filament`, `laravel-inertia-filament`, `laravel-lunar` (and the backend of `laravel-cms`) / layer `laravel/base` (`database/seeders`, `docker/*/php.ini`, `.dockerignore`, `docker-compose.yml`, `docker/production/Dockerfile`).

`DatabaseSeeder` no longer creates `test@example.com` everywhere: that account lives in a new `DemoSeeder`, which `DatabaseSeeder` calls only when the application runs in the `local` environment. `date.timezone` of both `php.ini` files is `UTC` (it was `Europe/Prague`; Laravel's `app.timezone` was already UTC). `.dockerignore` excludes `assets` (Git LFS client material). The production Dockerfile runs `wayfinder:generate --with-form` and its header says that nginx runs on the host (the image has no web server). Mailpit is pinned to `axllent/mailpit:v1.34` and the MariaDB tag `12.3` is documented as the production series (`mariadb_series` of the ansible role).

Migration: move any seeded account into a local-only seeder, set `date.timezone=UTC` in both `php.ini` files (apply the business time zone only where a date is shown), add `assets` to `.dockerignore`, use `--with-form` in the Wayfinder step of the Dockerfile, and pin the Mailpit image. A project on another MariaDB series than the server keeps its own tag until it migrates.

### 2026-11-23: Laravel variants: an operations README, port 8080 in `.env.example`, OTEL placeholders

Affects: `laravel-inertia`, `laravel-filament`, `laravel-inertia-filament`, `laravel-lunar` (and the backend of `laravel-cms`) / layer `laravel/base` (`README.md`, `.env.example`).

The project README is an operations README (requirements, setup, ports 8080 / 5173 / 8025, commands, configuration, troubleshooting) instead of the Laravel marketing text of the skeleton. `.env.example` defines `APP_PORT=8080` first and builds `APP_URL` from it (it was `http://localhost:8000`, a port nothing serves). It also carries the `OTEL_*` placeholders for the OTLP export to the host collector (`OTEL_PHP_AUTOLOAD_ENABLED=false`: the `opentelemetry` PHP extension is in the base image, the SDK is added by the project that switches it on; the README says how).

Migration: replace the README with the project's own operations README (the template's is a starting point), set `APP_URL` to `http://localhost:${APP_PORT}` after `APP_PORT=8080`, and add the `OTEL_*` block to `.env.example`.

### 2026-11-23: Laravel variants: the image healthcheck also requests `/up`

Affects: `laravel-inertia`, `laravel-filament`, `laravel-inertia-filament`, `laravel-lunar` (and the backend of `laravel-cms`) / layer `laravel/base` (`docker/production/Dockerfile`, `docker/production/healthcheck`).

The healthcheck still reports a Supervisor program that is not `RUNNING`, and now also sends a FastCGI request for `/up` straight to php-fpm (`cgi-fcgi` from the apk package `fcgi`, installed in the `base` stage next to Supervisor) and fails unless it answers `200`: the deployment guideline's "the image's HEALTHCHECK requests `/up`", with no web server in the image. The request shows in the php-fpm access log every 30 seconds.

Migration: add `fcgi` to the `apk add` line of the `base` stage and replace `docker/production/healthcheck` with the template's.

### 2026-11-23: Laravel variants: a Money value object, cast and formatter

Affects: `laravel-inertia`, `laravel-filament`, `laravel-inertia-filament`, `laravel-lunar` (and the backend of `laravel-cms`) / layer `laravel/base` (`app/Domain/ValueObjects`, `app/Infrastructure/Casts/MoneyCast.php`, `config/money.php`, `tests`, `composer.json`, `.env.example`).

`App\Domain\ValueObjects\Money` (integer minor units, a `Currency` backed enum with exponents, add, subtract, multiply with one rounding mode, `allocate`, comparisons, overflow as `ArithmeticError`), `MoneyFormatter` (integer and string arithmetic only, no float) and `App\Infrastructure\Casts\MoneyCast` (a `*_currency` sibling column, `config('money.default_currency')` as the fallback, `MONEY_DEFAULT_CURRENCY`) make the money rules of the guidelines hold out of the box. It is an own class, not `moneyphp/money`, because the rules forbid the float and numeric-string entry points of a general library (reasons in `layers/laravel/base/README.md` and the class comment). `ext-bcmath` is required.

Migration: optional. Copy the files above to adopt it; a project that already has its own money type keeps it (and its money ADR).

### 2026-11-23: Laravel variants: `TRUSTED_PROXIES` is wired

Affects: `laravel-inertia`, `laravel-filament`, `laravel-inertia-filament`, `laravel-lunar` (and the backend of `laravel-cms`) / layers `laravel/base` (`bootstrap/app.php`, `config/proxy.php`, `app/Infrastructure/Http/Middleware/TrustProxies.php`, `.env.example`) and `laravel/inertia-vue` (`bootstrap/app.php`).

The deployment guideline names a `TRUSTED_PROXIES` setting, but nothing read it. `App\Infrastructure\Http\Middleware\TrustProxies` now reads `config('proxy.trusted')` (fed by `TRUSTED_PROXIES`: addresses or CIDR ranges, comma-separated) and replaces the framework middleware in `bootstrap/app.php`. Empty trusts nobody, which is what the host NGINX with FastCGI needs; `*` is refused. A feature test checks that forwarded headers from any other address are ignored.

Migration: copy `TrustProxies.php`, `config/proxy.php` and `tests/Feature/Http/TrustProxiesTest.php`, add `$middleware->replace(\Illuminate\Http\Middleware\TrustProxies::class, TrustProxies::class)` to `withMiddleware()` in `bootstrap/app.php`, and add `TRUSTED_PROXIES=` to `.env.example`. A stack behind the host NGINX sets nothing; a stack behind another proxy lists its address.

### 2026-11-23: Laravel variants: hardened pnpm installs, unfiltered audit, pnpm in the setup script

Affects: `laravel-inertia`, `laravel-filament`, `laravel-inertia-filament`, `laravel-lunar` / layers `laravel/base` (`pnpm-workspace.yaml`, `.npmrc`, `composer.json`, `Jenkinsfile`) and `laravel/inertia-vue` (`Jenkinsfile`).

`pnpm-workspace.yaml` carries the install hardening of the dependencies guideline: `minimumReleaseAge: 1440`, an empty `allowBuilds` and an empty `auditConfig.ignoreGhsas` (the `ignoreScripts: true` it replaces is gone). `.npmrc` no longer sets `ignore-scripts` and `audit` (pnpm 12 ignores them). The `setup` Composer script runs `pnpm install` and `pnpm build` instead of npm. The Jenkinsfile runs the unfiltered `pnpm audit` as `nodeStaticChecks`, not only critical advisories.

Migration: replace the keys of `pnpm-workspace.yaml` as above (`allowBuilds` lists any package that needs an install script; an ignored advisory goes into `ignoreGhsas` with a reason and a review date), strip the two keys from `.npmrc` (keep the file, the production Dockerfile copies it), make `scripts.setup` a string that points at a `setup:steps` list using `pnpm install` and `pnpm build`, and add `nodeStaticChecks: [[name: 'Dependency audit', command: 'pnpm audit']]` to `laravelPipeline`.

### 2026-11-23: Laravel variants: guidelines 0.2 with their package layers, synced on `composer update`

Affects: `laravel-inertia`, `laravel-filament`, `laravel-inertia-filament`, `laravel-lunar` / layers `laravel/base` (`composer.json`), `laravel/inertia-vue` and `laravel/filament` (`esoul-guidelines.json`).

`esoul-cz/guidelines` is `^0.2`, and `post-update-cmd` runs `esoul-guidelines sync` after `boost:update`, so the generated guidelines never lag behind the installed package. `laravel/inertia-vue` now declares `package/laravel-inertia` next to `package/inertia-vue`, and `laravel/filament` declares `package/filament`; `laravel-lunar` still has no Lunar layer (see its own entry).

Migration: in `composer.json` raise the constraint to `^0.2` and add `"esoul-guidelines sync"` to `scripts.post-update-cmd` after `@php artisan boost:update --ansi || true`; add `package/laravel-inertia` (Inertia projects) and `package/filament` (Filament projects) to `esoul-guidelines.json`; run `composer update esoul-cz/guidelines` and commit the synced guidelines.

### 2026-11-23: The Laravel variants no longer add the Satis repository

Affects: `laravel-inertia`, `laravel-filament`, `laravel-inertia-filament`, `laravel-lunar` / layer `laravel/base` (`composer.json`).

The `repositories` entry for `https://packages.esoul.cz` is gone: `esoul-cz/laravel-cqrs`, `esoul-cz/cqrs` and `esoul-cz/guidelines` resolve from Packagist (the Satis repository only mirrored them). A project adds the entry back when it takes a private package.

Migration: remove the `repositories` entry from `composer.json` and run `composer update --lock`.

### 2026-11-23: New variant `astro-ssr`

Affects: new variant `astro-ssr` / layer `astro/ssr`, `variants/astro-ssr.json`.

A minimal Astro 7 SSR application on Node for archetype `B-admin` (`common` and `astro/ssr`, self-contained: it does not use `astro/static`
or `astro/cms-client`): `@astrojs/node` standalone, SQLite through `node:sqlite`, numbered migrations that refuse to start on a skipped id,
run-once seeds, admin sign-in with scrypt hashes, server-side sessions and a login throttle, the first admin created with
`pnpm admin:create` (no seeded credentials), Zod-validated settings, middleware with security headers and a body limit, `/healthz`,
a multi-stage `Dockerfile` (tini, uid 10001, healthcheck, graceful SIGTERM), `docker-compose.yml`, a `Jenkinsfile` composed from the
existing steps (a one-call `astroPipeline` is planned), Vitest and Playwright specs and `pnpm verify`. No React, Effect, enquiries or
image handling: a project adds those itself.

Migration: none, new variant.

### 2026-11-23: `astro-laravel-cms` is split into `laravel-cms`, `astro-cms-frontend` and `astro-cms`; new `astro-static`

Affects: variants `laravel-cms` (new), `astro-cms-frontend` (new), `astro-cms` (new, the thin root), `astro-static` (new); variant `astro-laravel-cms` is removed /
layers `astro/static`, `astro/cms-client`, `astro-cms/root`, `laravel/cms`, `variants/*.json`.

The monorepo with `frontend/` and `backend/` directories is replaced by three repositories, as the Astro guidelines describe (a monorepo with two git submodules, each
half built and deployed on its own): `laravel-cms` (the backend, a normal Laravel variant), `astro-cms-frontend` (the Astro site, own `Jenkinsfile`, guideline layers and a
`FROM scratch` image) and `astro-cms` (README, `docs/contract.md`, `docker/nginx.example` and `bin/add-submodules`, which runs `git submodule add` for the two
repositories). Each has its own `esoul-guidelines.json`. The contract check no longer needs `../backend`: the frontend keeps a copy of the golden export in `contract/`
and compares it with `../backend/tests/Fixtures/` only when that directory exists, otherwise only the schema version. `astro-static` is the same site without a CMS
(`deployStaticSite`, pages listed in `src/lib/site-pages.ts`); if it needs a form it starts its small backend from `laravel-cms`. The monorepo `Jenkinsfile`
(`astroCmsPipeline`) is gone: nothing is built from the root. The new Jenkinsfiles compose `fullNodeTest`, `buildStaticSite`, `dockerBuildMultiArch`, `deployKomodoStack`
and `deployStaticSite` and carry a marked comment for the planned `astroPipeline` / `staticSitePipeline`.

Migration: a project created from `astro-laravel-cms` keeps working as it is; to adopt the new shape, create `frontend` and `backend` as their own repositories
(history with `git subtree split --prefix=frontend` / `--prefix=backend`), apply the entries below to each, and replace the monorepo root with the layer `astro-cms/root`
(`bin/add-submodules`, `docs/contract.md`, the new `docker/nginx.example`; delete the root `Jenkinsfile`). Move `frontend/esoul-guidelines.json` content into each repository
(`framework/astro` for the frontend, `framework/laravel`, `package/filament`, `package/mutation-testing` for the backend) and run `esoul-guidelines sync` in each.

### 2026-11-23: Backend under a subdomain by default, path mode as an exception

Affects: `astro-cms` (and the monorepo of `astro-laravel-cms`) / layers `astro-cms/root` (`docker/nginx.example`, `README.md`), `laravel/cms` (`config/cms.php`, `CmsServiceProvider`,
`app/Infrastructure/Cms/AdminPathMode.php`, `append/.env.example`); `astro/cms-client` (`robots.txt`).

The NGINX example serves the site and the backend from one site definition with the backend on `admin.<domain>` (`APP_URL=https://admin.example.com`, host-only cookie,
never `.example.com`). The path mode (backend under `/admin` of the site's domain) is a commented exception: `SESSION_PATH=/admin` plus the new `CMS_ADMIN_PATH_MODE=true`,
which moves Livewire's update endpoint (it used to be `/livewire/update`, outside the cookie's path, so the panel could not work) to `/admin/livewire/update`. The backend
routes now include `/forms` and Livewire's `/livewire-<hash>/` prefix; `robots.txt` of the frontend disallows `/forms/` and `/livewire`.

Migration: a project on the same domain sets `SESSION_PATH=/admin` and `CMS_ADMIN_PATH_MODE=true` and adds `/forms` to the backend location of nginx; a project that can
move to a subdomain follows the new example (backend `.env`: `APP_URL`, `CMS_FORMS_ALLOWED_ORIGINS`; frontend: `cmsApiUrl` in the `Jenkinsfile`). Add the new
`cms.admin_path_mode` key, `AdminPathMode.php` and the provider hook from the layer.

### 2026-11-23: Contract v1 gets optional page fields `updatedAt`, `noindex`, `ogImage`

Affects: `laravel-cms`, `astro-cms-frontend`, `astro-cms` / layers `laravel/cms` (exporter, `Page`, pages migration, `PageResource`, `SampleContent`, golden export),
`astro/cms-client` (`schema.ts`, fixture, `contract/`), `astro-cms/root` (`docs/contract.md`).

Every exported page carries `updatedAt` (when the page itself was saved, ISO 8601), `noindex` and its own `ogImage` (the site image is the fallback). The frontend schema
accepts all three as optional, so an older backend still builds. The admin has a "Hide from search engines" switch and a social image upload per page.

Migration: add the columns `noindex` (boolean, default false) and `og_image` (string, nullable) to `pages` in a new migration, copy `Page.php`, the exporter, `PageResource.php`,
`SampleContent.php` and regenerate the golden export (`GOLDEN_UPDATE=1 php artisan test --filter=GoldenExportTest`); in the frontend copy `schema.ts`, run `pnpm contract:sync`.

### 2026-11-23: Sitemap `lastmod`, `llms.txt`, Markdown versions, SEO spec and a Vue island in the Astro templates

Affects: `astro-static`, `astro-cms-frontend` / layers `astro/static`, `astro/cms-client`.

- The sitemap carries `lastmod` from the page's `updatedAt` (CMS) or `src/lib/site-pages.ts` (static), never the build time; `noindex` pages stay out of the sitemap.
- `llms.txt` is generated from the same data as the pages (`src/pages/llms.txt.ts`, helper `src/lib/seo/llms.ts`); the CMS frontend also publishes Markdown versions
  (`/index.md`, `/<slug>.md`, advertised with `<link rel="alternate" type="text/markdown">`) and has one Vue island, the mobile menu (`@astrojs/vue`, `vue-tsc`, `eslint-plugin-vue`,
  Vitest). `BaseLayout` gets a `header` slot, a default Open Graph image (`public/og-default.png`, replace it) and the `markdownHref` prop.
- `pnpm verify` also checks `lastmod` on every sitemap entry, `llms.txt` and, with a CMS, the Markdown versions and the `noindex` flags of the export.
- Playwright gets the network guard (`e2e/fixtures.ts`: every request to another origin is aborted unless a spec routes it) and `e2e/seo.spec.ts` (title at most 60 and
  description 110-155 characters, one `h1`, canonical, Open Graph with image, `robots.txt`, `llms.txt`).

Migration: copy the changed files of the layers; list every indexable page in `src/lib/site-pages.ts` (static) and give pages descriptions of 110-155 characters; replace
`import { test } from '@playwright/test'` by `./fixtures` in the specs; with a CMS run `pnpm install` (new dependencies) and `pnpm contract:sync`.

### 2026-11-23: Astro scripts aligned, pnpm hardening, scratch image and Jenkinsfiles

Affects: `astro-static`, `astro-cms-frontend` / layers `astro/static`, `astro/cms-client`.

`lint` / `lint:fix` are now `eslint` / `eslint:fix`, `test` runs Vitest and `check` is `astro check` plus `vue-tsc --noEmit` with a CMS; `pnpm-workspace.yaml` gains `auditConfig.ignoreGhsas`
(empty; an entry needs a reason and a review date); `.prettierignore` skips the generated guideline files. `astro/cms-client` ships the multi-stage `Dockerfile` (`pnpm build`
and `pnpm verify` against the real export, final stage `FROM scratch` with `dist/` only) and `.dockerignore`. Both Jenkinsfiles run the `Checks` stage (lint, format, type check,
Vitest, audit, build and verify, Playwright) and then `deployStaticSite` (`astro-static`) or `dockerBuildMultiArch` + `deployKomodoStack` (CMS, with the Publish callback).
The image build takes the export token as a build argument (it exists only in the build stage) until `astroPipeline` can pass a BuildKit secret.

Migration: rename the scripts in `package.json`, `Jenkinsfile`, READMEs and any CI; add `auditConfig` to `pnpm-workspace.yaml`; a CMS site replaces its monorepo `deployStaticSite`
delivery by the image (`Dockerfile`, `.dockerignore`, `Jenkinsfile`); the host NGINX serves `/_astro/` from `current` (the deploy hook of the stack replaces `deployStaticSite`'s shared directory).

### 2026-11-23: Form endpoint in `laravel-cms`

Affects: `laravel-cms` (and the `backend/` of `astro-laravel-cms`) / layer `laravel/cms` (`config/cms.php`, `CmsServiceProvider`, `routes/forms.php`, `append/.env.example`).

`POST /forms/contact` (route `forms.contact`) takes the contact form of the static site: a public endpoint outside `/cms-api`, without the `web`
middleware (no CSRF token, session or cookie). It checks the `Origin` against `CMS_FORMS_ALLOWED_ORIGINS`, then runs the pipeline honeypot, rate limit per
client (address stored only as an HMAC), reCAPTCHA v3, delivery (a `form_submissions` row plus an e-mail to `CMS_FORMS_RECIPIENTS`) and a last-resort file
`storage/app/private/forms-last-resort/YYYY-MM.jsonl`. A plain post is answered with a 303 to `return_to` (`?form=sent` or `?form=<error code>`, fragment
`#form-result`), a JSON client gets `{status, code, message}`. The admin has a read-only "Form submissions" resource. See `docs/forms.md`.

Migration: copy the layer's new files (`app/Application/Contract/Cms/Form*.php`, `CaptchaVerifier.php`, `app/Domain/Cms/Form*.php`, `CaptchaVerdict.php`,
`SubmitFormCommand*.php`, the `Form*`/`Recaptcha*`/`ContactForm*`/`LastResortFile`/`CacheFormRateLimiter`/`ConfiguredFormRecipients`/`ClientAddressHasher`
classes, `FormSubmission` model and factory, the `FormSubmissions` Filament resource, `app/Infrastructure/Mail`, `resources/views/mail`, `routes/forms.php`,
`docs/forms.md`, the `Forms*` tests) and merge `CmsServiceProvider` and the `forms` array of `config/cms.php`. Run `php artisan migrate` (new table
`form_submissions`). Set `CMS_FORMS_ALLOWED_ORIGINS` (the site, e.g. `https://example.com`), `CMS_FORMS_RECIPIENTS`, `CMS_FORMS_RECAPTCHA_SECRET` (required in
production: the endpoint answers 503 without it) and `CMS_FORMS_RECAPTCHA_MIN_SCORE`; use `CACHE_STORE=file` or `database`. Route `/forms` to the backend in
nginx (next to `/cms-api` and the admin). The frontend posts the form to `<backend>/forms/contact`.

### 2026-11-23: The Laravel variants are published from `main`

Affects: the builder (`bin/templates publish`, `Jenkinsfile`); variants `laravel-inertia`, `laravel-filament`, `laravel-inertia-filament`,
`laravel-lunar` are published to `eSoul-cz/template-<variant>`. No template output changes.

After the builder checks, the `Jenkinsfile` of `main` builds each of these variants, runs their own checks (composer install, PHPStan,
code style, tests, pnpm audit, lint, typecheck, tests, build) and, only when all passed, runs `bin/templates publish <variant>`: one commit
whose tree is exactly the build, with the source commit in `.esoul/template.json` (nothing is pushed when nothing changed). The LSR and
Astro variants follow when their pipelines exist.

Migration: none for projects. Publishing uses the existing Jenkins GitHub App credential `github-app-esoul`; the owner installs the App
on the `template-*` repositories with Contents: write and creates the Packagist packages with their GitHub webhooks (README, "Publishing flow").

### 2026-11-23: The builder repository adopts the guidelines

Affects: the builder only (`esoul-guidelines.json`, `docs/project_guidelines/`, `AGENTS.md`, `CONTEXT.md`, `composer.json`).

This repository follows the guidelines itself with the layers `general` and `profile/internal`, and `composer update` runs
`esoul-guidelines sync` (`post-update-cmd`). No template output changes.

Migration: none.

### 2026-11-23: Guidelines 0.2

Affects: every variant / the builder (`composer.json`, `composer.lock`).

The builder requires `esoul-cz/guidelines` `^0.2` (it was `^0.1`, which for a `0.x` release can never resolve to 0.2) and renders the
guidelines of every variant with it: `dependencies.md` and `public-website.md` are new, the severity names changed. The layers of each
stack declare the guideline layers they need through their own `merge/esoul-guidelines.json`.

Migration: in the project raise the constraint to `^0.2`, run `composer update esoul-cz/guidelines`, then
`vendor/bin/esoul-guidelines sync` and commit the result. A project without Composer (a static Astro site) updates the global
installer instead (`composer global update esoul-cz/guidelines`).

### 2026-11-23: PR template and CONTEXT.md follow the workflow guideline

Affects: every variant / layer `common` (`.github/PULL_REQUEST_TEMPLATE.md`, `CONTEXT.md`).

The PR template gets a **Deploy notes** line (new or changed configuration, secrets, buckets, a migration that needs a backup first,
or `none`), `Bez testu:` becomes `No test:`, the mutation testing checkbox is gone (mutation testing has no gate, see the
`package/mutation-testing` guideline), and a new glossary term may land in a stacked PR. `CONTEXT.md` states that a commit message
starts with an uppercase letter (the example is `:sparkles: [checkout] Add delivery selection`) and gains the `Tracker` and
`Sources of truth` sections, both `TBD`.

Migration: optional. Copy the changed lines of `.github/PULL_REQUEST_TEMPLATE.md` into the project's template, and add the
`Tracker` and `Sources of truth` sections to `CONTEXT.md` (fill them in, or keep `TBD`).

## 2026-11-22: LSR requires PHP ^8.5

Affects: `lsr-inertia` / layer `lsr/base` (`composer.json`).

`require.php` is `^8.5` instead of `>=8.5`: every PHP 8 release from 8.5 on (8.6 included), but not an untested PHP 9.

Migration: optional; change `"php": ">=8.5"` to `"php": "^8.5"` in `composer.json` and run `composer update --lock`.

## 2026-11-22: LSR uses the shared coding standard

Affects: `lsr-inertia` / layer `lsr/base`; the builder (code quality only).

`.php-cs-fixer.php` of the LSR template builds its config with `ESoul\CodingStandard\Config::create()` from `esoul-cz/coding-standard`
(the same rules, now kept in one package) instead of a copied rules array; `friendsofphp/php-cs-fixer` comes in through that package.
The builder itself is now checked with PHPStan (level max) and the same coding standard; its output is unchanged.

Migration: `composer remove --dev friendsofphp/php-cs-fixer`, `composer require --dev esoul-cz/coding-standard:^0.1`, then in
`.php-cs-fixer.php` add `use ESoul\CodingStandard\Config;` and replace the rules with
`return Config::create($finder, __DIR__ . '/temp/tools/php-cs-fixer.cache');` (as the template's file does), and run `composer cs`.
Project-specific rule changes go into `->setRules([...Config::rules(), ...])`.

## 2026-11-22: Guidelines 0.1.1

Affects: all variants / the builder (`composer.lock`).

The builder renders the project guidelines with `esoul-cz/guidelines` 0.1.1. It describes pnpm without corepack and names the
settings pnpm 12 still reads from `.npmrc` (auth, registry, TLS, proxy, `local-address`).

Migration: `composer update esoul-cz/guidelines` and `vendor/bin/esoul-guidelines sync`.

## 2026-11-19: Packages move to the esoul-cz vendor on Packagist

Affects: all variants / layers `laravel/base`, `lsr/base`, `astro-cms/root`, `variants/*.json`, the builder.

Template packages are `esoul-cz/template-<variant>` and the guidelines installer is `esoul-cz/guidelines`, published on Packagist
(packages.esoul.cz mirrors them); the `esoul` vendor on Packagist belongs to another maintainer. The builder requires
`esoul-cz/guidelines` itself, so `bin/templates build` renders the guidelines without `--guidelines-bin`.

Migration: in `composer.json`, replace `esoul/guidelines` with `esoul-cz/guidelines` (`^0.1`) in `require-dev` and run
`composer update esoul-cz/guidelines`.

## 2026-11-18: Node 26 and the latest pnpm everywhere

Affects: all variants with a Node toolchain (`laravel-inertia`, `laravel-filament`, `laravel-inertia-filament`, `laravel-lunar`,
`lsr-inertia`, `astro-laravel-cms`) / layers `laravel/base`, `laravel/inertia-vue`, `astro/static`, `lsr/base`, `astro-cms/root` (Jenkinsfile).

Node 26 (`.nvmrc`, Dockerfiles, Jenkinsfiles) and the latest pnpm (12.21.0 at the time) replace the previous pins. Node 26 has no
corepack, so Docker Node stages install pnpm with `npm install --global pnpm@${PNPM_VERSION}`. pnpm 12 reads only auth, registry, TLS, proxy
and `local-address` settings from `.npmrc` and ignores `onlyBuiltDependencies`: build allow-lists are `allowBuilds`, and `ignoreScripts`,
`publicHoistPattern` and `minimumReleaseAge` live in `pnpm-workspace.yaml`.

Migration: update `.nvmrc`, `engines.node`, the `packageManager` field, the Dockerfile Node/pnpm stages and the `nodeImage` of the
Jenkinsfile; convert `onlyBuiltDependencies` to `allowBuilds` and move every other pnpm setting (not auth, registry, TLS, proxy or
`local-address`) from `.npmrc` to `pnpm-workspace.yaml`; run `pnpm install` and commit the lock file.

## 2026-11-18: The admin of the CMS can live on a subdomain

Affects: `astro-laravel-cms` / layer `astro-cms/root` (`docker/nginx.example`, `README.md`, `docs/contract.md`).

`docker/nginx.example` documents both placements: the admin on the same domain under `/admin` (the existing, still default layout) and
on `admin.<domain>` (a second server block that proxies `/admin`, `/livewire*`, `/cms-api`, `/up` to php-fpm and serves `/cms-media/`, `/_cms/`
and the panel assets; the Mode B blocks are complete, so uncommenting them gives a working configuration). The environment differences
(`APP_URL`, `SESSION_DOMAIN=null`, `cmsApiUrl`), why CORS is not needed (the static build fetches the export server-side) and the
`CMS_API_ALLOWED_IPS` requirement are written down; the root README has a "Where the admin lives" section on how to choose. No backend or
frontend code changed.

Migration: none for projects staying on one domain. To move the admin to a subdomain, take the Mode B blocks from `docker/nginx.example`, set
`APP_URL` to the admin host, point `cmsApiUrl` (Jenkinsfile) and `CMS_API_URL` at `https://admin.<domain>/cms-api/v1`, keep `SESSION_DOMAIN=null`
and add the DNS record.

## 2026-11-18: Template record by commit, licence handover and changelog

Affects: every variant / the builder (`bin/templates build`), `README.md`.

- `.esoul/template.json` is now `{"variant": ..., "commit": "<sha>"}` (the app-templates source commit the variant was built from; default
  `git rev-parse HEAD`, override `--commit=<sha>`). `--release=X.Y.Z` and the `version` key are gone; there are no template versions or tags.
- The root `composer.json` of every variant gets `post-create-project-cmd` steps (run before the layers' own ones such as `key:generate`) that move
  `LICENSE` to `.esoul/template-LICENSE` and set `license` to `proprietary` (also in `backend/composer.json` of `astro-laravel-cms`). The variant repository
  itself stays MIT. A variant entry's `into` directory may only contain letters, digits, `.`, `_`, `-` and `/`, because it is written unquoted
  into one of these steps.
- This file is the update interface for existing projects; variant repositories do not ship it, the update skill reads it from this repository.

Migration: projects created before this entry have no `commit` in `.esoul/template.json` (they may carry `version` or nothing). Set `commit` to the
first source commit whose entry you have applied, or let the update skill reconstruct it. Existing projects keep their current licence metadata;
change `license` to `proprietary` and move `LICENSE` to `.esoul/template-LICENSE` by hand if that is wanted.

## 2026-11-18: Guideline review: layering, tests, mail, mutation testing, ESLint

Affects: `laravel-inertia`, `laravel-filament`, `laravel-inertia-filament`, `laravel-lunar`, `astro-laravel-cms` / layers `laravel/base`,
`laravel/inertia-vue`, `laravel/filament`, `laravel/cms`; `lsr-inertia` / `lsr/base`; `astro-laravel-cms` / `astro/static`, `astro/cms-client`;
`common`.

- **Laravel layering** (`framework/laravel` guideline): Eloquent models (incl. `User`) in `App\Infrastructure\Models`, controllers and middleware in
  `App\Infrastructure\Http\*`, service providers in `App\Domain\Providers`, console commands in `App\Infrastructure\Console\Commands`;
  `esoul-cz/laravel-cqrs` is a runtime dependency with `config/cqrs.php` and `app/Domain/CQRS/{Command,Query}`. The layer rules are enforced by
  `tests/Unit/Architecture/LayerDependencyTest.php` (with `LayerRuleDetectionTest`). In `laravel/cms` the publish workflow is CQRS
  (`ExportContentQuery`, `GetPublishOverviewQuery`, `StartPublish`/`RefreshPublish`/`MarkPublishFailed`/`FinishPublish` commands) and
  `App\Application` only holds contracts and DTOs.
- **Rendered guidelines**: every variant ships `docs/project_guidelines/`, the guidelines block in `AGENTS.md` and `esoul-guidelines.lock`
  (rendered by the builder with `esoul-guidelines sync`); `esoul/guidelines` is a dev dependency. `common` adds `GLOSSARY.md`, `CONTEXT.md` keeps the
  conventions only, and the pull request template is in English.
- **Tests**: template tests follow the testing guidelines (`withoutVite()` in the base `TestCase`, parallel `composer test`, `phpunit.xml`
  strictness); `laravel/pao` is dropped.
- **Dev and quality**: Mailpit in the dev compose stack (`MAIL_MAILER=smtp`), `composer coverage`, `phpstan.neon` with `bleedingEdge`, Infection.
- **LSR**: health endpoint and local mutation testing.
- **Astro**: ESLint (flat config, `pnpm lint`) and a CSP smoke test (`smoke.spec.ts`).

Migration: layering changes touch most PHP files; follow `docs/project_guidelines/` and run the architecture tests, move files before adding new
code. Add `esoul-cz/laravel-cqrs`, `config/cqrs.php` and the CQRS directories, then run `vendor/bin/esoul-guidelines sync`. For the `astro-laravel-cms`
publish workflow, replace `PublishService` calls by the CQRS commands and queries. Remove `laravel/pao` from `composer.json`.

## 2026-11-18: First draft of the layered source

Affects: all variants (`laravel-inertia`, `laravel-filament`, `laravel-inertia-filament`, `laravel-lunar`, `lsr-inertia`, `astro-laravel-cms`) / all layers.

The layered source and the builder: layers `common`, `laravel/{skeleton,base,inertia-vue,filament,lunar,cms}`, `lsr/base`, `astro/{static,cms-client}`,
`astro-cms/root`; variants as listed in the README. The builder (`bin/templates build|list|skeleton:sync`) overlays `delete.txt`, `files/`, `merge/` (JSON) and
`append/` per layer, stamps the root `composer.json` (name, description, type, MIT) and renders the project guidelines. The `astro-laravel-cms` variant is
a monorepo (`frontend/` Astro 7 static site, `backend/` Laravel 13 + Filament 5 CMS with the Publish button that triggers a Jenkins build).

Migration: none (initial state).
