
## Headless CMS

This application is the backend of a static Astro site: editors maintain pages and site settings in the admin (`/admin`), the Publish page starts the
Jenkins job of the frontend, and the frontend build reads the content from `GET /cms-api/v1/export`. The contract (versioned, guarded by
`tests/Fixtures/content-export.golden.json`) is `docs/contract.md` of the `astro-cms` monorepo; the form endpoint is `docs/forms.md`.

| Path | What |
|---|---|
| `/admin` | Filament admin: pages, pending changes, site settings, Publish, form submissions |
| `/cms-api/v1/export`, `/cms-api/v1/publishes/{id}/status` | Content export and the Jenkins callback (IP allowlist and bearer tokens, `CMS_*` in `.env.example`) |
| `/forms/contact` | The contact form of the site (`docs/forms.md`) |
| `/_cms/`, `/cms-media/` | Public media and admin uploads, served by NGINX from `storage/app/cms-public` and `storage/app/cms-media` |

- **Contract change:** the exporter and the golden test change here, the Zod schema, the golden copy (`pnpm contract:sync`) and the fixture in the frontend,
  and `docs/contract.md`: one pull request in each repository, linked to each other. After changing the exporter or `tests/Support/SampleContent.php`:
  `GOLDEN_UPDATE=1 php artisan test --filter=GoldenExportTest`.
- **Block catalogue:** `App\Domain\Cms\Blocks\BlockCatalogue::standard()` is the one list of block types (`heading`, `text`, `image`), their fields, which are required and
  their maximum lengths (every text field has one; a `text` body is at most 20000 characters, an `image` is a file directly in `images/` of the media disk). The Builder of the
  page form (`PageBlocks`) is generated from it, `BlockValidator` checks every write against it (an unknown block type or field, or an invalid value, is refused and nothing is
  stored), and `describe()` and `blocksJsonSchema()` give the types and the JSON schema of the blocks to anything that writes through the commands, such as the tools of a
  connector. A project adds a component of its own there, and in the exporter and the frontend of the content contract.
- **Page revisions:** `pages` is written only by `PageWriter`, through `SavePageCommand` (the admin forms, the system), `ApprovePageRevisionCommand` and
  `RestorePageRevisionCommand`. Every write checks the content (`PageContent`: maximum lengths, the slug, the blocks) and records a `page_revisions` snapshot (title, slug,
  description, noindex, og_image, blocks, is_published) with its author, `source` (`admin`, `assistant`, `system`) and, for an assistant, its name: the history reads
  "Jana Nováková via Claude". The **History** tab of a page lists them and restores one in one step (`RestorePageRevisionCommand`, itself a new revision; it also brings a
  deleted page back). A save that changes nothing records no revision. Pages are soft deleted, so the history of a deleted page stays (the Trashed filter of the page list
  shows it).
- **Drafts and pending revisions (for an assistant or another client that must not publish):** `CreateDraftPageCommand` creates a page with `is_published` set to false by the
  command itself (never the home page, never `noindex`); `ProposePageRevisionCommand` stores a change of an existing page as a **pending revision** (`page_revisions.status`
  `pending`, one per page; only title, slug (not of a published page or the home page), description and blocks), which is never written to `pages` and never read by the
  export. **Pending changes** in the admin menu lists them with a diff and Accept (`ApprovePageRevisionCommand`: the pending row becomes the history entry, still attributed to
  "user via assistant") or Reject (`RejectPageRevisionCommand`); accepting names the content hash that was shown (`PendingRevision::$contentHash`), so a proposal replaced since is refused; the History tab offers the same. `RestorePageRevisionCommand` with the source `assistant` is a proposal too.
  `SavePageCommand` refuses the source `assistant`. Reads for tools: `ListPagesQuery`, `GetPageQuery`, `ListPageRevisionsQuery`, `GetPageRevisionQuery`, `ListBlockTypesQuery`,
  `GetPendingRevisionsQuery`. The template has no assistant of its own: the AI connector addon calls these.
- **Publish page:** it lists the changes accepted since the last successful publish with their source (`GetChangesSincePublishQuery`) and, apart, the pending changes. Pending
  revisions and draft pages are not unpublished changes (no Publish badge): only what the export would show differently counts, and a person publishing a draft page is such a change.
- **Where this backend lives:** on a subdomain of the site (default) or, as a documented exception, under `/admin` of the site's domain (`CMS_ADMIN_PATH_MODE=true`,
  `SESSION_PATH=/admin`); see `.env.example` and the README of the `astro-cms` monorepo.
- **Persistent paths** (bind mounts of the stack): `storage/app/cms-public`, `storage/app/cms-media`, `storage/app/private/forms-last-resort`. The build agent has to be in
  `CMS_API_ALLOWED_IPS`.
- A static site without a CMS that only needs forms starts from this template too and ignores the pages.
