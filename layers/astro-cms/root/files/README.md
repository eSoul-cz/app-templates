# Project

Static website (Astro) with a headless CMS (Laravel + Filament). Editors work in the admin of the backend; the public site is a static
build that the site's **publisher**, a container next to the backend, rebuilds and installs in seconds: after every accepted change
(`DEPLOY_SCHEME=auto`, the default) or from the **Publish** page (`manual`). Jenkins checks and deploys code, never content.

This repository is the thin **monorepo** of the project: shared documentation and tools, and two git submodules, each its own repository
with its own pipeline. Nothing is built or deployed from here.

| Path | What |
| --- | --- |
| `frontend/` | Submodule: the Astro 7 static site (created from the `astro-cms-frontend` template). Content comes from the CMS export at build time; it also ships the site's publisher (`publisher/`). |
| `backend/` | Submodule: Laravel 13 + Filament 5, sites and their languages, pages, shared blocks and site settings, the export API, publishing, the form endpoint (created from the `laravel-cms` template). |
| `docs/contract.md` | The contract between the halves (versioned, guarded by the golden export). |
| `docker/nginx.example` | One NGINX site definition for the site and the backend (backend on a subdomain; the path variant is commented). |
| `bin/add-submodules` | Adds the two repositories as submodules (`composer submodules -- <frontend-url> <backend-url>` does the same). |

## Getting started

