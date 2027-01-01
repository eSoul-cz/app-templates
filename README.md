# eSoul app templates (source)

Layered source of the eSoul application templates. Instead of maintaining several near-identical template repositories by hand, every
shared piece (editor config, Laravel base, Inertia/Vue, Filament, ...) lives once as a **layer**. A **variant** is an ordered list of
layers; the builder overlays them into a ready-to-use project.

The source is the GitHub repository `eSoul-cz/app-templates`; `esoul-infrastructure` attaches it as the submodule
`projects/templates/source/`. The built variants are published as `eSoul-cz/template-<variant>` (Packagist
`esoul-cz/template-<variant>`).

| Variant | Layers | Published, checks (`kind`) |
| --- | --- | --- |
| `laravel-inertia` | common, laravel/skeleton, laravel/base, laravel/inertia-vue, laravel/auth-inertia (the sign-in) | yes, `laravel` |
| `laravel-filament` | common, laravel/skeleton, laravel/base, laravel/filament | yes, `laravel` |
| `laravel-inertia-filament` | common, laravel/skeleton, laravel/base, laravel/inertia-vue, laravel/filament | yes, `laravel` |
| `laravel-lunar` | common, laravel/skeleton, laravel/base, laravel/inertia-vue, laravel/lunar | yes, `laravel` |
| `lsr-inertia` | common, lsr/base | yes, `lsr` |
| `laravel-cms` | common, laravel/skeleton, laravel/base, laravel/filament, laravel/cms | yes, `laravel` |
| `astro-static` | common, astro/static | yes, `astro` |
| `astro-cms-frontend` | common, astro/static, astro/cms-client | yes, `astro` (fixture source) |
| `astro-cms` | common, astro-cms/root (thin monorepo root; the frontend and the `laravel-cms` backend are its git submodules) | yes, `root` |
| `astro-ssr` | common, astro/ssr | yes, `astro` |

## Choosing a variant

| The project is | Variant |
| --- | --- |
| A business web application with its own screens (Vue frontend, with a sign-in) | `laravel-inertia` |
| An application whose admin is mostly data tables and forms (no custom frontend) | `laravel-filament` |
| Both: custom screens for users and a Filament admin | `laravel-inertia-filament` |
| An e-shop (Lunar owns the admin panel) | `laravel-lunar` |
| An application on the eSoul LSR packages (RoadRunner, Inertia and Vue) | `lsr-inertia` |
| A website without a CMS | `astro-static` |
| A website the client edits (headless CMS, the default for such a site) | `astro-cms` (root) + `astro-cms-frontend` + `laravel-cms` |
| A site that needs server code and a small admin of its own (an exception, needs an ADR) | `astro-ssr` |

Laravel is the default for a client application; take LSR when the product is built on the eSoul LSR packages (the existing LSR
products and internal tools). Astro static builds a plain website, Astro SSR a small application with an admin, and the CMS set (three
repositories: the root, the frontend and the backend) a website the client maintains. When none fits, say so in the first issue; the
lead decides.

The frontend is Vue in every variant that has one (Inertia pages, Astro islands); there is no React variant. A new project does not choose
React: eSoul keeps one frontend stack. A project that already uses React keeps it, and the guidelines have a layer for it
(`package/laravel-inertia-react`).

## Usage

```bash
composer install
bin/templates list                          # variants and their layers
bin/templates addons [--json]               # the addons of this repository and the variants each declares (the CI reads --json)
bin/templates build laravel-inertia         # → build/laravel-inertia/
bin/templates build --all --out=build       # every variant, each with its default addons
bin/templates build laravel-inertia --no-default-addons   # the styling-neutral base (no pages, layouts or CSS entry: not runnable alone; built, checked and, for Astro, verified by the CI)
bin/templates build laravel-inertia --addon=tailwind-shadcn   # an addon that conflicts with a default replaces it
bin/templates build laravel-inertia --commit=<sha>    # record another source commit in .esoul/template.json (default: HEAD of this repository)
bin/templates publish laravel-inertia --dry-run        # build and compare with template-laravel-inertia; `--repo=<url>` targets another repository (see "Publishing flow")
bin/templates build laravel-inertia --addon=<name|path|url>   # build the variant and apply an addon on top (see "Addons")
bin/templates addon:apply <name|path|url> <project-dir> [--no-install]   # take an addon in an existing project (see "Addons")
bin/templates skeleton:sync                 # refresh laravel/skeleton from upstream (default ^13)
vendor/bin/phpunit                          # builder tests (also: composer test)
composer phpstan                            # PHPStan, level max with the phpunit, strict and deprecation rules
composer cs                                 # PHP-CS-Fixer dry run with esoul-cz/coding-standard; `composer cs:fix` applies it
```

`build` empties `build/<variant>/` first, so output is reproducible and deterministic (sorted files, normalised JSON). All layers
of a variant are resolved before anything is deleted; an unknown layer or variant fails with a clear error and exit code 1.

CI is the `Jenkinsfile`: one call to `phpPackagePipeline` from the eSoul Jenkins libraries. It runs composer validate, PHPStan, the code
style check, composer audit, the builder tests and `bin/templates build --all` on PHP 8.5, then the tests on 8.4 and 8.6 after Composer
re-resolved the dependencies on that version. The builder supports PHP 8.4 and every later 8.x release (`^8.4`). On `main` the
`Jenkinsfile` then publishes the variants that declare `ci` (see "Publishing flow").

## Layout

```
bin/templates            builder CLI (Symfony Console)
src/                     builder code (Catalog, Builder, JsonMerger, Glob, SkeletonSync, Publisher, the Addon* classes, commands)
tests/                   PHPUnit tests (fixture layers are generated in a temp dir)
layers/<group>/<name>/   a layer, or layers/<name>/ for top-level ones (e.g. `common`)
  layer.json             {"description": "..."}
  files/**               copied into the target, later layers overwrite
  merge/**/*.json        deep-merged into the same relative path
  append/**              lines appended to the same relative path, skipping lines already present
  delete.txt             globs removed from the target before this layer's files are applied
variants/<variant>.json  ordered layer list, `addons` (addons the variant always carries, see "Addons a variant carries") and `defaultAddons` (addons every build applies unless asked otherwise, see "Addons")
addons/<name>.json       manifest of an addon (its layers live under layers/addons/<name>/, see "Addons")
e2e/astro-cms-publish/   end-to-end test of the CMS publisher (run on `main`, see "Publishing flow"; run.sh has its usage)
build/                   output (gitignored)
```

## Contract

Per layer, in this order, relative to the entry's `into` directory:

1. **`delete.txt`**: one glob per line (`#` comments and blank lines ignored), matched against the paths already in the target
   (files and directories; a matched directory is removed recursively). Globs: `*`/`?` stay within a path segment, `**` crosses
   segments, `**/` also matches zero directories, dotfiles match; no brace expansion.
2. **`files/**`**: copied, overwriting earlier layers (executable bit is preserved).
3. **`merge/**/*.json`**: merged into the same relative path (created when missing); `merge/esoul-guidelines.json` always merges
   into the variant root, whatever the entry's `into`, so a monorepo has one guideline config. Objects merge recursively, later wins for
   scalars, a `null` value removes the key (`laravel/base` drops the skeleton's `laravel/pao` this way), lists of scalars are
   unioned keeping first-seen order, other lists are replaced. Output is pretty-printed with 4
   spaces, unescaped slashes and a trailing newline. Non-JSON files in `merge/` are an error.
4. **`append/**`**: text lines appended to the same relative path (created when missing). A non-blank line already present in
   the file is skipped; blank lines are kept for spacing but never stacked. In a `.yaml`/`.yml` file, the indented lines under a
   top-level key the file already has (`overrides:`), and the comments right before them, go to the end of that key's block
   instead of the end of the file, so an entry never lands under another key.

Variant entry: `{"layer": "laravel/base", "into": "backend", "exclude": ["Jenkinsfile", ".github/**"]}`. `into` is a relative
subdirectory made of letters, digits, `.`, `_` and `-` (segments joined by `/`, no `..`), because the builder writes it unquoted into a
composer script; `exclude` globs are relative to the layer's `files/`, `merge/` and `append/` directories and skip matching files
(`delete.txt` is not affected).

A variant that is checked and published has a `ci` key, which says what its own CI runs (`bin/templates variants --json` lists it, the `Jenkinsfile` and the CI of
external addons read it, and the step `templateVariantChecks` of the Jenkins libraries turns it into commands). `kind` is required: `laravel` takes `js`
(`full` or `assets`, required) and `wayfinder` (whether routes are generated before the JS build, default `false`), `astro` takes `env` (variables of the check
container) and `extra` (further commands, run last), `lsr` and `root` take nothing else, and any other key is an error. Commands in `extra` must hold no double
quote, dollar sign or backtick and `env` values no space or shell operator, because they are embedded in `sh -c "..."` and `docker run -e`:
`{"kind": "astro", "env": {"CMS_SOURCE": "fixture"}, "extra": ["pnpm run fixture:check"]}`.

After all layers, the builder **stamps the root `composer.json`** with the variant's `name` and `description` (the file is created
with `type: project` if no layer ships one, which is the case for the variants without PHP, e.g. `astro-static`).
It also writes `.esoul/template.json` (`{"variant": "...", "commit": "<sha>", "declined": []}`): `commit` is the app-templates source commit the variant was
built from, `--commit=<sha>` (7 to 40 hex characters) or, by default, `git rev-parse HEAD` of this repository. When this directory is not
the top level of a git checkout (and no `--commit` is given) nothing is recorded. `declined` is the project's own list, empty at creation
(see "Updating existing projects").

