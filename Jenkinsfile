@Library(['testing', 'dockerHelpers', 'pipelines', 'deploy']) _

// What is published to eSoul-cz/template-<variant> from `main`, and how it is checked, is declared by the variants themselves: the `ci` key
// of `variants/<name>.json` (`kind` and what it needs; see the README, "Publishing flow"). The checks are the shared step
// `templateVariantChecks` of the Jenkins libraries, which the CI of an external addon runs on the variants it declares as well.

// The builder only: composer validation, PHPStan, code style, audit and tests, and `build --all` on every pull request.
// A fixed --commit keeps that build independent of git inside the test container.
// These checks may run on the Quick node (label quick, reserved for the quick jobs of the infrastructure repositories)
// or on a general one, whichever has a free executor, and have to end within the 15 minutes that node allows.
// Publishing below asks for a node of its own and keeps its own, longer time limit.
phpPackagePipeline(
    additionalTests: [[name: 'Build all variants', command: 'php bin/templates build --all --commit=0000000']],
    matrix: [
        [name: 'PHP 8.4', image: 'php:8.4', update: ''],
        [name: 'PHP 8.6', image: 'php:8.6', update: ''],
    ],
    nodeLabel: 'quick',
    nodeLabelFallback: 'general',
)

// Publishing runs only for `main` (never for a change request) and only after the builder checks above passed.
if (env.CHANGE_ID == null && env.BRANCH_NAME == 'main') {
    publishVariants()
}

/**
 * Checks every variant that has a `ci` key (`bin/templates variants --json`) and then every in-repository addon on each such variant it declares (`Check <variant> + <addon>`),
 * then syncs each variant into `main` of its repository (`bin/templates publish`). Nothing is published unless every check passed.
 * Publishing uses the Jenkins GitHub App credential `github-app-esoul`
 * (the one Composer uses): as username with password its password is an installation token, which must be allowed to push to
 * the template-* repositories (the App is installed there with Contents: write, and the credential's repository access is not
 * limited to this job's repository).
 */
