// Frontend of a site WITH a CMS (archetype C-headless): one call of `astroPipeline` in publisher mode from the eSoul Jenkins
// libraries (`pipelines/vars/astroPipeline.txt`, "Mode `publisher`", ADR-0010 of esoul-infrastructure). Jenkins builds and deploys
// the CODE only: every build runs the checks of the Astro guideline on the committed fixture, with no credential, and the Playwright
// specs on that build. On the deploy branches it then builds the publisher image (`publisher/Dockerfile`, with the commit as
// GIT_COMMIT), pushes it and deploys the Komodo stack (shape `static-publisher`); the new publisher builds the content of the CMS
// at start and the stack's hook waits until that release is live. A publish in the CMS never reaches Jenkins: the publisher builds
// it in seconds (README, "Publisher").
// `esoul-guidelines check` runs by itself with the version recorded in `esoul-guidelines.lock` (stage `Guidelines check`; README, "Guidelines").
//
// Jenkins fallback: `mode: 'image'` with this same file is the old flow (the CMS with CMS_BUILD_TRIGGER=jenkins starts this job with
// CMS_PUBLISH_ID, the build reads the export with the export token, the root `Dockerfile` (FROM scratch) carries the verified dist/
// to a `static-image` stack). `releaseEnv`, `credentials` and `cms` serve only that mode; the publisher mode leaves them unused.
//
// Replace the example values. Credentials (Jenkins): `scaleway_secret_key`; the job's own Komodo key `komodo-deploy-<repository>` in
// the job's folder (Username with password: the API key and secret of a non-admin Komodo service user `jenkins-<repository>` that may
// only Execute this stack); the two Secret Text credentials of the CMS (export and callback token) only for the fallback.
@Library(['dockerHelpers', 'testing', 'deploy', 'pipelines']) _

astroPipeline(
    mode: 'publisher',
    // The publisher image of the site and the Komodo stack that runs it.
    image: 'example-project-web',
    stack: 'example-project-web',
    komodoCredentialsId: 'komodo-deploy-example-project',
    nodeImage: 'node:26',
    env: [
        // Canonical origin of the site.
        SITE_URL: 'https://example-project.example.com',
        // `true` while the site is a protected preview (noindex everywhere, no sitemap); the launch step sets it to `false`.
        PUBLIC_NOINDEX: 'true',
    ],
    // Every build checks the committed fixture, never the backend (CI accepts the fixture only when it is requested here).
    checkEnv: [CMS_SOURCE: 'fixture'],
    // Jenkins fallback (`mode: 'image'`) only: the builds that deploy read the real export of the backend with the export token.
    releaseEnv: [
        CMS_SOURCE: 'api',
        CMS_API_URL: 'https://admin.example-project.example.com/cms-api/v1',
    ],
    credentials: [[id: 'example-project-cms-export-token', variable: 'CMS_API_TOKEN']],
    deployBranches: ['main'],
    checks: [
        test: true,
        // Playwright specs against the verified dist/ (desktop 1440 px and mobile 390 px). The image has to be the one whose Playwright
        // version equals `@playwright/test` in package.json (the browser builds must match): change both together.
        // The Playwright image has Node but no pnpm (Node 26 ships without corepack): the pnpm of `packageManager` in package.json is
        // installed into a writable prefix first.
        smoke: [
            enabled: true,
            image: 'mcr.microsoft.com/playwright:v1.65.1-noble',
            command: 'npm install --global --prefix /tmp/pnpm-cli pnpm@12.21.0 && /tmp/pnpm-cli/bin/pnpm test:e2e',
        ],
    ],
    extraChecks: [
        // The golden export and the committed fixture agree (no backend needed).
        [name: 'Contract', command: 'pnpm run fixture:check'],
    ],
    // Jenkins fallback only: the result of a publish goes back to the backend.
    cms: [
        callbackUrl: 'https://admin.example-project.example.com/cms-api/v1/publishes/{publishId}/status',
        credentialsId: 'example-project-cms-callback-token',
        contentHash: [file: 'node_modules/.astro/cms/source.json', path: 'export.contentHash'],
    ],

    // Addons add options of the pipeline here (a slot of the template; keep this line).
    // @esoul-slot pipeline-options
)