The stamp also **prepends two steps to `scripts.post-create-project-cmd`** (list-union with the layers' own steps, e.g. Laravel's
`key:generate`, which keep running after them), because a project created from a template is no longer the MIT template (see
"Licence of created projects"): `LICENSE` is moved to `.esoul/template-LICENSE` and `composer config license proprietary` runs. For each
`into` subdirectory that has its own `composer.json` (no variant uses `into` today) an extra
`@composer config --working-dir=<dir> license proprietary` step is added. Composer writes the value as `"license": ["proprietary"]`.

Finally it **renders the project guidelines**: it runs `esoul-guidelines sync --no-interaction` (the esoul-cz/guidelines installer,
a dependency of this repository: `vendor/bin/esoul-guidelines`, override with `--guidelines-bin`) in the variant root. Every variant therefore ships
`docs/project_guidelines/`, the guidelines block in `AGENTS.md` and `esoul-guidelines.lock` ready-made; a project created from it
updates them later with `composer update esoul-cz/guidelines` + `vendor/bin/esoul-guidelines sync` (below 1.0 only within the constraint's minor: a new minor needs it raised,
`composer require --dev esoul-cz/guidelines:^0.10 -W`). The Astro frontends and the SSR application
have no Composer dependency: their README ("Guidelines") documents `composer global`, the PHAR and the Docker image, and `astroPipeline` runs
`esoul-guidelines check` itself, with the version recorded in `esoul-guidelines.lock` (stage `Guidelines check`; no `Jenkinsfile` configuration). A missing installer, an unknown
guideline layer or a failing `sync` fails the build.

### The `common` layer

Repo-root files for every variant: `.editorconfig`, `.gitattributes` (Git LFS for `assets/**`), `.coderabbit.yaml`, `CONTEXT.md`
(conventions only: commit convention copied from `esoul-infrastructure/CONTEXT.md`, empty profile, tracker, tasking and sources-of-truth sections), `GLOSSARY.md` (domain vocabulary, filled in as the domain is modelled), minimal
`AGENTS.md` (the guidelines installer manages its block), `CLAUDE.md` (`@AGENTS.md`), `.github/PULL_REQUEST_TEMPLATE.md` (English, with
the `No test:` line and the Deploy notes line the workflow guideline asks for),
`renovate.json5` and `merge/esoul-guidelines.json` = `{"layers": ["general"]}` (the client profile; `profile/internal` is chosen
explicitly by an internal repository, never by a template). There is no `CODEOWNERS` and no `CONTRIBUTING` (the guidelines carry the
rules). Each stack layer adds its guideline layers through its own `merge/esoul-guidelines.json` (e.g. `framework/laravel`,
`package/mariadb`, `package/laravel-inertia`, `package/filament`, `package/mutation-testing`), so what a variant declares is the union of its layers' lists.
Only existing guideline layers may be listed (`laravel-lunar` lists `package/filament` and `package/lunar`).

Every layer that ships a framework `composer.json` (the Laravel layers, `lsr/base`, the Astro CMS root) requires `esoul-cz/guidelines`
`^0.10` and adds `"esoul-guidelines sync"` to `scripts.post-update-cmd`, after Laravel Boost's `boost:update` where there is one, so
`composer update` re-renders `docs/project_guidelines/` (the installer README, "Sync on `composer update`"). Under 0.x `^0.10` stops before
0.11.0: the builder's own constraint and the layers' are raised together with each minor.

### The `laravel/skeleton` layer

`files/` is a verbatim copy of upstream `laravel/laravel`; `layer.json` records the resolved version under `upstream`. Do not edit
it by hand: run `bin/templates skeleton:sync [--constraint=^13]` (it runs `composer create-project laravel/laravel ... --no-install
--no-scripts --prefer-dist` in a temp dir). The sync strips files that `common` or `laravel/base` ship in their own `files/`, since
those overwrite them anyway; **re-run the sync after those layers gain or lose files**. Everything else the Laravel layers change
about `composer.json`, `package.json`, `.gitignore`, `.env.example`, ... goes through `merge/` and `append/`.

> `--constraint` (not `--version`) because `--version` is reserved by Symfony Console.

## Adding a layer

1. Create `layers/<group>/<name>/` with a `layer.json` description.
2. Put whole files under `files/`; use `merge/` for JSON files other layers also touch (`composer.json`, `package.json`,
   `esoul-guidelines.json`), `append/` for line files (`.gitignore`, `.env.example`), `delete.txt` to remove upstream files.
3. Keep layers additive and independent: a layer must work in every variant that lists it, so do not assume a later layer exists.
4. Reference it from the variants that need it, in dependency order (later layers win).
5. `bin/templates build <variant>`, then run the variant's own checks (install, lint, tests) in `build/<variant>/`.

## Adding a variant

1. Add `variants/<name>.json` (`name` must equal the file name, `package` is `esoul-cz/template-<name>`, `description`, `layers`, optionally `addons`, and `ci` to have it checked
   and published: see "Layout" and "Addons a variant carries").
2. `bin/templates list` shows it; CI picks it up through `build --all` automatically.
3. To publish it: create the empty target repo `eSoul-cz/template-<name>`, register it on Packagist and add the repository webhook (see
   "Publishing flow"), and give the variant a `ci` key with the `kind` of checks its own CI runs (`bin/templates variants` lists the variants that have one;
   a variant without it is neither checked nor published).

## Addons

An **addon** is an optional capability a project takes on top of its variant, when it is created or later (Laravel Pulse, a connector,
Socialite, ...). A variant is a fixed list of layers; an addon is a list of layers per variant that **only add** to the project, so applying
it to a project that has changed the template's files keeps the project's changes. Design: [ADR-0005](https://github.com/eSoul-cz/esoul-infrastructure/blob/main/docs/adr/0005-template-addons.md).
The addons of this repository: Laravel Pulse (`addons/pulse.json`, layers `layers/addons/pulse/{core,filament,nginx}`), internationalisation (`addons/i18n.json`: the PHP part
`layers/addons/i18n/core` for every Laravel variant (`laravel-cms`, which always carries it, `laravel-filament`, `laravel-inertia`, `laravel-inertia-filament`, `laravel-lunar`), and the Inertia and Vue part
`layers/addons/i18n/vue` for the variants with Inertia) and the two **styling addons**, of which a project has exactly one: `design-system` (`addons/design-system.json`, the design system as code the project owns, the default) and `tailwind-shadcn` (`addons/tailwind-shadcn.json`, Tailwind 4 and shadcn-vue, the earlier baseline). Both declare `laravel-inertia`, `laravel-inertia-filament`, `laravel-lunar`, `lsr-inertia`, `astro-static` and `astro-cms-frontend`; the base layers of those variants are styling-neutral (no Tailwind, no pages, layouts, CSS entry or `components.json`), and `astro-ssr` has plain CSS and no choice.

### Addons a variant carries

`"addons": ["i18n"]` in `variants/<name>.json` names addons of this repository that **every** build of the variant applies, after its layers and the stamp, exactly as
`build --addon` does (inserts, the strict `files/` rule, the formatting, the record): the variant's own layers may then rely on the addon (`laravel-cms` calls the
text catalog). Each listed addon must declare the variant in its manifest; that entry is also what `addon:apply` uses to bring a project created before the variant
carried the addon up to date. A build applies the carried addons before the ones given with `--addon`; giving a carried addon again is an error. `.esoul/template.json`
lists the carried addons like any other (without a source commit nothing is recorded, as for a plain build). The CI checks the addon in `Check <variant>`:
`bin/templates variants --json` gives the variant the `extraPrepareCommands` of the addons it carries, `bin/templates addons --json` names the variant under
`carriedBy`, and the `Jenkinsfile` runs no separate `Check <variant> + <addon>` stage for it. Use it for a capability the variant's own code needs, not for an
optional one.

### Manifest

`addons/<name>.json` (`name` must equal the file name, lowercase letters, digits and `-`):

```json
{
    "name": "pulse",
    "description": "Laravel Pulse: monitoring dashboard and the pulse:check worker.",
    "variants": {
        "laravel-inertia": ["addons/pulse/core"],
        "laravel-filament": ["addons/pulse/core", "addons/pulse/filament"]
    },
    "steps": ["php artisan migrate", "Set PULSE_ENABLED in the stack"]
}
```

- `variants` (required, non-empty): each supported variant (it must exist) mapped to a non-empty, ordered list of layers (it must exist under
  `layers/`; by convention `layers/addons/<name>/<part>`). A part that belongs to one variant only is a layer that only that variant's list names.
- `steps` (optional): manual steps, printed after applying.
- `ci` (optional): `{"extraPrepareCommands": [...]}`, commands the CI of this repository (and `templateAddonPipeline` for an external addon) runs
  in a variant built with the addon after its prepare commands and before the PHP checks (`laravel` and `lsr` variants): what the addon adds to the
  project's `extraPrepareCommands` in the Jenkinsfile, such as a compile whose output the tests and the JS build read. No double quote, dollar sign or
  backtick.
