# Site (frontend)

Static website built with Astro 7 from the content of a headless CMS (the Laravel + Filament `backend`, its own repository).
The site is built by its publisher (`publisher/`, "Publisher"), a container of the Komodo stack that builds the content export
into a new release (`releases/<id>/`, `current`) whenever the CMS publishes. This file is about running and operating the frontend; the engineering rules are in
`docs/project_guidelines/`, the contract with the backend is `docs/contract.md` of the monorepo (`astro-cms` template) and the golden
file in `contract/`.

## Getting started

1. Clone: `git clone git@github.com:eSoul-cz/<repository>.git`, then `git lfs pull` where the project keeps `assets/` or `.pen` files in LFS.
2. Agent skills: the project commits `skills-lock.json` and `.agents/skills/`, so they come with the clone; `npx skills experimental_install` restores or refreshes them. Optional personal layers (installed once per user, not part of the project): `npx @esoul-cz/skills install project helpers`; `npx @esoul-cz/skills layers` lists them.
3. Local environment: [Requirements](#requirements), then `pnpm install --frozen-lockfile` and `pnpm dev` ([Commands](#commands)); the content comes from the backend ([Configuration](#configuration)).
4. Access, asked from the project lead or devops: the GitHub repository, the Freelo project (`CONTEXT.md` › Freelo), the Jenkins job (its `Jenkins` check runs on every pull request), Komodo (read-only, for the stack and its logs) and the project's vault in 1Password (secrets and staging logins live there, never in Git). Then read `AGENTS.md` and `CONTEXT.md`.

## Requirements

- Node.js 26 (`.nvmrc`) and the pnpm version pinned in `package.json` (`packageManager`; Node 26 ships without corepack:
  `npm install --global pnpm@<version>`).
- A committed `pnpm-lock.yaml` (`pnpm install` creates it; the image build runs `pnpm install --frozen-lockfile`).
- Playwright browsers for the e2e checks: `pnpm exec playwright install chromium`.
- Go 1.27 only to change the publisher (`publisher/`, "Publisher"); its image build compiles and tests it in Docker.

## Commands

```sh
pnpm install --frozen-lockfile
CMS_SOURCE=fixture pnpm dev    # dev server, http://localhost:4321, content from the committed fixture (no backend needed)
pnpm build                     # static build into dist/ (CMS_SOURCE=fixture, or api with CMS_API_URL and CMS_API_TOKEN)
pnpm verify                    # checks dist/: titles, canonicals, CSP, sitemap with lastmod, llms.txt, Markdown versions, media, export
pnpm eslint                    # read-only; `pnpm eslint:fix` rewrites
pnpm format:check              # read-only; `pnpm format` rewrites
pnpm check                     # astro check + vue-tsc --noEmit
pnpm test                      # Vitest (routes, Markdown renderer, llms.txt, the mobile menu island)
pnpm fixture:check             # contract/ copy of the golden export, schema version and the fixture
pnpm test:e2e                  # Playwright smoke, SEO and CMS specs on dist/ (desktop 1440 px and mobile 390 px)
pnpm audit                     # known advisories (accepted ones are in pnpm-workspace.yaml with reason and date)
```

Run the read-only commands before every push; Jenkins runs the same ones in its `Checks` stage, on the fixture, except `pnpm test:e2e`:
the Playwright specs run only locally, before the review (`export CMS_SOURCE=fixture; pnpm build && pnpm test:e2e`). A deploy build
uses `CMS_SOURCE=api` and fails when the export is unreachable or invalid: it never falls back to the fixture or to old data.

## Guidelines

The rules in `docs/project_guidelines/` and the block in `AGENTS.md` are rendered by `esoul-guidelines` (`esoul-guidelines.json` holds the layers,
`esoul-guidelines.lock` what was written). The project has no PHP and no Composer dependency, so `vendor/bin/esoul-guidelines` does not exist.
**CI needs nothing from you:** the pipeline runs `esoul-guidelines check` with the version recorded in `esoul-guidelines.lock` (`package_version`, e.g. `v0.3.4`;
the `Guidelines check` stage downloads that release's PHAR, verifies its checksum and runs it), so a new guidelines release never breaks the build before you
`sync` to it. On your machine install the command in one of three ways (the same code, the commands of
[eSoul-cz/guidelines](https://github.com/eSoul-cz/guidelines#repositories-without-php)): **Composer global**, **the PHAR of the recorded version**, or
**the Docker image** (optional; its tag is the release that eSoul-cz/ci-images ships, which may differ from the recorded one, and `check` then reports outdated content).

```sh
# 1. Composer global (PHP 8.4+ and Composer); take the version of the lock (package_version without the "v")
composer global require esoul-cz/guidelines:<version>
export PATH="$(composer global config bin-dir --absolute):$PATH"   # once, e.g. in ~/.zshrc
esoul-guidelines sync        # after a new guidelines release: composer global update esoul-cz/guidelines, then sync
esoul-guidelines check       # read-only: exit 1 on drift (a generated block was edited) or outdated content

# 2. PHAR of the recorded version (PHP 8.4+, no Composer); this is what CI runs
VERSION=$(php -r 'echo json_decode(file_get_contents("esoul-guidelines.lock"))->package_version;')   # e.g. v0.3.4
BASE="https://github.com/eSoul-cz/guidelines/releases/download/${VERSION}"
curl -fsSL -O "$BASE/esoul-guidelines.phar" -O "$BASE/esoul-guidelines.phar.sha256"
sha256sum -c esoul-guidelines.phar.sha256     # macOS: shasum -a 256 -c esoul-guidelines.phar.sha256
chmod +x esoul-guidelines.phar
sudo mv esoul-guidelines.phar /usr/local/bin/esoul-guidelines   # or run it without installing: php esoul-guidelines.phar sync

# 3. Docker (optional; no PHP; log in first: docker login rg.fr-par.scw.cloud); the tag is one release line of the image, not necessarily the recorded version
docker run --rm -v "$PWD:/app" -w /app --user "$(id -u):$(id -g)" rg.fr-par.scw.cloud/testing-images/esoul-guidelines:0.3 sync
docker run --rm -v "$PWD:/app" -w /app --user "$(id -u):$(id -g)" rg.fr-par.scw.cloud/testing-images/esoul-guidelines:0.3 check
```

Run `sync` after a guidelines update and commit the result (`docs/project_guidelines/`, `AGENTS.md`, `esoul-guidelines.lock`); never edit the generated
blocks by hand. Jenkins runs `esoul-guidelines check` of the version in the lock and fails the build on drift or outdated content.

## Configuration

Values are build arguments (`.env.example` lists them); the process environment wins over `.env`.

| Variable                       | Meaning                                                                                                                                           |
| ------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------- |
| `SITE_URL`                     | Canonical origin: canonical links, `og:url`, sitemap, `llms.txt`, Markdown links.                                                                 |
| `PUBLIC_NOINDEX`               | `true` while the preview is protected: `noindex` everywhere, `robots.txt` disallows everything, no sitemap.                                       |
| `CMS_API_URL`, `CMS_API_TOKEN` | Export endpoint (the publisher sets its gateway; Jenkins fallback: `https://admin.<domain>/cms-api/v1`) and its token (a secret, never in Git).   |
| `CMS_SOURCE`                   | `api` or `fixture`. Unset: `api` when a token is set, else `fixture`. In CI the fixture needs `CMS_SOURCE=fixture` in the process environment.    |
| `SITE_KEY`                     | The key of the site this frontend builds (`[a-z0-9-]`); a build of the export of another site fails. Set by the publisher's stack; unset locally. |

## Contract with the backend

`contract/content-export.golden.json` and `contract/pixel.png` are copies of the backend's `tests/Fixtures/` files; `src/lib/cms/fixture.json`
is generated from them.

- `pnpm fixture:check` compares the schema version of the copy with `SCHEMA_VERSION` in `src/lib/cms/schema.ts` and the fixture with the copy.
  With the backend checked out next to this repository (`../backend`, the monorepo) it also compares the copy byte for byte with the
  backend files; without it only the schema version is compared.
- After a backend change: `pnpm contract:sync` (needs `../backend`) copies the files and rebuilds the fixture. A contract change is a pull request in
  each repository, linked to each other.

## Pages and SEO

- Every page of the export is rendered by `src/pages/[...slug].astro`, in every language of the site: the default language at `/` and `/<slug>/`, the
  others at `/<code>/` and `/<code>/<slug>/`. `src/lib/cms/routes.ts` is the one module the URLs, the menu (pages with `inMenu`), the language switcher,
  `hreflang`, canonical links, Markdown versions, the sitemap and `llms.txt` come from.
- `noindex` pages (a field in the backend) stay out of the sitemap, `llms.txt` and the Markdown versions. The sitemap `lastmod` is the `updatedAt` of the
  page in the export, never the build time; a page with translations lists them as `hreflang` links and sitemap alternates (`x-default`: the default
  language).
- A page without a translation is shown from the default language (`fallback` in the export): the interface of its language, `lang` of the default
  language on the content, a notice above it and a canonical link to the original. It has no Markdown version and no `hreflang`, and is not in the
  sitemap or `llms.txt`.
- Interface texts (menu, skip link, the fallback notice, the 404 page) are in `src/i18n/<code>.ts`, one typed file per language, listed in
  `src/i18n/locales.ts`. A language the CMS adds needs its file first: the build fails and names it. Each language has its 404 page (`/404.html`,
  `/<code>/404.html`); the stack's NGINX serves it under the prefix (manifest key `locales`).
- Markdown versions are `/index.md` and `/<slug>.md` (under `/<code>/` in the other languages), advertised with `<link rel="alternate" type="text/markdown">`.
- Titles are at most 60 characters and descriptions 110-155 characters (checked by `e2e/seo.spec.ts`); the page image falls back to the image of the
  language's settings, then to `public/og-default.png` (1200x630: replace it).
- The mobile menu (`src/components/MobileMenu.vue`) is the one Vue island: its links are in the server HTML, the island only folds them behind a button.
- Forms post to the backend (`<backend>/forms/contact`, see the contract) with the page's language as `locale`; the site has no server code.

## Delivery

`Jenkinsfile`: one call of `astroPipeline` in publisher mode. Every build runs the checks on the fixture (no credential; the Playwright
specs are not among them, run them locally before the review), and `esoul-guidelines check` runs in its own stage (Docker image, see "Guidelines"). On the deploy
branches Jenkins then builds the publisher image from `publisher/Dockerfile` with the commit as `GIT_COMMIT`, pushes it and deploys the
Komodo stack (shape `static-publisher`); the new publisher builds the current content at start, and the stack's hook waits until that
release is live. Publishing content never goes through Jenkins. Rollback: the publisher's `POST /rollbacks` for the files ("Publisher",
not `rollbackStaticSite`: the files belong to the publisher), the previous image for the code. NGINX serves `site/current` of the stack
and `/_cms/` media from the backend's directory.

Jenkins fallback (`CMS_BUILD_TRIGGER=jenkins` in the backend, a `static-image` stack): `mode: 'image'` in the same `Jenkinsfile`. A
publish then starts the job with `CMS_PUBLISH_ID`, the build reads the real export with the export token, and the root `Dockerfile`
(`FROM scratch` + `COPY dist/ /dist/`) carries the verified `dist/` to the stack.

- Preview URL: _TBD_ (HTTP basic auth in the web server; the password is a Komodo variable, never in the repository).
- Deliberate deviations from the design: _none yet_.

## Publisher

`publisher/` is the long-running container that publishes the site from the CMS in seconds, without Jenkins (ADR-0010 of
esoul-infrastructure; the `static-publisher` stack shape on the server). Process 1 is a static Go binary that idles at a few MB
and spawns the build only when the CMS asks for one:

1. The CMS posts `POST /publishes {"publishId": <id>}` to `http://publisher-<site key>:8787` on the project network (bearer
   `PUBLISHER_TOKEN`). Publishes that arrive during a build share the next build, so the latest content always wins.
2. The build is `scripts/publish-build.sh <release id>`: `astro build` from the export (fetched through the publisher's gateway on
   `127.0.0.1:8788`, which reaches the CMS container over FastCGI at `cms:9000`), `scripts/verify-dist.mjs`, then
   `static-site-release.sh install` into `/site` (the same release layout as `deployStaticSite`). A failed step leaves `current` as
   it is; a build over `PUBLISHER_BUILD_TIMEOUT` is killed with all its processes.
3. The result goes to the CMS: `POST /cms-api/v1/publishes/<id>/status` with the release id and the content hash, or the end of
   the build log on failure. The CMS's **Refresh status** asks `GET /publishes/<id>`.

The publisher is process 1 of its container, with no init process: it reaps the orphans of builds itself, and it makes itself not
dumpable, so the build (third-party code, the same user) can read neither its environment nor its memory. The build's own environment
has neither `PUBLISHER_TOKEN` nor `CMS_CALLBACK_TOKEN`.

At start the publisher builds the current content once and reports it to the CMS (`POST /cms-api/v1/publishes`, trigger `start`):
this is how a code deploy reaches the site. A publish cut off by a restart is built again after it. The release ids are
`r<UTC time>-<7 hex of the commit>`, and `/.well-known/release` of the site names the live one. The API is in `docs/contract.md`
of the monorepo, "Publisher API".

**Rollback.** `/site` belongs to the publisher's user, so the publisher switches it back: `POST /rollbacks` (`{"to": "<release>"}`,
default the release that was live before the current one) runs `scripts/publish-build.sh --rollback`, which is
`static-site-release.sh rollback` under the lock of the release layout. It answers `409` while a build runs or a publish waits, and
`GET /release` names the live release. The release stays live until the next publish, which builds the current content again, or the
next deploy (a new container builds at start; a restart of the same container builds nothing); Jenkins' `rollbackStaticSite` is not
for a site with a publisher (ADR-0010, Decision 7).

The image is `publisher/Dockerfile`, built from the repository root:
`docker build -f publisher/Dockerfile --build-arg GIT_COMMIT=$(git rev-parse HEAD) .`. Its first stage runs `go vet` and
`go test`, so it never holds untested publisher code; the image has the source and `node_modules`, never a built site or a
secret. The stack provides the rest: `/site` (the release root), a volume at `node_modules/.astro` (the Astro cache and the
publisher's state), `/usr/local/lib/esoul/static-site-release.sh` and the CMS's public media at `/cms-public`, all from the
server.

| Variable                             | Meaning                                                                                                                                  |
| ------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------- |
| `PUBLISHER_TOKEN`                    | The CMS's bearer to the API (`CMS_SITE_<KEY>_PUBLISHER_TOKEN` of the CMS). Required.                                                     |
| `CMS_API_TOKEN`                      | The export token, read by the build (`CMS_SITE_<KEY>_EXPORT_TOKEN` of the CMS). Required.                                                |
| `CMS_CALLBACK_TOKEN`                 | The publisher's bearer to the CMS's callbacks (`CMS_SITE_<KEY>_CALLBACK_TOKEN`). Required. Kept from the build, as `PUBLISHER_TOKEN` is. |
| `SITE_KEY`, `CMS_HOST`               | Set by the stack: the site's key (in every log line) and the host name the CMS sees over FastCGI.                                        |
| `SITE_URL`, `PUBLIC_NOINDEX`         | As for any build (Configuration).                                                                                                        |
| `PUBLISHER_BUILD_TIMEOUT`            | Default `10m`.                                                                                                                           |
| `CMS_FASTCGI`, `CMS_SCRIPT_FILENAME` | Default `cms:9000` and `/var/www/public/index.php` (the `laravel-fpm` container).                                                        |
| `PUBLISHER_BUILD_ON_START`           | `0` skips the build at start (tests only).                                                                                               |
| `PUBLISHER_INCREMENTAL`              | `1` turns on incremental builds (below). Off by default.                                                                                 |
| `PUBLISHER_FORCE_INTERVAL`           | With incremental builds: how often a forced build runs. Default `24h`.                                                                   |
| `PUBLISHER_COMPARE_INTERVAL`         | With incremental builds: how often at most a release is compared with a forced build. Default `168h`.                                    |

**Incremental builds** (ADR-0010, Decision 10) are off by default while Astro's `experimental.incrementalBuild` is experimental. Turn
them on (`PUBLISHER_INCREMENTAL=1` in the manifest's `env`) for a site whose warm build takes more than about 5 s; small sites gain
nothing. A page is then copied from the previous build when its cache key (`src/lib/cms/site.ts`: the digest of its export entry and
a hash of the site, its language's settings and menu, its language links and `hreflang`) and its code are unchanged. A wrong key
would ship a stale page without an error, so the publisher guards it:

- the build at start (each code deploy) and one build every `PUBLISHER_FORCE_INTERVAL` render everything (`astro build --force`);
- when idle, at most every `PUBLISHER_COMPARE_INTERVAL`, it builds the content of the live incremental release in full and compares
  it with that release (`scripts/publish-build.sh --compare`). A difference is logged as an error ("the incremental release differs
  from a forced build", for an alert in Grafana) and the next build is forced, which repairs the site. A key that changes what a page
  renders must change `pageKey` too.
- after a rollback, through the API or by a person on the server (`PUBLISHER_EXPECT_CURRENT` finds it), neither the nightly build nor
  the comparison runs until the next publish, and a restart of the same container builds nothing: each would replace or misjudge the
  release that was chosen.

Logs are JSON lines on stdout (Loki). Change the publisher with its tests: `cd publisher && go test ./...` (Go 1.27). The
end-to-end test of the publisher runs in the CI of the templates (`e2e/astro-cms-publish/` of eSoul-cz/app-templates).

Jenkins builds and deploys this image (`astroPipeline`, publisher mode; "Delivery").

## Addons

The addons this project took are listed in `.esoul/template.json`; their documentation is linked below.

<!-- @esoul-slot addons -->