def publishVariants() {
    def registry = 'rg.fr-par.scw.cloud/testing-images'
    def phpImage = "${registry}/php:8.5"
    def nodeImage = "${registry}/node:26"
    def checks = 'build/checks'

    // The checks of a variant (`templateVariantChecks`) run in these images, as the variants' own pipelines use them (`laravelPipeline`,
    // `lsrPipeline`, `astroPipeline`): the names inside the registry.
    Map checkImages = [testRegistry: registry, phpImage: 'php:8.5', nodeImage: 'node:26']

    // Variant name -> its checks, filled in `Publish: prepare` (a variant without a `ci` key is neither checked nor published).
    Map<String, Map> publishable = [:]

    // On a general node only, never on Quick. The publish runs 18 full variant checks and takes 25 to 30 minutes, past
    // the 15 minutes Quick is meant for. A general node sets CI_RESOURCE_LOCK_LABEL, so the test containers take the
    // linux-ci-slot lock and do not run alongside the long test runs of other repositories. Quick takes no lock: main
    // #83 and #84 ran there next to such builds and failed on process timeouts while the host waited on memory 68-88%
    // of the time (ledger T-261208-s4tz). The builder checks above stay on `quick || general`.
    node('general') {
        try {
            timeout(time: 90, unit: 'MINUTES') {
                String sourceCommit

                stage('Publish: checkout') {
                    // Large LFS assets are not needed by the build.
                    withEnv(['GIT_LFS_SKIP_SMUDGE=1']) {
                        sourceCommit = checkout(scm).GIT_COMMIT
                    }
                }

                stage('Publish: prepare') {
                    withCredentials([string(credentialsId: 'scaleway_secret_key', variable: 'SECRET')]) {
                        dockerRegistryLogin(registryUrl: registry, password: env.SECRET)
                    }
                    sh "docker pull ${phpImage} || true\ndocker pull ${nodeImage} || true"
                    composerInstall(image: phpImage)

                    // The variants that are checked and published, from the `ci` key of variants/<name>.json: `kind` and what it needs,
                    // as `templateVariantChecks` takes them.
                    String variantListing = runCommandInTest(image: phpImage, command: 'php bin/templates variants --json', returnStdout: true)
                    for (def entry : readJSON(text: variantListing)) {
                        // `[:] + entry` copies the parsed object into a plain map; `new LinkedHashMap(...)` is rejected by the script sandbox.
                        publishable[entry.name.toString()] = [:] + entry
                    }
                }

                // Variants are built into `build/checks` and checked there: the checks install dependencies into the
                // directory, so `publish` builds a pristine copy of its own.
                for (String name : publishable.keySet()) {
                    Map variant = publishable[name]
                    stage("Check ${name}") {
                        runCommandInTest(image: phpImage, command: "php bin/templates build ${name} --out=${checks} --commit=${sourceCommit}".toString())
                        templateVariantChecks(variant + checkImages + [directory: "${checks}/${name}".toString()])
                    }
                }

                // The publisher of the `astro-cms` set end to end (e2e/astro-cms-publish/run.sh): its image from the built
                // `astro-cms-frontend`, a CMS behind PHP-FPM, the server's release script (a resource of the `deploy` library)
                // and NGINX, once with full builds and once with incremental builds compared with forced ones. A failure blocks
                // `Publish variants` like a failing variant check.
                stage('E2E astro-cms publish') {
                    runCommandInTest(image: phpImage, command: "php bin/templates build astro-cms-frontend --out=build/e2e --commit=${sourceCommit}".toString())
                    writeFile(file: 'build/e2e/static-site-release.sh', text: libraryResource('esoul/static-site-release.sh'))
                    sh 'STATIC_SITE_RELEASE="$WORKSPACE/build/e2e/static-site-release.sh" bash e2e/astro-cms-publish/run.sh build/e2e/astro-cms-frontend'
                    sh 'E2E_INCREMENTAL=1 STATIC_SITE_RELEASE="$WORKSPACE/build/e2e/static-site-release.sh" bash e2e/astro-cms-publish/run.sh build/e2e/astro-cms-frontend'
                }

                // Each addon of this repository alone (combinations are not checked) on every variant it declares that is published
                // (ADR-0005, Decision 8): the variant is built with the addon (`build --addon`) and gets the checks of its `kind`. A failure
                // here blocks `Publish variants` exactly like a failing variant does. `bin/templates addons --json` lists the addons and
                // their variants, so a new addon needs no change to this file. The `ci` of an addon (`extraPrepareCommands`: the
                // compiles it adds to the project's Jenkinsfile) goes to the checks of each of its variants, after the compiles of the
                // addons the variant carries itself. A variant that always carries the addon (`carriedBy`, the `addons` key of
                // variants/<name>.json) is checked with it in `Check <variant>` and gets no stage here. An addon that is a default of
                // a variant (`defaultFor`) is part of `Check <variant>` already, so it gets no stage of its own there, unless it has such commands.
                // The styling-neutral base of a variant that has default addons (`defaultFor`, ADR-0009) is checked as well
                // (`Check <variant> without default addons`: `build --no-default-addons`, the checks of its `kind`, for the Astro
                // variants `pnpm verify` included), so the base layers stay buildable and verifiable without a styling addon.
                List<String> neutralChecks = []
                List<Map> addonChecks = []
                stage('Addons: list') {
                    String listing = runCommandInTest(image: phpImage, command: 'php bin/templates addons --json', returnStdout: true)
                    for (def addon : readJSON(text: listing)) {
                        for (def defaultFor : addon.defaultFor) {
                            String defaultName = defaultFor.toString()
                            if (publishable.containsKey(defaultName) && !neutralChecks.contains(defaultName)) {
                                neutralChecks << defaultName
                            }
                        }
                        List carriedBy = addon.carriedBy == null ? [] : addon.carriedBy.collect { it.toString() }
                        for (def declared : addon.variants) {
                            String name = declared.toString()
                            if (publishable.containsKey(name) && !carriedBy.contains(name)) {
                                List carried = publishable[name].extraPrepareCommands == null ? [] : publishable[name].extraPrepareCommands.collect { it.toString() }
                                List prepare = (carried + (addon.ci == null ? [] : addon.ci.extraPrepareCommands.collect { it.toString() })).unique()
                                boolean builtByDefault = addon.defaultFor.collect { it.toString() }.contains(name)
                                if (builtByDefault && !(addon.ci != null && addon.ci.extraPrepareCommands)) {
                                    continue
                                }
                                addonChecks << [addon: addon.name.toString(), variant: name, checks: prepare ? [extraPrepareCommands: prepare] : [:]]
                            }
                        }
                    }
                }
                for (Map addonCheck : addonChecks) {
                    String name = addonCheck.variant
                    String addon = addonCheck.addon
                    Map variant = publishable[name]
                    stage("Check ${name} + ${addon}") {
                        runCommandInTest(image: phpImage, command: "php bin/templates build ${name} --addon=${addon} --out=${checks} --commit=${sourceCommit}".toString())
                        templateVariantChecks(variant + checkImages + addonCheck.checks + [directory: "${checks}/${name}".toString()])
                    }
                }

                for (String name : neutralChecks) {
                    Map variant = publishable[name]
                    stage("Check ${name} without default addons") {
                        runCommandInTest(image: phpImage, command: "php bin/templates build ${name} --no-default-addons --out=${checks} --commit=${sourceCommit}".toString())
                        templateVariantChecks(variant + checkImages + [directory: "${checks}/${name}".toString()])
                    }
                }

                stage('Publish variants') {
                    // A GitHub App credential yields an installation token as the password. It is passed to the container by
                    // name (its value is not part of the logged options); the user name (the App id) is not needed.
                    withCredentials([usernamePassword(
                        credentialsId: 'github-app-esoul',
                        usernameVariable: 'GITHUB_APP_ID',
                        passwordVariable: 'TEMPLATES_PUBLISH_TOKEN',
                    )]) {
                        for (String name : publishable.keySet()) {
                            runCommandInTest(
                                image: phpImage,
                                options: '-e TEMPLATES_PUBLISH_TOKEN',
                                command: "php bin/templates publish ${name} --commit=${sourceCommit}".toString(),
                            )
                        }
                    }
                }
            }
        } finally {
            sh 'sudo /usr/local/sbin/jenkins-fix-workspace "$WORKSPACE" || true'
            cleanWs()
        }
    }
}