- `whenAddon` is not a key of the manifest but of a layer's own `layer.json` (see "Conditional layers" below).
- `conflicts` (optional): names of addons a project cannot have together with this one (the relation holds in both directions). `description` is a string; any other key is an error. Addons declare no other relations.

**Default addons and conflicts.** A variant file may list `defaultAddons` (addons of this repository, each declaring the variant). `build` and `publish` apply them, in that order, before the addons asked for with `--addon`, and record them in `.esoul/template.json` like any other. An addon asked for that conflicts with a default **replaces** it (`--addon=tailwind-shadcn` builds without `design-system`); two asked-for addons that conflict, or two defaults that conflict, are an error; `--no-default-addons` builds the neutral base. `addon:apply` refuses an addon that conflicts with one the project has recorded, before writing anything. The variants that had a styling system default to `design-system`; the published `template-*` repositories are the default build (the Jenkins publisher calls `build <variant>` and `publish <variant>` and needs no change). `merge/.prettierrc` is accepted like a `.json` file.

An **external addon** (private or third-party) is a directory or git repository with `addon.json` (the same schema) and `layers/` at its root. Its
variant map may name only its own layers (resolved under `<root>/layers/`); the variants must still exist in this repository. A git URL is
shallow-cloned into a temp directory with `git`; a local path is used as it is.

The whole addon is validated when it is loaded, before anything is written: manifest, variants, layers, and the restrictions below.

### Operations

A layer of an addon uses the layer contract with these restrictions, relative to the project root (no `into`). Per layer, in the variant's
list order: `files/`, `merge/`, `append/`, then `insert/`.

- **`delete.txt`**: forbidden (error).
- **`files/**`**: new files only; the executable bit is kept. A file that exists and is identical is skipped silently; one that exists and
  differs is kept and reported as "kept, differs". With `build --addon` an addon file that already exists in the build (it comes from the variant) is an
  error naming the file.
- **`merge/**/*.json`**: **fill only**. Missing keys are added recursively, lists of scalars are unioned (first-seen order, new values appended). An
  existing scalar or list of objects is never overwritten: a different value is kept and reported as "kept, differs" with its JSON path
  (`require.laravel/pulse`). `null` anywhere in the overlay is an error. A package the overlay lists under `dependencies` that the project has
  under `devDependencies` (or the reverse) counts as present: it is not added to the other section, and a different range is reported as kept
  (`devDependencies.<package>`). The file keeps its own indentation unit (the first indented line: N spaces
  or a tab; a new file gets 4 spaces), unescaped slashes, trailing newline. `merge/esoul-guidelines.json` targets the project root. In an external
  addon the string value `"@addon"` is replaced with the URL or path the addon was applied from, so the addon can point a guideline source at its
  own repository; in an addon of this repository it is an error.
- **`append/**`**: as in the contract above.
- **`insert/<slot>/<path>`**: the text of this file is inserted into `<path>` before the line that contains `@esoul-slot <slot>` (see "Slots and
  markers"). A missing file, a missing slot or a slot on more than one line is an error that names the slot and the file; for a missing slot it says the
  project has to be updated first, and names the changelog entry whose text mentions ``slot `<slot>` `` when there is one. An addon inserts one block per slot
  and file: two layers of one variant with the same `insert/<slot>/<path>` are an error when the addon is loaded (put the text in one layer).

### Conditional layers

A layer of an addon whose `layer.json` has `"whenAddon": "<addon name>"` (lowercase letters, digits and `-`; any other value is an error when the addon is loaded) is applied
only to a project that **has that addon**. This is how an addon follows the choice between the two styling addons: it lists one layer per styling addon for a variant, each with
its own `whenAddon` (`design-system`, `tailwind-shadcn`), and the project gets the one that matches (the other keys of `layer.json` are descriptions and are not read).

- **A project has an addon** when it is in the build's selection (the variant's default addons and the ones asked for with `--addon`, whichever is applied first) or, for `addon:apply`, when
  `.esoul/template.json` records it or it is the addon being applied. The condition is checked for every addon of every build, also an external addon by path or URL.
- **A layer that waits for an addon the project does not have is skipped, not an error.** `addon:apply` lists it under "Skipped" (`layer <name> (needs the addon "...", which the project does not have)`),
  `build` prints a `skipped layer` line, and the unconditional layers of the addon (and the layers whose condition holds) still apply, also when none of the conditional ones does. The addon is recorded
  either way. A skipped layer is not applied later by itself: apply the addon again after the project has taken the addon it waited for.
- **Inserts.** The rule "one `insert/<slot>/<path>` per addon and variant" holds for layers that can apply together: layers with different `whenAddon` values may have the same insert file (they
  are checked again against the addons the project really has, and two that both apply are an error before the first write), but two layers with the same condition, or one unconditional layer and a
  conditional one, may not.

Every path an addon produces must stay inside the project: a path with a `..` segment (also one written with a backslash), an absolute path, a symlink of
the project that leads out of it, and a file where the project or the addon needs a directory (or the other way round) are errors during planning, before the
first write. A file that is planned and then appended to keeps its executable bit.

### Files per variant (`into`)

The `layer.json` of an addon layer may carry `"into": {"<variant>": "<directory>", ...}`: the `files/` of the layer land below that directory instead of
at the project root. It lets one set of sources serve variants whose roots differ: the Vue components of the `design-system` addon exist once in
`layers/addons/design-system/ui-vue/files/` and land in `resources/js/design-system/ui/` (the Laravel variants), `assets/js/design-system/ui/` (LSR) and
`src/components/ui/` (the Astro variants, next to the Astro components of the same name).

- Every variant that lists the layer needs an entry, and an entry may name only a variant that lists the layer; a missing or extra one, a value that is not a
  relative directory inside the project (no `..`, no leading `/`) and an empty object are errors when the addon is loaded.
- Only `files/` is placed this way. `merge/`, `append/` and `insert/` name project files and stay relative to the project root.
- Everything else behaves as for a layer without `into`: a build refuses a file that already exists at the placed path, `addon:apply` keeps an existing
  file that differs and reports it, a second apply changes nothing. Relative imports between the files of one layer keep working because the layer moves as a whole.
- The key combines with `whenAddon`.

### Slots and markers

A **slot** is a line `@esoul-slot <name>` inside a comment (`// @esoul-slot providers`, `# @esoul-slot supervisor-programs`,
`<!-- @esoul-slot addons -->`) in a file owned by a layer. The slot name is matched as a whole word. Slots belong to the variant (every layer that owns the
file carries the line) and are a public contract: removing or renaming one is a breaking change with its own changelog entry; so is moving one to another file.
Slots are never placed in `laravel/skeleton` files, which `skeleton:sync` replaces verbatim: `laravel/base` ships `routes/web.php` itself for that reason. The slots:

