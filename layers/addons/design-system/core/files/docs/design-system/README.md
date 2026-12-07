# Design system

This project takes the eSoul design system: pages are composed only from components, and the components read only tokens. The `design-system` addon of the eSoul app
templates (`.esoul/template.json` lists it) wired it in. The rules are in the project guidelines (`docs/project_guidelines/`: `tools.md` › Design system, `frontend.md`, `testing.md`); this file is the how-to.

- The kit is the private npm package `@esoul-cz/ui` (GitHub Packages): the components, the layout primitives, the CSS layer skeleton and the token contract, the polyfill loader and the lint presets.
  Its public entry points are `@esoul-cz/ui/vue`, `@esoul-cz/ui/astro/<Name>.astro`, `@esoul-cz/ui/css/layers.css`, `@esoul-cz/ui/css/contract.css`, `@esoul-cz/ui/polyfills`,
  `@esoul-cz/ui/stylelint`, `@esoul-cz/ui/eslint/vue`, `@esoul-cz/ui/eslint/astro` and `@esoul-cz/ui/stories/*`. Nothing else of it is imported.
- This project owns its tokens (`tokens.css`), its composites (components composed from kit components) and the stories of those.

## What the addon did

An addon only adds ([ADR-0005](https://github.com/eSoul-cz/esoul-infrastructure/blob/master/docs/adr/0005-template-addons.md)), so the project still has what the template shipped before:
Tailwind, the shadcn-vue primitives and the `cn()` helper. Removing them is the migration below.

| What | Laravel (Inertia, Vue) | LSR | Astro |
| --- | --- | --- | --- |
| Token file | `resources/css/tokens.css` | `assets/css/tokens.css` | `src/styles/tokens.css` |
| CSS entry | `resources/css/app.css` | `assets/css/app.css` (today `tailwind.css`) | `src/styles/global.css` |
| Design-system entry | `@/design-system` (`resources/js/design-system/index.ts`) | `@/design-system` (`assets/js/design-system/index.ts`) | `src/components/ui/index.ts` |
| Project composites | `resources/js/design-system/` | `assets/js/design-system/` | `src/components/ui/` |
| Stories | beside each composite (`*.stories.ts`) | the same | the same |

Added by the addon:

- the dependency `@esoul-cz/ui` (`~0.1.0`: below 1.0 a minor version may break, so the range stays in one minor) and, as dev dependencies, Storybook, `stylelint` and `postcss-html` (stylelint reads `<style>` blocks of `.vue` and `.astro` files with it); the Astro variants also get `@astrojs/vue` and `vue`, because the kit's Vue components render as islands (`astro-static` registers the integration in `astro.config.mjs`);
- the scripts `stylelint`, `storybook` and `storybook:build`;
- `.storybook/` (`main.ts`, `preview.ts`; the Laravel and LSR variants also have `vite.config.ts`, a Vite config of its own for Storybook), which loads the stories of the project and the kit's (`@esoul-cz/ui/stories`);
- `stylelint.config.mjs` (the kit's preset; the kit's `contract.css` and the project's `tokens.css` are its reference files, so a `var(--x)` without a definition is an error);
- the token file with the contract's neutral values: **placeholders until the design is read**;
- the kit's ESLint preset in `eslint.config.js` (the slots `eslint-imports` and `eslint-configs`);
- the registry line in `.npmrc`, `minimumReleaseAgeExclude: ['@esoul-cz/*']` in `pnpm-workspace.yaml` (the kit's releases install at once; every other package still waits a day), `storybook-static/` in `.gitignore` and the guideline layer `package/design-system` in `esoul-guidelines.json` (run `esoul-guidelines sync`).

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

## Migration

Run it in one branch, with the person who reviews it, or let the `esoul-design-system` skill carry it out. A Filament panel keeps Tailwind: it is a separate UI with its own theme build
(`resources/css/filament/*/theme.css`), so in `laravel-inertia-filament` and `laravel-lunar` keep `tailwindcss`, `@tailwindcss/vite` and the Vite plugin for it and remove Tailwind from the Inertia side only.

1. **Install.** Set the token (above), then `pnpm install`. A Laravel project created before the addon also needs `esbuild: true` under `allowBuilds` in `pnpm-workspace.yaml` (Storybook bundles with it;
   the template has it since the entry "Laravel variants allow the build script of esbuild" of the template changelog), or the install stops with `ERR_PNPM_IGNORED_BUILDS`. An Astro project needs `astro` 7.4.9 or later (7.3.9 or later on the 7.3 line) for the Vue integration: with an older one `pnpm run build` fails on `virtual:astro:app-entrypoint/@astrojs/vue`; `pnpm update astro` fixes it.
2. **Remove what the kit replaces.**
   - Packages: `tailwindcss`, `@tailwindcss/vite`, `tw-animate-css`, `tailwind-merge`, `clsx`, `class-variance-authority`, `prettier-plugin-tailwindcss`, `shadcn-vue`, and `reka-ui` (it stays private inside the kit; no project imports it).
   - `components.json`, the `cn()` helper (`utils/classes.ts` and its test), the generated primitives `design-system/ui/` and the lines that mention them (the `design-system/ui/*` entries of `eslint.config.js` and `.prettierignore`, the `no-restricted-imports` block about `@/design-system/ui`).
   - The Tailwind Vite plugin (`vite.config.ts`; in Astro `vite.plugins` of `astro.config.mjs`), and `tailwindStylesheet` and `tailwindFunctions` in the Prettier config.
   - Utility classes in templates (`class="flex gap-4 ..."`), `@apply` and `@theme`: replace them with kit components, the layout primitives (`AppStack`, `AppCluster`, `AppGrid`, `AppSidebar`, `AppCenter`) and tokens. A page or layout has no `<style>` and no one-off CSS;
     what the kit cannot do becomes a variant or slot in the kit, or a project composite.
3. **Rewrite the CSS entry** (the table above has its path) to the kit's layers, the contract, then the project's tokens. Nothing else is imported there except what the design needs (fonts):

   ```css
   @import '@esoul-cz/ui/css/layers.css';
   @import '@esoul-cz/ui/css/contract.css';
   @import './tokens.css';
   ```

   In **LSR** rename `assets/css/tailwind.css` to `assets/css/app.css` and update its references: the Vite `entry` in `vite.config.ts`, `{asset 'assets/css/tailwind.css'}` in `templates/@layout.latte`, and `.storybook/preview.ts`.
4. **Rewrite the design-system entry** so it re-exports the kit and the project's composites: `export * from '@esoul-cz/ui/vue';` then `export { default as X } from './X.vue';` for each composite (Astro: `src/components/ui/index.ts` re-exports the composites; kit
   components are imported from `@esoul-cz/ui/astro/<Name>.astro`).
5. **ESLint.** The kit's preset is in `eslint.config.js` already. If one of the project's own `no-restricted-imports` blocks covers the same files, merge the patterns into one block: in a flat config the last block for a rule replaces the earlier options.
6. **Tokens and components from the design.** Read the Pencil design (through the Pencil MCP), then rewrite `tokens.css` and record the tokens in `tokens.md` and the components in `components.md`. The `esoul-design-system` skill does both. A person reviews it.
7. **Check.** `pnpm run stylelint`, `pnpm run eslint`, `pnpm run format:check`, the type check (`tsc`, or `check` in Astro), `pnpm test`, `pnpm run build`, and `pnpm run storybook` to see every component with the project's tokens.
   The project no longer needs the `shadcn-vue` skill; remove it from `skills-lock.json` and the agent skill directories.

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