1. Clone with the submodules: `git clone --recurse-submodules git@github.com:eSoul-cz/<repository>.git` (an existing clone: `git submodule update --init --recursive`), then `git lfs pull` where a repository keeps `assets/` or `.pen` files in LFS.
2. Agent skills: each repository commits its `skills-lock.json` and `.agents/skills/`, so they come with the clone; `npx skills experimental_install` restores or refreshes them. Optional personal layers (installed once per user, not part of the project): `npx @esoul-cz/skills install project helpers`; `npx @esoul-cz/skills layers` lists them.
3. Local environment: [Local development](#local-development), and the README of the backend and the frontend.
4. Access, asked from the project lead or devops: the GitHub repositories, the Freelo project (`CONTEXT.md` › Freelo), the Jenkins jobs of the backend and the frontend (the `Jenkins` check runs on every pull request), Komodo (read-only, for the stacks and their logs) and the project's vault in 1Password (secrets, the tokens of the sites and staging logins live there, never in Git). Then read `AGENTS.md` and `CONTEXT.md`.

## Setup

1. Create the two repositories from the templates (`composer create-project esoul-cz/template-astro-cms-frontend:dev-main` and
   `composer create-project esoul-cz/template-laravel-cms:dev-main`; the variants are published as `dev-main` only, so Composer needs the version, or the Packagist-less equivalent), push each to its own GitHub repository.
2. In this repository (`git init` first): `sh bin/add-submodules <frontend-repository-url> <backend-repository-url>`, then commit
   `.gitmodules` and the two pointers. Every other checkout runs `git submodule update --init --recursive`.
3. Fill `CONTEXT.md` (archetype `C-headless`, where the backend lives, business time zone, tasking) and set up the two repositories
   as their own READMEs say.

The submodule pointers move when a half is released (`git add frontend backend`). A change to the contract is a pull request in each repository.

## Where the backend lives

NGINX serves the frontend and the backend from **one site definition** (`docker/nginx.example`). The default, and the recommendation, is a
**subdomain**; a path of the site's domain is a documented exception for a project that is forced onto one hostname. Record the choice in
`CONTEXT.md`.

| | Subdomain (default) | Path `/admin` (exception) |
| --- | --- | --- |
| Admin URL | `https://admin.example.com/admin` | `https://example.com/admin` |
| nginx | a site block (static + `/_cms/`) and an `admin.` block that routes `/admin`, `/forms`, `/livewire-*`, `/up` to php-fpm, refuses `/cms-api/` and serves `/cms-media/`, `/_cms/` and the panel assets | one block: the static site, the backend's own paths routed to php-fpm, `/cms-api/` refused |
| `APP_URL` (backend) | `https://admin.example.com` | `https://example.com` |
| `SESSION_DOMAIN` / `SESSION_PATH` | `null` / `/` (host-only cookie; never `.example.com`) | `null` / `/admin` |
| `CMS_ADMIN_PATH_MODE` (backend) | `false` | `true`: the Livewire update and upload routes move under `/admin/livewire/` |
| `CMS_API_URL` (frontend build, [Jenkins fallback](#jenkins-fallback) only) | `https://admin.example.com/cms-api/v1` | `https://example.com/cms-api/v1` |
| `CMS_FORMS_ALLOWED_ORIGINS` | `https://example.com` | `https://example.com` |

- **Why a subdomain:** the admin session cookie is host-only and never reaches the public site, the admin has its own CSP and access rules (VPN or IP
  allowlist on `admin.` without touching the site), and the public site exposes no PHP routes.
- **Why the path variant needs more:** a host-only cookie is sent with every request to the host, so on a path the cookie has to be scoped to the backend
  (`SESSION_PATH=/admin`). Livewire posts its updates and uploads outside `/admin` by default, and those would no longer carry the cookie;
  `CMS_ADMIN_PATH_MODE=true` moves them under `/admin`. Test the admin login, a page save and an image upload after switching.
- CORS is never needed: the static build fetches the export server-side and visitors' browsers only navigate (the form post is a navigation).
- **The CMS API is not public in either mode.** The publisher reads the export and reports over FastCGI on the project network, so NGINX refuses
  `/cms-api/` and `CMS_API_ALLOWED_IPS` stays empty; the tokens of the sites are the control. Only a site on the [Jenkins fallback](#jenkins-fallback)
  keeps `/cms-api/` open.
- Switching later means changing nginx, the backend `.env` and the DNS record (on the Jenkins fallback also `CMS_API_URL` in the frontend `Jenkinsfile`); the exported media URLs are relative (`/_cms/<hash>`).

## Local development

```sh
# backend (see backend/README.md for the full setup)
cd backend && composer install && cp .env.example .env && php artisan key:generate && php artisan migrate
php artisan make:filament-user                      # admin at http://localhost:8080/admin
php artisan cms:site:create main --url=http://localhost:4321
# in backend/.env: CMS_SITE_MAIN_EXPORT_TOKEN=<random string>, and DEPLOY_SCHEME=manual (no publisher runs locally)

# frontend
cd frontend && pnpm install
CMS_SOURCE=fixture pnpm dev                         # no backend needed
# or against the running backend: CMS_API_URL=http://localhost:8080/cms-api/v1, CMS_API_TOKEN=<CMS_SITE_MAIN_EXPORT_TOKEN>
```

After a backend change to the exporter: `cd backend && GOLDEN_UPDATE=1 php artisan test --filter=GoldenExportTest`, then `cd ../frontend && pnpm contract:sync`
(see `docs/contract.md`, "Golden export, golden copy and fixture").

## Publish flow

```text
editor ── save (auto) / Publish (manual) ─▶ StartPublishCommand ── POST /publishes {publishId} ──▶ publisher-<site key>:8787
   ▲  (Filament)                              │ checks the export,                                   │ astro build ◀── GET /cms-api/v1/export over FastCGI (cms:9000)
   │                                          │ writes a `publishes` row                             │ verify-dist, static-site-release.sh install ──▶ site/current
   └──── live / failed ◀── POST /cms-api/v1/publishes/<id>/status over FastCGI ◀─────────────────────┘
                          all on the project network prj-<project>; nothing of it is public
```

1. An editor saves pages, shared blocks or settings in Filament. With `DEPLOY_SCHEME=auto` (the default of new projects) every accepted
   change publishes the sites it touches: one queued job per site waits until no change came for `CMS_AUTO_PUBLISH_DEBOUNCE` seconds (3),
   at most `CMS_AUTO_PUBLISH_MAX_WAIT` (30), and the editor sees "Saved. Publishing…", then a notification "live" or "failed". With
   `manual` the **Publish** page lists the unpublished changes per site and its button starts the publish. Drafts and pending proposals
   change nothing a site shows.
2. `StartPublishCommand` refuses content with export problems (the same rules as the Zod schema) and a site without its tokens (the
   Publish page names the missing variables). Otherwise it stores a `publishes` row and posts it to the site's publisher
   (`CMS_PUBLISHER_URL`, default `http://publisher-{site}:8787`, bearer `CMS_SITE_<KEY>_PUBLISHER_TOKEN`). A publish may start while
   another one runs: the publisher coalesces them into its next build, so the latest content wins.
3. The publisher builds the site: the export comes over FastCGI through the publisher's gateway (bearer `CMS_SITE_<KEY>_EXPORT_TOKEN`).
   While serving it, the backend copies every referenced image to `storage/app/cms-public/<sha256[0:20]>.<ext>`; nginx serves it at
   `/_cms/`. The build validates the export with Zod, checks the media, builds, runs `verify-dist` and installs the release into
   `site/current`. A failed step leaves `current` as it is. **The build fails when the export is unreachable or invalid**: it never
   falls back to the fixture or to old data.
4. The publisher reports `{result, release, contentHash}`, or the end of the build log on failure, to
   `POST /cms-api/v1/publishes/<id>/status` (bearer `CMS_SITE_<KEY>_CALLBACK_TOKEN`), over FastCGI as well.
5. The callback is best effort. **Refresh status** asks the publisher (`GET /publishes/<id>`), and a publish without a result after
   `CMS_PUBLISH_TIMEOUT` minutes (default 10) is marked failed. With `auto`, an unreachable publisher is tried again after 10 s, 60 s
   and 5 min, then the editor and the administrators are told; administrators also get **Rebuild now**.

- **One site, one publisher.** The publisher is the only container of the frontend's stack (`static-publisher` shape of
  esoul-infrastructure), on the project network only, alias `publisher-<site key>`; the backend joins the same network as `cms`. The
  server's NGINX serves `site/current` of the stack and `/_cms/` from the backend's storage. One backend MAY publish several sites
  (`CMS_SITE_MODE`, the backend README): each has its own publisher and its own `CMS_SITE_<KEY>_*` tokens.
- **A code deploy** (Jenkins, `astroPipeline` in publisher mode, the frontend README "Delivery") pushes a new publisher image; the
  publisher builds the current content at start and reports it (trigger `start`). No image carries a built site, so a code deploy never
  overwrites newer content.
- **Rollback:** the publisher's `POST /rollbacks` switches `current` back to an earlier release (`docs/contract.md`, "Publisher API"),
  and the previous publisher image rolls back the code. Jenkins' `rollbackStaticSite` cannot: the files belong to the publisher's user
  (ADR-0010, Decision 7). `/.well-known/release` of the site names the live release.
- **Incremental builds** (`PUBLISHER_INCREMENTAL`, off by default) and their guards, the forced build every day and the comparison with a
  full build: the frontend README "Publisher". The wire contract of the publisher is `docs/contract.md`, "Publisher API".

Media: names are content addressed, so files are immutable and cacheable for a year. `cms:prune-public-media` (daily 03:30)
deletes files that no build of the last 7 days referenced.

### Jenkins fallback

A site MAY publish through its Jenkins job instead (ADR-0010 of esoul-infrastructure): `CMS_BUILD_TRIGGER=jenkins` in the backend, only
with `DEPLOY_SCHEME=manual` (the backend refuses to start with `auto`). The Publish button then starts the job
(`CMS_SITE_<KEY>_JENKINS_JOB_URL`, `CMS_JENKINS_USER`, `CMS_JENKINS_API_TOKEN`) with `CMS_PUBLISH_ID`, one publish of a site at a time.
The frontend `Jenkinsfile` in `mode: 'image'` reads the export over the public `CMS_API_URL`, carries `dist/` in a `FROM scratch`
image to a `static-image` stack and reports to the callback with its `buildUrl`; rollback is the previous image. This needs `/cms-api/`
public: nginx routes it to the backend, and **`CMS_API_ALLOWED_IPS` has to contain the address of the build agent**, so a changed agent
address makes every publish answer 403 until the list is updated (record the address in the frontend `README.md`).

### Setup checklist

- Sites: `php artisan cms:site:create <key> --url=https://<domain> [--locale=cs]` for each site, its languages under **Sites** in the admin.
- Backend `.env`: `CMS_SITE_MODE`, `DEPLOY_SCHEME`, per site `CMS_SITE_<KEY>_EXPORT_TOKEN`, `CMS_SITE_<KEY>_CALLBACK_TOKEN` and
  `CMS_SITE_<KEY>_PUBLISHER_TOKEN` (secrets of the stack), `CMS_API_ALLOWED_IPS` empty, and for the forms `CMS_FORMS_ALLOWED_ORIGINS`,
  `CMS_FORMS_RECIPIENTS`, `CMS_FORMS_RECAPTCHA_SECRET`, `TRUSTED_PROXIES`.
- The publisher's stack: `PUBLISHER_TOKEN`, `CMS_API_TOKEN` and `CMS_CALLBACK_TOKEN` are the site's publisher, export and callback
  tokens; `SITE_URL` and, on staging, `PUBLIC_NOINDEX` come from the manifest's `env`.
- Manifests (esoul-infrastructure `server/apps/README.md`, "The static-publisher shape"): the backend's sets `project_network` and
  `nginx.refuse_cms_api`, the frontend's uses the `static-publisher` shape with the same `project_network` and `publisher.cms`,
  `publisher.site`; a site with several languages lists them in `locales` (a 404 page per language).
- nginx: `docker/nginx.example` is the reference; on eSoul's servers the manifests render the sites. The static release root
  (`site/current`) and the backend directories (`storage/app/cms-public`, `storage/app/cms-media`, `public/`) must be readable by nginx.
- Staging: build with `PUBLIC_NOINDEX=true` (noindex meta, `Disallow: /`, no sitemap, no `llms.txt` entries) behind HTTP basic auth. Production leaves it unset.

## Notes

- The content model is deliberately minimal (sites, each with its languages; pages per language with heading / text / image blocks and
  shared blocks; settings per site and language). Languages, fallback pages and their URLs are `docs/contract.md`, "Languages and fallback". Extend the
  exporter, the Zod schema, `Blocks.astro`, the Markdown renderer and `docs/contract.md` together, in a pull request in each repository.
- A site without a CMS needs only the `astro-static` template; if it needs a form it starts its small backend from `laravel-cms`.
- `esoul-guidelines.json` of this repository holds the layers for the shared documentation; each submodule has its own.
- This repository has a `composer.json` with `esoul-cz/guidelines` as a dev dependency: `composer install`, then `vendor/bin/esoul-guidelines sync`
  (`composer update` runs it) and `vendor/bin/esoul-guidelines check`. Nothing is built from here and it has no pipeline, so nothing checks it in CI; if you
  add one, run `vendor/bin/esoul-guidelines check` after `composer install` (the version of its `composer.lock`).
  The submodules have no `vendor/`: their READMEs ("Guidelines") show how to run the command without PHP in the project (Composer global, the PHAR of the
  recorded version, Docker), and the `astroPipeline` of their `Jenkinsfile` runs `check` with the version recorded in their `esoul-guidelines.lock`.

## Addons

The addons this project took are listed in `.esoul/template.json`; their documentation is linked below.

<!-- @esoul-slot addons -->