| Slot | File | Comment syntax | Owning layers (every copy of the file carries the line) |
| --- | --- | --- | --- |
| `providers` | `bootstrap/providers.php` (last line inside the returned array) | `// @esoul-slot providers` | `laravel/base`, `laravel/auth-inertia`, `laravel/filament`, `laravel/cms`, `laravel/lunar` |
| `routes` | `routes/web.php` (end of the file) | `// @esoul-slot routes` | `laravel/base` (takes the file over from the skeleton), `laravel/inertia-vue`, `laravel/auth-inertia` |
| `user-traits` | `app/Infrastructure/Models/User.php` (after `use HasFactory, ...;`) | `// @esoul-slot user-traits` | `laravel/base`, `laravel/auth-inertia`, `laravel/filament`, `laravel/cms`, `laravel/lunar` |
| `user-interfaces` | `app/Infrastructure/Models/User.php` (first line of the multi-line `implements` list; its last entry is always present) | `// @esoul-slot user-interfaces` | `laravel/base`, `laravel/auth-inertia`, `laravel/filament`, `laravel/cms`, `laravel/lunar` |
| `user-menu` | `resources/js/components/sign-in/UserMenu.vue` (before the sign-out entry; the file comes with the styling addon: `tailwind-shadcn` has `<!-- @esoul-slot user-menu -->` and an entry is a `<Link>`, `design-system` has `// @esoul-slot user-menu` in the `entries` list of the script, an entry is `{ id, label, run }` and the Inertia page is `page` (`usePage()`), so an entry can depend on a shared prop) | see the file | the addon parts `vue-auth` of `tailwind-shadcn` and `design-system` (not `laravel/auth-inertia` any more) |
| `pipeline-options` | `Jenkinsfile` (last line inside the pipeline call's argument list) | `// @esoul-slot pipeline-options` | `laravel/base`, `laravel/inertia-vue`, `lsr/base`, `astro/static`, `astro/ssr`, `astro/cms-client` |
| `supervisor-programs` | `docker/production/Dockerfile` (after the Supervisor `COPY` lines) | `# @esoul-slot supervisor-programs` | `laravel/base` |
| `vite-imports` | `vite.config.ts` (after the last import) | `// @esoul-slot vite-imports` | `laravel/inertia-vue`, `lsr/base` |
| `vite-plugins` | `vite.config.ts` (inside the `plugins` array, before `vue(...)`: a plugin that transforms files for Vue goes first) | `// @esoul-slot vite-plugins` | `laravel/inertia-vue`, `lsr/base` |
| `app-imports` | `resources/js/app.ts` (after the last import) | `// @esoul-slot app-imports` | `laravel/inertia-vue` |
| `app-bootstrap` | `resources/js/app.ts` (top level, before `createInertiaApp(...)`; top-level `await` works, the Vite 8 build target allows it) | `// @esoul-slot app-bootstrap` | `laravel/inertia-vue` |
| `vue-plugins` | `resources/js/app.ts` (inside `setup`, after `createApp(...).use(plugin)`, before the mount; statements that use `app`) | `// @esoul-slot vue-plugins` | `laravel/inertia-vue` |
| `eslint-imports` | `eslint.config.js` (after the last import) | `// @esoul-slot eslint-imports` | `laravel/inertia-vue`, `lsr/base`, `astro/static`, `astro/cms-client` |
| `eslint-configs` | `eslint.config.js` (last entries of the config call; in the Vue variants before `prettier`, which stays last) | `// @esoul-slot eslint-configs` | `laravel/inertia-vue`, `lsr/base`, `astro/static`, `astro/cms-client` |
| `astro-imports` | `astro.config.mjs` (after the last import) | `// @esoul-slot astro-imports` | `astro/static`, `astro/cms-client` |
| `astro-integrations` | `astro.config.mjs` (inside the `integrations` array; an inserted line is an integration call such as `vue(),`) | `// @esoul-slot astro-integrations` | `astro/static`, `astro/cms-client` |
| `inertia-shared-props` | `app/Infrastructure/Http/Middleware/HandleInertiaRequests.php` (last line inside the array `share()` returns) | `// @esoul-slot inertia-shared-props` | `laravel/inertia-vue`, `laravel/auth-inertia` |
| `web-middleware` | `bootstrap/app.php` (first entry of the `$middleware->web(append: [...])` list, before `HandleInertiaRequests::class`; in `laravel/base` the list holds only the slot) | `// @esoul-slot web-middleware` | `laravel/base`, `laravel/inertia-vue`, `laravel/auth-inertia` |
| `php-build` | `docker/production/Dockerfile` (`php_builder` stage, after the `RUN` that generates the Wayfinder/Filament files and the Laravel caches; an addon inserts `RUN ...` lines) | `# @esoul-slot php-build` | `laravel/base` |
| `php-locations` | `docker/nginx.example` (in the active server, the one of the backend, after the PHP `location`; **not** in the commented path layout) | `# @esoul-slot php-locations` | `astro-cms/root` |
| `eslint-ignores` | `eslint.config.js` (inside the `ignores` array of the generated-code entry) | `// @esoul-slot eslint-ignores` | `laravel/inertia-vue`, `lsr/base` |
| `astro-vite-plugins` | `astro.config.mjs` (inside `vite.plugins`) | `// @esoul-slot astro-vite-plugins` | `astro/static`, `astro/cms-client` |
| `pnpm-allow-builds` | `pnpm-workspace.yaml` (inside `allowBuilds`) | `# @esoul-slot pnpm-allow-builds` | `lsr/base` |
| `pnpm-audit-ignores` | `pnpm-workspace.yaml` (inside `auditConfig.ignoreGhsas`) | `# @esoul-slot pnpm-audit-ignores` | `lsr/base` |
| `layout-styles` | `templates/@layout.latte` (in `<head>`; an inserted line is `{asset '...css'}`) | `{* @esoul-slot layout-styles *}` | `lsr/base` |
| `vite-entries` | `vite.config.ts` (inside the `entry` list of the Nette plugin) | `// @esoul-slot vite-entries` | `lsr/base` |
| `addons` | `README.md` (the `## Addons` section) | `<!-- @esoul-slot addons -->` | `laravel/base`, `lsr/base`, `astro/static`, `astro/ssr`, `astro/cms-client`, `astro-cms/root` (every layer that ships `files/README.md`) |

Notes on the shapes: the `user-interfaces` list is multi-line because PHP allows no trailing comma in an `implements` list and an empty list is invalid, so addons
insert `X,` lines before the slot and the entry after it stays last. Pint would pull that list onto one line and sort it, so `laravel/base`'s `pint.json` turns off
`ordered_interfaces` and takes `implements` out of `single_space_around_construct`'s list. The `pipeline-options` slot sits after an entry that ends with a comma, so
inserted `key: value,` lines stay valid Groovy. The `routes` slot of `laravel/base` is not in the skeleton copy of `routes/web.php`: that file is the skeleton's content
plus the slot, and the skeleton keeps its own copy until the next `skeleton:sync`, which strips it because `laravel/base` ships the file.

An insert writes, immediately before the slot line, the addon's block:

```php
    // @esoul-addon pulse
    \App\Domain\Providers\PulseServiceProvider::class,
    // @esoul-addon-end pulse
    // @esoul-slot providers
```

The marker lines take the slot line's text around the slot: its indentation and comment opener before `@esoul-slot`, and what follows the slot name
(` -->`). Every line of the insert file gets the slot line's indentation (blank lines stay blank). The block is skipped, even when the project edited it, when
scanning upward from the slot line to the previous slot line (or the file start) finds a line with `@esoul-addon <name>`; the report says "skipped, block
exists". The scan walks through whole addon blocks, so a slot line the addon inserted (inside its markers) is not the previous slot.
Inserted PHP uses fully qualified names (`\X\Y::class,`, `use \X\Trait;`), so no slot is needed for imports: the builder formats the PHP files an
insert went into (see "Formatting inserted PHP"), and Pint moves the names into imports outside the markers. TypeScript has no such step, so `vite-imports`
and `app-imports` are import slots: nothing turns a qualified name into an import there, and the builder does not format TypeScript.

### Applying

```bash
bin/templates addon:apply <name|path|url> <project-dir> [--no-install] [--guidelines-bin=...]
bin/templates build <variant> --addon=<name|path|url>     # repeatable
```

`<addon>` is the name of an addon of this repository if `addons/<addon>.json` exists, else an existing directory, else a git URL. Credentials in a URL are
used to clone but never recorded: the `source` of the record and the `"@addon"` value lose the userinfo of an `http(s)` URL (and the password of any other
`scheme://` URL).

`addon:apply` runs from an `app-templates` checkout and **refuses** (exit 1, nothing written) a project without `.esoul/template.json`, a project whose
variant the addon does not declare (the message lists the declared ones), and a project that lacks a slot the addon inserts into. The whole addon is planned
before the first write, so these errors never leave a half-applied addon. It only **warns** when the project's recorded `commit` is not this checkout's
HEAD and `CHANGELOG.md` changed since it (or the commit is unknown here): the template update may be needed first. The command does not read `Affects:`;
deciding which entries concern the project is the update skill's job.

Then it writes the record and formats the PHP files that received an insert (see below; `--no-install` does not skip that, it is part of the file result), and
unless `--no-install` is given runs (with `--no-install` it prints the commands it leaves out, as `Not run (--no-install): <command>`):

| Condition | Command, run in the project |
| --- | --- |
| `composer.lock` exists and the merge added keys to `require` / `require-dev` of `composer.json`, or the addon asks for a package the lock does not hold yet | `composer update <packages> -W` (the added keys plus the addon's packages missing from `composer.lock`, so a repeated run finishes an install that failed; never a package the project already has locked; platform requirements such as `php` are left out) |
| `pnpm-lock.yaml` exists and `package.json` or `pnpm-workspace.yaml` changed (an override, say), or the addon asks for a dependency the lock's root importer does not hold | `pnpm install --no-frozen-lockfile` (the command changed `package.json` or `pnpm-workspace.yaml` on purpose, so a shell with `CI=true` must not install frozen) |
| `esoul-guidelines.json` exists | `esoul-guidelines sync --no-interaction` (the project's `vendor/bin/esoul-guidelines`, else this repository's) |

It prints a report grouped as created, merged, appended, inserted, formatted, kept (differs) and skipped, then the manifest's `steps`. An addon never runs scripts
of its own. Applying the same addon again changes nothing: the second run leaves the project byte-identical (it finds the markers, inserts nothing and formats nothing).

`build --addon` builds the variant exactly as without it, then applies the addon with the same code but without the install step and with the strict `files/`
rule, formats the inserted PHP, then renders the guidelines (so they include the guideline layers the addon merged) and writes `.esoul/template.json`. A build
without `--addon` is unchanged. A build with addons needs a source commit, because the record carries it.

#### Formatting inserted PHP

After the operations are written, the builder collects the `.php` files that received an `insert/` in this run (never a skipped block, never a file that only got
`files/`, `merge/` or `append/`) and formats exactly those files, once for all addons of a build:

- `addon:apply`: the project's own `vendor/bin/pint` when it exists. Otherwise, when the project has a `pint.json`, a Pint installed into a temporary directory
  (`composer require laravel/pint`, the code `skeleton:sync` uses too) formats with that `pint.json`.
- `build --addon`: the build has no `vendor/`, so always the temporary Pint with the build's `pint.json`.
- A project with neither `pint.json` nor `vendor/bin/pint`, and any insert into a file that is not PHP, run nothing.

Pint runs twice, each pass with a cache file of its own (a cached "clean" result would make the second pass skip the file), because one pass can leave a file
that `pint --test` still rejects. The report lists the files under "Formatted". A formatter that fails is an error that names the files and says the addon
was applied and recorded (the files and the record are written already, as with an install step). So an addon may insert idiomatic PHP: `use \Laravel\Passport\HasApiTokens;`
into `user-traits`, `\X\Y::class,` into `providers`. Pint may place the names in imports and merge or move lines (it can bring a neighbouring project line inside the markers, for example
the `use HasFactory, Notifiable;` statement between two inserted trait statements); the markers stay, so a second apply still finds the block.

### The record

`.esoul/template.json` gains `addons`, after the existing keys:

```json
{
    "variant": "laravel-inertia",
    "commit": "<sha>",
    "declined": [],
    "addons": [
        {"name": "pulse"},
        {"name": "acme-sso", "source": "<git url or path>", "commit": "<sha>"}
    ]
}
```

An addon of this repository is covered by the top-level `commit`. An external addon carries its `source` (the URL or path as given) and the `commit` of its
repository (the cloned HEAD; for a local directory its git HEAD, omitted when the directory is not a git checkout). Applying an addon again replaces the entry
of the same name. The file is written with 4 spaces and a trailing newline, like the builder does.

### Adding an addon

1. Create `layers/addons/<name>/<part>/` for each part, with a `layer.json` description. Put new files under `files/`, JSON additions (`composer.json`,
   `package.json`, `esoul-guidelines.json`, config) under `merge/`, line files under `append/`, and code or text for a file another layer owns under
   `insert/<slot>/<path>`. Use no `delete.txt`, no `null`, and no file the variant already ships. Use fully qualified names in inserted PHP; Pint turns them into imports.
2. If a slot you need does not exist in the file, add the slot line to the owning layers (every copy of the file) and write a changelog entry for it;
   an addon cannot change a value or a line another layer owns.
3. Add `addons/<name>.json` with the supported variants and the manual `steps` (migrations, secrets and environment keys).
4. `bin/templates build <variant> --addon=<name>` for each declared variant, then run the variant's own checks in `build/<variant>/`. Also try
   `addon:apply` on a copy of the plain build.
5. Add a changelog entry that names the addon in `Affects:` and the migration for projects that already took it.

An external addon has the same shape in its own repository (`addon.json`, `layers/`, a `CHANGELOG.md` in the format above), and checks itself in its own CI
against `app-templates` `main`: its `Jenkinsfile` is one call of `templateAddonPipeline` from the shared Jenkins libraries (`templateAddonPipeline(package: true, nightly: true)`
when the repository is also a Composer package). It clones `main`, lists the variants with `bin/templates variants --json`, and for each variant
`addon.json` declares runs `bin/templates build <variant> --addon=<addon checkout> --commit=<app-templates commit>` and the same checks as the publishing flow
below (`templateVariantChecks`), on every push and, with `nightly: true`, every night. A variant of `addon.json` that has no `ci` key here fails the build.
Combinations of several addons are not checked: CI builds each addon alone on each variant it declares, and two addons in
one project are untested together.

## Publishing flow

There are no template version tags: **the `main` HEAD of a variant repository is the latest template**.

1. A change to a layer is a PR against `eSoul-cz/app-templates`; the PR title follows the commit convention. Every change is
   recorded in [`CHANGELOG.md`](CHANGELOG.md) (see below).
2. A PR build runs the builder checks and `bin/templates build --all` (every variant must build); it runs no variant checks and
   publishes nothing.
3. On `main` the `Jenkinsfile` has a second part after the builder checks (stages `Publish: checkout`, `Publish: prepare`, `Check <variant>`,
   `E2E astro-cms publish`, `Addons: list`, `Check <variant> + <addon>`, `Check <variant> without default addons`, `Publish variants`): for each variant that declares `ci` in its manifest (`bin/templates variants --json`,
   read in `Publish: prepare`, in the order of the variant names: every variant today) it
   builds the variant and runs the checks the variant's own CI runs (the check commands of the kind, and `pnpm run --if-present stylelint` and `pnpm run --if-present storybook:build` since `jenkins-libraries` c31a2c5, so every variant with the `design-system` addon has its Stylelint and its Storybook built there; `laravelPipeline`, `lsrPipeline` and `astroPipeline` run both in a project when its `package.json` has the scripts, and `test:a11y` stays local). Then, for each addon of `addons/*.json` (`bin/templates addons --json`) and each variant
   it declares that is in that list and does not carry it already (`carriedBy`), it builds the variant with the addon (`bin/templates build <variant> --addon=<addon>`) and runs the same checks of the
   variant's `kind` (stage `Check <variant> + <addon>`, with the `extraPrepareCommands` of the carried addons first); each addon alone, never combinations.
   A variant that has default addons is also built without them (`--no-default-addons`) and gets the same checks (stage `Check <variant> without default addons`), so the base layers stay
   buildable, and for the Astro variants verifiable (`pnpm verify`), without a styling addon. Only when **every** check passed it runs
   `bin/templates publish <variant>` for each variant; a failure of an addon stage blocks it like a failure of a variant. Besides the variant
   checks the `Jenkinsfile` runs one test of its own, `E2E astro-cms publish`: `e2e/astro-cms-publish/run.sh` tests the CMS publisher, publishing
   through the real publisher image of a built `astro-cms-frontend` (Docker on the node; the release script comes from the `deploy` library), with
   full and with incremental builds (`E2E_INCREMENTAL=1`); it
   does not test the `Jenkinsfile` or the variants' pipelines. The variant checks are the step
   `templateVariantChecks` of the shared Jenkins libraries (`pipelines`), which an external
   addon's CI (`templateAddonPipeline`) runs on the variants it declares as well, so a variant is checked the same way wherever it is built. They
   depend on the variant's `kind` (the `ci` key of `variants/<name>.json`, see "Layout"; pnpm installs with `--no-frozen-lockfile`
   because a template has no lock file):

   | `kind` | Variants | Checks |
   | --- | --- | --- |
   | `laravel` | the `laravel-*` variants | PHP image: `composer install`, `.env` and app key, Wayfinder routes where the variant has them (`wayfinder`), PHPStan, code style, tests; Node image: `pnpm` install, audit and the JS checks the variant has (`js`: `full`: lint, format, typecheck, tests, build; `assets`: build) |
   | `lsr` | `lsr-inertia` | PHP image: `composer install`, `composer phpstan:ci`, `composer cs`, `composer test`; Node image: `pnpm` install, `eslint`, `format:check`, `tsc`, `test`, `build` |
   | `astro` | `astro-static`, `astro-cms-frontend`, `astro-ssr` | Node image: `pnpm` install, `eslint`, `format:check`, `check`, `test`, `build`, `verify`, then the variant's `extra` commands with its `env`; `astro-cms-frontend` builds from the committed fixture (`CMS_SOURCE=fixture`) and also runs `pnpm run fixture:check` |
   | `root` | `astro-cms` | PHP image, nothing is built: `bin/add-submodules` parses and prints its usage, and `docs/contract.md` exists and is linked from the README |

   `publish` builds a pristine copy (the recorded `commit` is the commit being built) and **syncs it into `main` of
   `eSoul-cz/template-<variant>` as one commit** on top of the current tip: the commit's tree is exactly the build, its message is the
   subject of the source commit plus the line `Built from app-templates commit <sha>.`, and nothing is pushed when the tree equals the
   tip's. Nothing is tagged. The images are those of the variants' own pipelines (the PHP and Node testing images).

   `bin/templates publish <variant> --dry-run` builds and compares with the remote without pushing; `--repo`, `--branch`, `--message`
   and `--commit` override the defaults (`https://github.com/<package>.git`, `main`, the source commit's subject, `HEAD`). With
   `TEMPLATES_PUBLISH_TOKEN` set (a GitHub App installation token or a personal access token), git authenticates with it as
   `x-access-token` (a credential helper reads the variable; it is never part of a command line); without it git uses the machine's own
   authentication.

   The Jenkins credential is the existing `github-app-esoul` (type GitHub App, from the GitHub Branch Source plugin). Bound with
   `usernamePassword(credentialsId: 'github-app-esoul', usernameVariable: ..., passwordVariable: 'TEMPLATES_PUBLISH_TOKEN')`, its password
   is an installation token (valid for an hour), which the `Jenkinsfile` passes to the container by name. What the owner sets up once:
   the App is installed on the `template-*` repositories with `Contents: write`, and the credential's repository access covers them (a
   credential whose access is inferred from the job gets a token for `app-templates` only, see `runCommandInTest`); the empty
   `template-<variant>` repositories; and for each a Packagist package `esoul-cz/template-<variant>` with the GitHub webhook that tells
   Packagist about a push.
4. Packagist (vendor `esoul-cz`, packages `esoul-cz/template-<variant>`) is the primary distribution; it serves `dev-main` of each
   variant repository. `packages.esoul.cz` (Satis) is only a secondary mirror; no template lists it in `repositories`. Install:

   ```bash
   composer create-project esoul-cz/template-laravel-inertia:dev-main my-app
   laravel new my-app --using=esoul-cz/template-laravel-inertia     # Laravel variants; the installer passes --stability=dev
   ```

   Do not put a `version` key in the generated `composer.json`; Composer derives `dev-main` from the branch.

### Licence of created projects

The variant repositories are public and MIT (`LICENSE`, `"license": "MIT"`). A project created from one is the client's or eSoul's own
work, so the `post-create-project-cmd` steps stamped by the builder switch its root `composer.json` to `"license": "proprietary"` and keep
the template's MIT text only as attribution in `.esoul/template-LICENSE`. Nothing needs to be done by hand.

### The changelog

`CHANGELOG.md` is the update interface: newest entry first, each naming the **affected variants and layers** and carrying
**migration notes** for projects created earlier. Every change to `layers/`, `variants/` or the builder adds an entry; without one the
change is not complete.

Entries are written under the `## Unreleased` heading as `### YYYY-MM-DD: short title`, newest first. The date is stamped when the
change is merged: a commit made directly to `main` carries its commit date, a PR adds the date of the day and the merge corrects it
when it differs. The update skill orders entries by these dates (there are no tags, see "Updating existing projects"). The template
has no releases, so the section only grows; if it ever gets versions, a release turns `Unreleased` into the version heading, as the
guidelines say. Entries from before the section existed are `## YYYY-MM-DD: short title`.

## Updating existing projects

A project records where it came from in `.esoul/template.json`, written by every build:

```json
{
    "variant": "laravel-inertia",
    "commit": "<sha>",
    "declined": [{"title": "Adopt the new split shape", "reason": "The project keeps its own layout; decided in ADR 0007."}]
}
```

`variant` is the template the project follows and `commit` the last app-templates source commit it has caught up with. `declined` lists
what the project deliberately never takes: `title` is the changelog entry heading without its date, `reason` says why (one
sentence, a link to the decision when there is one). An item may also name a group of files that a project adopting the template
(`commit` unknown) declined: `{"title": "Renovate configuration", "reason": "...", "files": ["renovate.json5", ".github/"]}`; the update
skill skips those files. A fresh build has `"declined": []`; a record without the key means the same, and a
record with a `version` key or no `commit` is an old one that the update skill re-adopts.

Updating is done by the `esoul-project-update` skill of `eSoul-cz/skills`: it reads the entries of `CHANGELOG.md` in this
repository (`eSoul-cz/app-templates`) added after the recorded `commit` (variant repositories do not ship the changelog), pulls the latest
template, applies the entries that affect the project's variant and layers (skipping the `declined` ones, and offering to add an entry
to that list when the user declines it), follows their migration notes, and writes the new `commit` into `.esoul/template.json`. Changes
committed to a variant after the newest changelog entry are offered as an "unlisted changes" entry. Project customisations stay the
project's; the skill resolves conflicts with them, it does not overwrite them.

