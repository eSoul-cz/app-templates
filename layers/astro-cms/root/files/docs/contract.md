# Backend <-> frontend contract (v2)

The single source of truth for the data between the `backend` (Laravel + Filament, template `laravel-cms`) and the `frontend` (Astro,
template `astro-cms-frontend`), the two submodules of this repository. A change is ONE pull request in EACH repository, linked to
each other: the backend (exporter + golden test), the frontend (Zod schema, golden copy, fixture) and this file.

Conventions: JSON keys are **camelCase**, dates are ISO 8601, texts are plain text (never HTML). The version is the
handshake: the frontend accepts only `schemaVersion: 2` and fails the build otherwise. A field added later is **optional** in the
frontend schema (an older backend does not send it); a field that changes meaning or is removed is a new version. Version 2 (ADR-0011 and
ADR-0012 of esoul-infrastructure) made the export one **site** with its **languages**: `site`, `locales[]` with the settings of each, and
pages per language with `translationKey`, `inMenu` and `fallback`.

## 1. Content export: `GET /cms-api/v1/export`

- Authorization: `Authorization: Bearer <token>`, where the token is the export token of one site (`CMS_SITE_<KEY>_EXPORT_TOKEN` of the
  backend, `CMS_API_TOKEN` of the frontend): **the token chooses the site**. An unknown token answers 401, a site without its token
  cannot be exported (404). The frontend checks `site.key` against its `SITE_KEY` when that is set.
- Read by the build of the site: the publisher, over FastCGI (section 7), or a local build.
- Contains the site's published pages in every language of the site, grouped by language in the site's order of languages, each
  language ordered by `sort`, then `id`; plus one fallback entry per page that has no translation (below).
- When the content breaks the contract the endpoint answers `422 {"message", "problems": [...]}` instead of a payload the
  build would reject. The same `problems` stop the Publish button.

```jsonc
{
  "schemaVersion": 2,
  "generatedAt": "2026-11-18T08:00:00+00:00",
  "contentHash": "sha256:…",              // hash of the payload without generatedAt
  "site": { "key": "example", "name": "Example Site", "url": "https://example.com" },   // key: [a-z0-9-]; url: the canonical origin in the CMS
  "locales": [                             // at least one; exactly one is the default; the order of the site
    {
      "code": "en",                        // ^[a-z]{2}(-[a-z]{2})?$
      "default": true,
      "settings": {                        // fields left empty in another language are already the default language's
        "siteName": "Example Site",        // string, required
        "description": "…",                // string | null, default meta description
        "contactEmail": "hello@example.com", // string | null, a valid e-mail
        "footerText": "…",                 // string | null
        "ogImage": Image | null            // default Open Graph image
      }
    },
    { "code": "cs", "default": false, "settings": { … } }
  ],
  "pages": [
    {
      "id": 1,                             // unique within a language (a fallback entry has the id of its original)
      "locale": "en",                      // one of locales[].code
      "translationKey": "…",               // shared by every translation of one page; unique within a language
      "slug": "home",                      // ^[a-z0-9]+(-[a-z0-9]+)*$, unique within a language; a path segment of the URL
      "isHome": true,                      // exactly one per language; rendered at the language's root
      "inMenu": true,                      // the header of the language lists the pages with inMenu
      "sort": 10,
      "title": "Welcome",                  // string, required
      "description": "…",                  // string | null, meta description
      "blocks": [ Block ],
      "updatedAt": "2026-11-10T09:00:00+00:00",  // optional: when the page itself was last saved (ISO 8601 with offset)
      "noindex": false,                    // optional: true = noindex, left out of the sitemap, llms.txt and Markdown versions
      "ogImage": Image | null,             // optional: Open Graph image of this page (the language's image is used when null or absent)
      "fallback": null                     // null for a real page; see "Languages and fallback"
    }
  ]
}
```

`updatedAt`, `noindex` and `ogImage` of a page stay optional as in v1: the backend sends all three. The frontend uses `updatedAt`
as the `lastmod` of the sitemap (never the build time, so a rebuild does not touch the dates of unchanged pages), `noindex` for the robots
meta tag, the sitemap, `llms.txt` and the Markdown versions, and `ogImage ?? settings.ogImage` as the Open Graph image.

### Languages and fallback

- **URLs.** The default language lives at the root (`/`, `/<slug>/`, Markdown `/index.md`, `/<slug>.md`), every other language under its
  code (`/<code>/`, `/<code>/<slug>/`, `/<code>/index.md`, `/<code>/<slug>.md`). The slug of a home page is only an identifier. Any other
  page's slug is never `404` (each language has its error page, `/404.html` and `/<code>/404.html`) or `index` (the home page's Markdown),
  and in the default language never a language code.