## Design notes

- Composer name, namespace and PHP constraint of the builder: `esoul-cz/app-templates`, `ESoul\AppTemplates`, PHP `^8.4` (dev runs 8.5).
  Symfony components are allowed `^7.3 || ^8.0`; PHPUnit `^12.0 || ^13.0`. `symfony/process` was added for `skeleton:sync`.
- The builder additionally stamps the root `composer.json` (`name`, `description`, `type`, `license: MIT`, the licence-handover
  `post-create-project-cmd` steps) and writes `.esoul/template.json` (`{variant, commit, declined}`). None of it is in the original contract; all of
  it is needed for `create-project` and the update flow. Variant repositories are public and MIT-licensed (`common` ships `LICENSE`);
  projects created from them become `proprietary` (decision D-23).
- The composer package names stamped from `variants/*.json` use the Packagist vendor `esoul-cz` (`esoul-cz/template-<variant>`).
- `skeleton:sync` option is `--constraint` (not `--version`, reserved by Symfony Console). It also strips files shipped by `common`
  and `laravel/base` (not only `laravel/base`), because `common` comes before the skeleton in the variant order and its
  `.editorconfig` / `.gitattributes` would otherwise be overwritten by the upstream ones.
- Addons (ADR-0005): `AddonLoader` validates an addon without a project, `AddonApplier` plans it against an `AddonWorkspace` (pending writes, flushed only
  when everything is valid), and `addon:apply` and `build --addon` share both. `merge/` of an addon is `FillMerger` (never `JsonMerger`, which overwrites
  and deletes); `append/` is `LineAppend`, the code the builder uses too. When a slot is missing the error names the *oldest* changelog entry whose text
  mentions ``slot `<name>` ``, because that is the entry that introduced it.
- Pulse addon (`addons/pulse.json`): `core` (every Laravel variant) requires `laravel/pulse ^1.11`, ships the published `config/pulse.php` (Pint-formatted, plus a
  `viewers` key read from `PULSE_VIEWERS`), the migration (fixed timestamp `2026_11_28_000001`), `App\Domain\Providers\PulseServiceProvider` with the `viewPulse` gate
  (a true `is_admin` attribute, read raw because variants without the Filament column must not fail, or an email in `pulse.viewers`; everyone else gets 403), the `laravel-pulse`
  Supervisor program (`php artisan pulse:check`, picked up by the healthcheck as any other program), `docs/pulse.md` and a feature test (SQLite, the tests run with
  `PULSE_ENABLED=false` from `phpunit.xml`). `filament` adds the `Pulse` navigation item as a page (`/admin/pulse-dashboard` forwards to `route('pulse')`; the slug differs from
  Pulse's own path so that `PULSE_PATH=admin/pulse` does not collide) and its test. `nginx` (`astro-cms` only) adds the `/pulse` location to the backend server. The provider
  line is a fully qualified `::class` reference that Pint turns into an import (see "Formatting inserted PHP"). In the CMS path layout (`CMS_ADMIN_PATH_MODE=true`, the cookie only
  reaches `/admin`) the backend sets `PULSE_PATH=admin/pulse`.
- i18n addon (`addons/i18n.json`, ADR-0007): `core` requires `lsr/text-catalog ^0.5`, `lsr/translations ^0.2` and `symfony/html-sanitizer`, ships `lang/locales.json` (the one locale list, Czech
  for source and default) read by the published `config/text-catalog.php` and `config/lsr-translations.php` (driver `TRANSLATIONS_DRIVER`, the `laravel` gettext domain on) through the framework-free
  `App\Domain\Localization\SupportedLocales`, the `langText()` / `langHtmlText()` helpers (`autoload.files`), the starter `layout.neon` (the compiler refuses a catalog without NEON), the Czech `laravel.po` (seeded from laravel-lang once, the package itself is not a dependency), the `Route::localized()` and
  `URL::localizedRoute()` macros (`LocalizationServiceProvider`; the default locale unprefixed with the plain route names, every other locale under its segment with `<segment>.` names, the locale in the
  `locale` route action; prefixed locales are registered first), the `SetLocale` middleware (`web-middleware` slot: the locale of the route, else the session choice, else the default; the only redirect
  is the localized `/`; `Content-Language` on the answer), `LocaleController` (`routes` slot), the HTML sanitizer, `docs/i18n.md`,
  the feature tests with a fixture catalog compiled into a temporary directory (the rendering tests run both drivers), and the `texts:cache:compile` / `translations:compile` steps in the image (`php-build`)
  and in `extraPrepareCommands` (`pipeline-options`). `core` needs no Inertia and no JS: `text-catalog.frontend_directory` is null when `resources/js/i18n` is missing, so `laravel-cms` and `laravel-filament` take `core` alone. `merge/pint.json` excludes `lang/gettext` (the generated PHP catalogs). `vue` adds the shared `locale` prop with hreflang alternates (`LocaleProps`, `inertia-shared-props` slot) and its test, `welcome.neon`, the packages (`jsdom` for the DOMPurify test), `resources/js/i18n`,
  `useLocale()`, the `textCatalog` Vite plugin (`vite-imports`, `vite-plugins`; runtime mode for `--mode development`, compiled otherwise, because the `vite.config.ts` callback only destructures `mode`) and the
  catalog bootstrap in `resources/js/app.ts` (`app-imports`, `app-bootstrap`, `vue-plugins`): the first page's locale is read from the `<script data-page="app">` Inertia embeds, and a wrapped HTTP client
  switches the catalog on a page visit whose answer says another locale, before Inertia renders it. The root view has no slot, so the hreflang links are set by the client (docs/i18n.md has the Blade snippet).
- Styling addons (ADR-0009, amended): the base layers carry no styling system. `design-system` (the default) is the design system as code the project owns, with the parts `core` (the dependencies the components are built on, the guideline layer, `docs/design-system/`), `css`, `polyfills`, `lint` and `ui-vue` (shared: the foundation CSS, the polyfill loader, the ESLint plugin and stylelint preset with their tests, and the Vue components with their CSS, stories and keyboard and axe specs, each placed in its variant's root through `into`, see "Files per variant"), `vue`, `vue-welcome`, `vue-auth`, `lsr`, `astro`, `astro-vue`, `astro-static` and `astro-cms` (the CSS entry, the one token file `tokens.css`, entry points, Storybook, stylelint, the ESLint slots, the Playwright config of `test:a11y`, the Astro components, and the sample, sign-in and layout files written with the components and the layout classes). The layout primitives (`app-stack`, `app-cluster`, `app-grid`, `app-sidebar`, `app-center`) are classes of the foundation CSS used directly in markup (`app-grid` has `data-columns` for fixed responsive columns), not components; the utilities of `utilities.css` are an open list the project owns, and a `<style>` block outside the design system is a lint warning. There is no package, no registry line, no token: later fixes and new components reach a project as changelog entries that `esoul-project-update` merges. `tailwind-shadcn` is exactly the earlier baseline moved into parts (`core`, `vue`, `vue-vite`, `vue-welcome`, `vue-auth`, `lsr`, `astro`, `astro-static`, `astro-cms`): its files are the old files, its Vite, ESLint, Prettier and pnpm lines go in through slots, so a project made from the earlier template already has everything and `addon:apply tailwind-shadcn` only records it (the changelog entry "Styling is an addon" has the migration). A Filament panel theme is a Tailwind build of its own in either case: `inertia-vue`'s Vite config loads the plugin only when `resources/css/filament/*/theme.css` exists and `laravel/filament` installs the packages. `laravel-filament` and `laravel-cms` keep the skeleton's Tailwind (no styling choice, their Vite config is `laravel/base`'s); `astro-ssr` has plain CSS and no default. The neutral base (`--no-default-addons`) has no pages, layouts or CSS entry: it builds and its checks pass (ESLint, type check, unit tests with `passWithNoTests`, `build`; the page tests, the sign-in feature tests and the CMS frontend's 404 pages and mobile menu test belong to the styling addons), but it is not a runnable project, and `verify-dist` of the Astro variants finds no pages to verify. The `Check <variant> + <addon>` stage of a default addon is skipped because `Check <variant>` builds it.
- A layer directory is valid even when empty or without `layer.json`; only a missing directory is an "unknown layer". No schema
  validation of `layer.json`: the builder reads only `whenAddon` and `into` of the layers an addon lists.
- Glob matching is a small own implementation (no braces, no negation). `delete.txt` globs apply to the target relative to `into`.
- Appended blank lines are collapsed, and `# comments` are deduplicated like any other line.
- JSON written by the builder is always re-encoded with 4-space indentation (also `package.json`); Prettier/Pint-style formatting in
  generated projects is not applied. Empty JSON objects survive as `{}`.
- Common layer texts (the PR template in English, as code-related text is, CodeRabbit filters excluding the agent tooling (`.agents/**`, `.ai/**`, `.claude/**`, `.codex/**`, `.cursor/**`, `.junie/**`, `skills-lock.json`) and the eSoul records (`.esoul/**`, `esoul-guidelines.lock`), Renovate weekly
  schedule with all non-major updates in one PR, `.gitattributes` diff drivers) are condensed from the reference projects; the PR template's
  Definition of Done assumes the guideline package ships the rules and the composer/pnpm script names of the Laravel base.
  `inheritance: true` in `.coderabbit.yaml` assumes the eSoul GitHub organisation has a central CodeRabbit policy.
- No versions: variants are consumed as `dev-main`, changes are tracked in one `CHANGELOG.md` for the whole source repo (decision D-12).
  A change is traceable to the source commit through `.esoul/template.json` of the built variant.
- Publishing: `bin/templates publish` builds a pristine copy of a variant and syncs it into its repository as one commit on top of the
  tip (history of the variant repository is the sequence of source commits that changed it); the `Jenkinsfile` runs it on `main` for the
  variants that declare `ci` (`bin/templates variants --json`) after their checks passed. Tag-less by design (D-12).
- Variants without PHP (the `astro-*` ones) still get the stamped root `composer.json` (name, MIT licence, the licence-handover
  `post-create-project-cmd` steps): it is what makes `composer create-project esoul-cz/template-<variant>` work.
- `skeleton:sync` formats the synced skeleton with Pint using `layers/laravel/base/files/pint.json` (Pint is installed into a temp dir),
  so untouched upstream files pass the base layer's `composer cs`; it skips the step when that file does not exist.
- Laravel layers (`laravel/base`, `inertia-vue`, `filament`, `lunar`):
  - `esoul-cz/guidelines` (`require-dev ^0.10`) comes from Packagist. It is not a Composer plugin: `post-update-cmd` runs `esoul-guidelines sync`. Renovate updates Composer without scripts, so its `eSoul guidelines` PR (a group of its own in `renovate.json5`) carries the sync step in its description. `laravel/base` selects the engine layer `package/mariadb` (the layer list of `esoul-guidelines.json`); a project on PostgreSQL replaces it with `package/postgres`.
  - `bootstrap/providers.php` is an explicit list owned by the LAST layer of a variant that touches it (base: `AppServiceProvider`;
    filament and `laravel/cms` overwrite it). No provider auto-discovery.
  - Layout follows the `framework/laravel` guideline: Eloquent models (including `User`) in `App\Infrastructure\Models`, controllers in
    `App\Infrastructure\Http\Controllers`, middleware in `App\Infrastructure\Http\Middleware`, service providers (including the Filament panel
    provider) in `App\Domain\Providers`. The skeleton's `app/Models`, `app/Http` and `app/Providers` are removed through `delete.txt`;
    `laravel/base` overrides `config/auth.php`, `UserFactory` and `DatabaseSeeder` (and the skeleton copies of these files, and of `.env.example`,
    were stripped as `skeleton:sync` does) and the model names its factory with `#[UseFactory]`. Console commands are registered from
    `app/Infrastructure/Console/Commands` (`bootstrap/app.php`, owned by `laravel/base`, `laravel/inertia-vue` and, in `laravel-inertia`, `laravel/auth-inertia`).
  - `App\Domain\Providers` is the one namespace of the domain that may use the container, facades and the framework.
    `tests/Unit/Architecture/LayerDependencyTest.php` (helpers in `tests/Support/Architecture`, plain PHPUnit, no app boot) reads every file in
    `app/` with the tokenizer: `App\Domain` outside `CQRS` and `Providers` must not use `Illuminate\Database`/`Http`/`Support\Facades`, the container,
    the session, `App\Application` or `App\Infrastructure`; `App\Domain\CQRS` may use `App\Infrastructure\Models` only; `App\Application` must not
    use `App\Infrastructure`. `LayerRuleDetectionTest` feeds each rule in-memory samples (including the Providers exemption).
  - `esoul-cz/laravel-cqrs ^1.0` is a runtime dependency of every Laravel template (from Packagist; no `repositories` entry);
    `config/cqrs.php` is the published config of the reference projects (discovery of `app/Domain/CQRS`), and `app/Domain/CQRS/{Command,Query}`
    exist (`.gitkeep`) because the buses require them.
  - Local dev mail: the dev `docker-compose.yml` has a Mailpit service (inbox on `MAILPIT_UI_PORT`, default 8025, SMTP published on `MAIL_PORT`);
    `.env.example` uses `MAIL_MAILER=smtp`, `127.0.0.1:1025` and the `laravel` service overrides `MAIL_HOST=mailpit`. `laravel/base` ships its
    own `.env.example` (the skeleton's with the mail block changed) because `append/` cannot change an existing line.
  - `composer coverage` (alias of `test:coverage`) writes `test-coverage/` (gitignored); `phpstan.neon` includes `bleedingEdge`.
  - Composer `scripts.test` is `artisan test --parallel` (a string, because the builder unions script lists and would keep the skeleton's
    `artisan test`); Pint/Larastan/Infection/PHPUnit versions come from the reference projects (`larastan ^3.0`, `infection ^0.35`, `phpunit ^13.2`).
  - `laravel/boost` is a dev dependency; `boost:update` runs after `composer update` but may fail without a `.env` (`|| true`).
  - Filament admin: `users.is_admin` boolean column (migration `0001_01_01_000003`), not mass assignable; `php artisan admin:promote <email>` is a
    small addition so the first admin can be created. Panel id/path `admin`, colour Amber (Filament default).
  - Sign-in (`laravel/auth-inertia`, only in `laravel-inertia`): Laravel's own session guard with Breeze-shaped controllers (`App\Infrastructure\Http\Controllers\{Auth,Settings}`),
    lifted from plemenna_kniha without its roles, e-mail verification, account provisioning and design system, and written against the security guideline
    (`security-and-data.md#sessions-and-accounts`). No Fortify and no Sanctum (a session guard needs neither; the `ai-connector` addon brings its own Passport guard), no
    registration route (accounts come from `php artisan user:create`) and no e-mail verification (an account is created by a person at eSoul, there is no sign-up to
    verify). What it does: login throttled per e-mail and client address (5 per minute) per account (20 per 15 minutes) and per client address across accounts (30 per 10 minutes), a new session id on login, logout that
    invalidates the session, regenerates the CSRF token and clears the encrypted Inertia history; forgot/reset password with one generic answer for every address (and for a
    bad token), throttled per address and per client; a settings page for the password (`current_password`, `different`, `Password::defaults()` = 12+ characters, plus the
    leaked-password check in production) that ends the account's other sessions (`AuthenticateSession` in `bootstrap/app.php`, `Auth::logoutOtherDevices`) and rotates the
    remember token; `users.must_change_password` (a user who may only change the password and sign out, until they do; `user:create --must-change-password`);
    `Cache-Control: no-store` for signed-in pages; `users.last_login_at`; `/` redirects to the login or to the `dashboard` page. `users.is_admin` is the same migration file
    as `laravel/filament`'s (`0001_01_01_000003_add_is_admin_to_users_table.php`, byte for byte), so a variant that takes both layers gets one migration, and it is read by the
    `pulse` and `ai-connector` addons; `must_change_password` and `last_login_at` are `0001_01_01_000004`. The Vue pages, layouts and account menu come with the styling addon (`design-system` or `tailwind-shadcn`; the layer keeps their tests), Wayfinder routes and actions, and the texts of `lang/<locale>/sign-in.php`
    (server messages and the `ui` group, which reaches the pages as the shared prop `translations`; `en` and `cs` are shipped, the default locale stays `en`). The layer
    replaces the Welcome page and `WelcomePageTest` (`/` is a redirect), overwrites `User.php`, `bootstrap/providers.php` (adds `SignInServiceProvider`), `bootstrap/app.php`,
    `routes/web.php` and `HandleInertiaRequests` (each keeps its slots and the content of the layer below) and `tests/Feature/ExampleTest.php`. It is **not** in
    `laravel-inertia-filament` (Filament signs in at `/admin/login` and `canAccessPanel` reads `is_admin`; the Vue pages there would be a second sign-in for one user
    table, which needs its own decision) nor in `laravel-lunar` (Lunar has its own panel and staff model).
  - Lunar admin is moved to `/admin` (Lunar default is `/lunar`); Lunar config is not published; `lunar:install` is a manual step after `migrate`.
  - `laravel-filament` (no Inertia) keeps the skeleton's Vite/Tailwind `app.js`; its Jenkinsfile (from base) runs only the asset build as the JS check.
    Inertia variants overwrite the Jenkinsfile with the all-defaults `laravelPipeline` call. Both use the placeholder image `replace-with-app-name` and
    no `stack` (nothing is deployed until the project sets one).
  - Inertia SSR is off (`INERTIA_SSR_ENABLED=false` in `.env.example` and `phpunit.xml`); there is no `ssr.ts`. Tests call `withoutVite()` (TestCase
    override) because PHP tests run before the asset build. Root view uses the `@inertia` / `@inertiaHead` directives (Inertia 3.7).
  - Production image: Supervisor runs php-fpm, queue worker and scheduler as in vono-iis (no `queue:work <connection>` argument, no seeders); the Node
    stage does not need PHP (`PHP_ARTIFACTS_PREGENERATED=true` says the PHP stage generated every file a Vite plugin would call PHP for, e.g. the Wayfinder files); `pnpm install --frozen-lockfile`
    requires a committed `pnpm-lock.yaml`. The image was built and smoke-tested (supervisor + php-fpm RUNNING, healthcheck OK) for `laravel-inertia`
    only, from a build dir that already had lock files; the dev compose stack was not started.
  - Dev compose runs MariaDB `12.3` and overrides `DB_*` for the `laravel` service only; the dev image runs php-fpm, queue, scheduler and Vite as the
    host user (`WWWUSER`/`WWWGROUP`). Vite is reached directly on `VITE_PORT` (no nginx proxy).
  - pnpm is pinned to `12.21.0` (`packageManager`); pnpm 12 reads only auth, registry, TLS, proxy and `local-address` settings from
    `.npmrc`, so `ignoreScripts: true` and the Inertia `publicHoistPattern` live in `pnpm-workspace.yaml`. Node 26 ships without corepack:
    the Dockerfiles install pnpm with `npm install --global pnpm@${PNPM_VERSION}`.
  - Frontend packages follow the reference versions (Vite 8, Vitest 5, ESLint 10, TypeScript 6); Tailwind 4.3, `components.json` (`new-york` style) and shadcn-vue are the addon `tailwind-shadcn`.
- `lsr/base`: assumptions, verification and open questions are in [`layers/lsr/base/README.md`](layers/lsr/base/README.md).
- Astro layers (`astro/static`, `astro/cms-client`, `astro/ssr`, `astro-cms/root`) and `laravel/cms`: a site with a CMS is three repositories, each created
  from its own template: `laravel-cms` (backend), `astro-cms-frontend` and the thin root `astro-cms` (documentation, the contract, the
  NGINX example and `bin/add-submodules`, which adds the other two as submodules). Each repository has its own `esoul-guidelines.json`,
  Jenkinsfile and pipeline (D-22 is reversed); the Jenkinsfiles are one call of `astroPipeline` (`astro-cms-frontend`: image mode with the
  CMS publish callback; `astro-static`: static mode; `astro-ssr`: image mode with `useVerifiedBuild: false`, its image builds from source).
  - The admin lives on the site's domain under `/admin` (default) or on `admin.<domain>`; `docker/nginx.example` holds both server layouts
    (Mode B commented) and the root README explains how to choose (decision D-17). No code differs: only nginx, `APP_URL`, and the
    `CMS_API_URL` and `cms.callbackUrl` of the frontend Jenkinsfile.
    `SESSION_DOMAIN` stays `null` in both, CORS is not needed because the static build fetches the export server-side.
  - `astro/cms-client` replaces `astro.config.mjs` of `astro/static` (it registers the media integration) and deletes `src/pages/index.astro`
    (the home page is rendered from the export by `[...slug].astro`). `scripts/verify-dist.mjs` loads an optional `scripts/verify-extra.mjs`.
  - Content model is minimal and generic: pages (slug, title, `isHome`, description, blocks `heading` / `text` / `image`) and one settings
    record; text is plain text, never HTML. Contract: `astro-cms/root/files/docs/contract.md`. No i18n, no shop; one Vue island (the mobile menu).
  - `CMS_SOURCE` is `api | fixture`; unset = `api` with a token, else `fixture`. There is no snapshot fallback. In CI (`CI` or `JENKINS_URL`)
    the fixture is used only with `CMS_SOURCE=fixture` set in the process environment, so a deploy build (CMS_SOURCE=api) fails when the API is unreachable.
  - The fixture is generated from the backend golden export, which the frontend carries as a copy in `contract/` (`pnpm contract:sync` copies it
    from `../backend/tests/Fixtures`; `pnpm fixture:check` always compares the schema version and, when `../backend` exists, the copy with the
    backend originals). A builder test (`ContractCopyTest`) guards the copy against the `laravel/cms` golden export.
  - Source Sans 3 (SIL OFL, copied from a reference project's `src/assets/fonts`) is the placeholder local font.
  - Provider list: `laravel/cms` overwrites `bootstrap/providers.php` with `[AppServiceProvider, AdminPanelProvider, CmsServiceProvider]` (the last layer owns the list).
    The `cms-media` / `cms-public` disks are added by `CmsServiceProvider` (config/filesystems.php stays the skeleton's).
  - The CMS follows the layer rules: `App\Application` holds only contracts (`Contract\Cms\PublicMediaStore`, `BuildTrigger`, implemented by
    `Infrastructure\Cms\PublicMedia` / `JenkinsClient` and bound in `CmsServiceProvider`), DTOs and `ContentChanges` (a cache stamp). The export
    and the publish workflow are CQRS: `ExportContentQuery`, `GetPublishOverviewQuery`, and the commands `StartPublish`, `RefreshPublish`,
    `MarkPublishFailed`, `FinishPublish` under `App\Domain\CQRS`, called through the `QueryBus`/`CommandBus` facades by the controllers and the
    Filament page. Controllers, middleware and the prune command moved to `Infrastructure\Http\{Controllers,Middleware}` and
    `Infrastructure\Console\Commands`.
  - Page content changes only through the Application commands (ADR-0004 Decision 9): `PageWriter` is the one writer of `pages` (`SavePage`, `ApprovePageRevision`, `RestorePageRevision`),
    every write is checked by `PageContent` and the block catalogue and recorded in `page_revisions`; a client that must not publish (an assistant, through the `ai-connector` addon)
    uses `CreateDraftPage` (unpublished) and `ProposePageRevision` (a pending revision that is never written to `pages` and never exported; a person accepts or rejects it under
    "Pending changes"). The layer has no AI, `laravel/mcp` or Passport code; the addon's `cms` tools call these commands and the queries `ListPages`, `GetPage`, `ListPageRevisions`,
    `GetPageRevision`, `ListBlockTypes`, `GetPendingRevisions` (see the layer README, "Headless CMS").
  - Admin uploads sit on a public-visibility `cms-media` disk (served at `/cms-media/` by nginx, images only, CSP sandbox) so Filament can preview them.
  - `pnpm-workspace.yaml` has `minimumReleaseAge: 1440` and `allowBuilds` (pnpm 12 ignores `onlyBuiltDependencies`).
  - ESLint (`eslint.config.js`, flat config: ESLint recommended + typescript-eslint + eslint-plugin-astro, `no-explicit-any` as error) ships in `astro/static`
    with `pnpm eslint` / `pnpm eslint:fix`; the Vue integration (`@astrojs/vue`, `vue-tsc`) arrives with `astro/cms-client`.
    The default CI check set is `pnpm audit`, `eslint`, `format:check`, `check`, `test`, `build`, `verify`. The Playwright specs (`pnpm test:e2e`) are not part of it: they run locally before the review. The CSP is Astro's `security.csp` (a `<meta>` tag with hashes);
    `frame-ancestors` / `X-Frame-Options` and the other response headers stay in nginx. `smoke.spec.ts` asserts the CSP tag and a console free of errors and violations.
  - Prettier in the frontend follows the baseline (printWidth 150, tabWidth 4); `esoul-guidelines.json` is in `.prettierignore` (written by the builder / installer).
  - Guidelines: `framework/astro` for every Astro template, `framework/laravel` and its packages for `laravel-cms`; since each repository has its own
    config, topics no longer merge across the halves of a site.