- **Translations** of a page share `translationKey`. The frontend links them as `hreflang` alternates (absolute URLs, `x-default` = the
  default language's version) and in the sitemap, and its language switcher goes to the same page in every language.
- **Fallback.** A published default-language page with no published translation in language `L` (and not marked "Not offered in other
  languages") is sent once more as an entry of `L`: the original's id, `translationKey`, slug, title, blocks, menu flag and order, with
  `"locale": "L"` and `"fallback": { "contentLocale": "<default>", "originalPath": "/" | "/<slug>/" }`; it is `L`'s home when `L` has no home
  of its own. The frontend renders it at `/<L>/<slug>/` in `L`'s interface, with `lang="<default>"` on the content, a notice from `L`'s
  texts above it and a canonical link to `originalPath`. It has no Markdown version, no `hreflang` and is left out of the sitemap and
  `llms.txt`.
- **Interface texts** are the frontend's (`src/i18n/<code>.ts`, listed in `src/i18n/locales.ts`); a build whose export has a language
  without them fails and names it.
- **Invariants**, checked by the exporter and the Zod schema: exactly one default language, unique codes, every page's language in
  `locales`, exactly one home per language, slugs, ids and translation keys unique per language, a fallback only in another language than
  the default and only from the default.

### Blocks

```jsonc
{ "type": "heading", "level": 2 | 3, "text": "…" }
{ "type": "text", "body": "…" }            // plain text, a blank line separates paragraphs
{ "type": "image", "image": Image, "alt": "…", "caption": "…" | null }   // alt is required
```

Every block may carry an optional `"lang": "<code>"`: a block inlined from a shared block that fell back to the default language. The
frontend puts it on the block's element.

New block types are added to the exporter, to `blockSchema` in `frontend/src/lib/cms/schema.ts`, to
`frontend/src/components/Blocks.astro`, to the Markdown renderer `frontend/src/lib/cms/markdown.ts` and here, together.

### Files and media

```jsonc
// File
{ "url": "/_cms/<sha256[0:20]>.png", "mime": "image/png", "bytes": 12345, "sha256": "<64 hex>" }
// Image = File +
{ "width": 1200 | null, "height": 630 | null }
```

- The URL of a file is always `/_cms/<first 20 characters of sha256>.<ext>`; the extension follows `mime`
  (`image/webp` webp, `image/png` png, `image/jpeg` jpg, `image/avif` avif). No other type is served (no SVG).
- The backend writes the file to the `cms-public` disk before it answers, and the web server serves that disk at
  `/_cms/` (`docker/nginx.example`). Names are content addressed, so a file never changes: an edited image gets a
  new name and reaches the site only after a publish.
- The frontend does not download images. It checks that the URL matches the sha256 and sends `HEAD` to every file
  (200 and the size from `bytes`), otherwise the build fails.
- The fixture (`CMS_SOURCE=fixture`) carries relative paths into `src/lib/cms/fixture-media/` instead of URLs; the build copies
  them to `dist/_cms`.
- Unused files are removed by `cms:prune-public-media` (daily): files that no build of the last 7 days referenced.

## 2. Publish callback: `POST /cms-api/v1/publishes/{id}/status`

The site's build reports the result of a publish: its publisher (section 7), or with `CMS_BUILD_TRIGGER=jenkins` its Jenkins job.

- Authorization: `Authorization: Bearer <CMS_SITE_<KEY>_CALLBACK_TOKEN>` of the publish's site (`CMS_CALLBACK_TOKEN` of the publisher);
  404 when no site has one, 401 when it matches no site or more than one, 404 for a publish of another site.
- Body: `{ "result": "SUCCESS" | "UNSTABLE" | "FAILURE" | "ABORTED" | …, "contentHash": "sha256:…", "message": "…" }`, plus
  `"release": "r…"` from the publisher or `"buildUrl": "https://…"` from Jenkins. Only `result` is required. `SUCCESS` and `UNSTABLE`
  count as deployed (`UNSTABLE` adds a note), everything else as failed.
- Answer: `200 {"status": "success" | "failed"}`.
- A result that arrives after the publish was ended by the timeout or by an admin is recorded with a note; it does not reopen the publish.
- The publisher's start build goes to `POST /cms-api/v1/publishes` with the same token and body plus `"trigger": "start"`
  (`201 {"publishId": …}`, section 7).

## 3. Trigger: backend -> build

- **`CMS_BUILD_TRIGGER=publisher`** (default): `POST {CMS_PUBLISHER_URL}/publishes` (`http://publisher-{site}:8787` on the project
  network) with `Authorization: Bearer <CMS_SITE_<KEY>_PUBLISHER_TOKEN>` and `{"publishId": <id>, "trigger": "manual" | "auto"}`;
  `202` means queued, anything else fails the publish. A publish may start while another one runs (the publisher coalesces them).
  **Refresh status** reads `GET /publishes/{id}`; `404` marks the publish failed. With `DEPLOY_SCHEME=auto` the backend sends every
  accepted change itself, a few seconds after the last one (`trigger: "auto"`). Details in section 7.
- **`CMS_BUILD_TRIGGER=jenkins`**: `POST {CMS_SITE_<KEY>_JENKINS_JOB_URL}/buildWithParameters` with basic auth (`CMS_JENKINS_USER` + API
  token) and the form parameter `CMS_PUBLISH_ID=<id>`. Jenkins answers `201` with the queue item in `Location`. As a fallback for a
  missing callback the backend polls `<queue item>/api/json`, then `<build>/api/json`. One publish of a site at a time; not with
  `DEPLOY_SCHEME=auto`.

## 4. Golden export, golden copy and fixture

`backend/tests/Fixtures/content-export.golden.json` is the output of the exporter over the sample data of
`backend/tests/Support/SampleContent.php` (guarded by `GoldenExportTest`; `pixel.png` next to it is the one media file). The frontend keeps a
**copy** of both in `frontend/contract/` so that it builds and checks on its own, and its fixture `frontend/src/lib/cms/fixture.json` is generated from
the copy (`pnpm fixture:build`).

`pnpm fixture:check` in the frontend compares:

1. the schema version of the copy with the version the frontend accepts (always);
2. the copy with the backend originals, byte for byte, **when `../backend` exists** (this monorepo with both submodules checked out);
3. the fixture with the copy.

Without `../backend` (the frontend repository on its own, for example in Jenkins) only 1 and 3 run, so a backend change that
was not copied is caught the next time someone works in the monorepo. After changing the exporter or the sample data:

```sh
cd backend && GOLDEN_UPDATE=1 php artisan test --filter=GoldenExportTest
cd ../frontend && pnpm contract:sync        # copies the golden file and pixel.png into contract/, rebuilds the fixture
```

## 5. Routes

Pages: `/` for the home page, `/<slug>/` for the others (`build.format: 'directory'`); Markdown versions at `/index.md` and `/<slug>.md`
(`noindex` pages have none). Every language besides the default one has the same under `/<code>/` (section 1, "Languages and fallback"). The backend is on a **subdomain** (default, `admin.<domain>`) or under `/admin` of the site's domain
(exception, README "Where the backend lives"). The static site and `/_cms/` media come from the web server; `/admin`, `/cms-api`,
`/forms`, `/livewire-<hash>` and `/up` from the backend.

## 6. Forms: `POST /forms/contact`

The static site has no server, so the forms of the site post to the backend (described in full in `backend/docs/forms.md`).

- A plain `<form method="post" action="{backend origin}/forms/contact">` from the site (cross-origin is fine: a form post is a navigation, no CORS
  needed; the backend lists the site in `CMS_FORMS_ALLOWED_ORIGINS` and checks `Origin`). No CSRF token, session or cookie.
- Fields: `name`, `email`, `message`, the hidden honeypot field `website` (must stay empty), `recaptcha_token` (reCAPTCHA v3, action `contact`),
  `locale` (the language of the page, so that the answer is in it) and optionally `return_to` (absolute URL on an allowed origin).
- A plain post is answered with `303` to `return_to` (default `/` of the posting site) with `?form=<code>#form-result`; with `Accept: application/json` the answer is
  `{"status": "sent"|"error", "code": "…", "message": "…"}`. Codes: `sent`, `invalid`, `origin_forbidden`, `rate_limited`, `captcha_missing`,
  `captcha_failed`, `captcha_unavailable`, `unavailable`, `failed`.
- A post without a reCAPTCHA token is rejected (`captcha_missing`, message "Enable JavaScript or contact us at …"): the page and the contact
  alternative next to the form render without JavaScript, the form itself needs it.
- The form's URL is a build argument of the frontend (`PUBLIC_FORM_ENDPOINT`, never read at runtime); the template ships no form component:
  the first project that needs one adds it.

## 7. Publisher API: backend <-> publisher

The publisher of the frontend (`frontend/publisher/`, ADR-0010 of esoul-infrastructure) builds and installs the site when the backend
publishes. Both talk only over the project network `prj-<project>`: the backend is `cms` (FastCGI, port 9000), each site's publisher is
`publisher-<site key>` (HTTP, port 8787). Nothing here is reachable from the internet.

**Backend -> publisher** (`CMS_PUBLISHER_URL`, default `http://publisher-{site}:8787`), `Authorization: Bearer <PUBLISHER_TOKEN>` on every
route except `/healthz`; a wrong or missing token answers `401`.

| Route | Body | Answer |
| --- | --- | --- |
| `POST /publishes` | `{"publishId": 42, "trigger": "manual" \| "auto", "pageIds": [1, 7]}`; `publishId` (an integer from 1 to 2147483647) is required, `trigger` and `pageIds` are optional and only logged | `202 {"publishId": 42, "state": "queued"}` once the publish is in the publisher's state file; posting a publish that is queued or running again changes nothing and answers its state; `409 {"message"}` for a finished publish (a new attempt is a new publish, so a late result of the earlier build can never overwrite it); `422 {"message"}` for an invalid body; `503 {"message"}` when the state cannot be saved |
| `GET /publishes/{id}` | | `200 {"publishId": 42, "state": "queued" \| "running" \| "success" \| "failed", "release": "r20261207204500-abc1234" \| null, "message": "…" \| null}`; `404` when the publisher does not know the publish (the backend marks it failed) |
| `POST /rollbacks` | `{"to": "r20261207204500-abc1234"}`, or no body (or no `to`) for the release that was live before the current one | `200 {"previous": "r…", "current": "r…"}` once the site serves `current`; `409 {"message"}` while a build runs or a publish waits to be built (it would replace the rollback at once); `422 {"message"}` for a release the site does not have (it keeps the last three) or an invalid body; `500 {"message"}` when the switch fails |
| `GET /release` | | `200 {"current": "r20261207204500-abc1234" \| null}`: the release the site serves (`current` of the release layout), `null` before the first one. The backend asks it after a rollback whose answer was lost, since the site's `/.well-known/release` may be behind basic auth (staging) |
| `GET /healthz` | | `200 {"status": "ok"}` |

- One build runs at a time. Publishes that arrive during a build share the next build, and each of them gets that build's result.
- The publisher keeps the state of its last 200 publishes in a file that survives restarts; a publish cut off by a restart is built
  again, not reported as failed.
- A build that takes longer than 10 minutes (`PUBLISHER_BUILD_TIMEOUT`) is killed and reported failed.
- A rollback switches `current` back to a kept release (ADR-0010, Decision 7): the files belong to the publisher, so only it (or a
  person on the server as its user) switches them; Jenkins has no rollback for a site with a publisher. The rolled back release is
  live until the next publish, which builds the current content again, or the next deploy (a new publisher container builds at start).
  Until then the publisher runs no nightly build and no comparison (incremental builds), and a restart of its container builds nothing;
  it does the same when a person rolled the site back on the server. A rollback without `to` twice in a row returns to where it started.
- The backend's admin rolls back with `to` set (an administrator's **Roll back to this release** on a build of the history), records
  each attempt in its history and, after a successful one, pauses its automatic publishing of the site until an administrator resumes
  it: an automatic publish would undo the rollback at once. When the answer to `POST /rollbacks` is lost (a timeout, a dropped
  connection), the backend reads `/.well-known/release` of the site to learn whether it switched. A rollback by hand on the server is
  not known to the backend.

**Publisher -> backend**, over FastCGI to `cms:9000` (`SCRIPT_FILENAME /var/www/public/index.php`), with no web server in between:

- The build reads `GET /cms-api/v1/export` with `Authorization: Bearer <CMS_API_TOKEN>` (section 1) through the publisher's gateway, which
  forwards only reads of `/cms-api/` and serves `/_cms/` (the media checks, and the originals of images the site optimizes with
  `astro:assets`) from the backend's public media directory, mounted read-only. A media name is its content's hash, so the gateway
  serves a file with `Cache-Control: public, max-age=31536000, immutable` and `ETag: "<name>"`, never with its mtime (the backend touches
  every file it exports): Astro's image cache keeps the encoded variants from one publish to the next.
- The result of a publish: `POST /cms-api/v1/publishes/{id}/status` (section 2), `Authorization: Bearer <CMS_CALLBACK_TOKEN>`, body
  `{"result": "SUCCESS" | "FAILURE", "release": "r…" | null, "contentHash": "sha256:…" | null, "message": "…"}`. `release` and
  `contentHash` (of the export the build used) are set on success; on failure `message` holds the reason and the end of the build log
  (at most 1500 characters of it). There is no `buildUrl`.
- The build at the publisher's start (each code deploy): `POST /cms-api/v1/publishes` with the same token and the same body plus
  `"trigger": "start"`; the backend records it as a finished publish and answers `201 {"publishId": …}`. A backend without the route
  answers `404`, and the publisher only logs it.
- Transport errors, `5xx` and `429` are retried: five attempts with pauses of 1, 4, 9 and 16 s, each attempt waiting at most 2 minutes for
  an answer. Any other answer ends the report. A report that never arrives is recovered by **Refresh status**, which asks
  `GET /publishes/{id}`.

Release ids are `r<UTC yyyymmddHHMMSS>-<first 7 hex of the commit of the publisher image>`; the live one is in `/.well-known/release` of
the site.
