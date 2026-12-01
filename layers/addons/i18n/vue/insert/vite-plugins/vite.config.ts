// Validates the generated catalog (resources/js/i18n/generated) and, in a build, replaces literal-key calls of the copy facade. Runtime mode in development.
textCatalog({
    mode: mode === 'development' ? 'runtime' : 'compiled',
    sourceDirectory: 'resources/text-catalog',
    languageDirectory: 'lang/gettext',
    frontendDirectory: 'resources/js/i18n/generated',
    facade: 'resources/js/i18n/copy.ts',
    compiledFacade: 'resources/js/i18n/copy.compiled.ts',
    domain: 'catalog',
    sourceLocale: locales.source,
    locales: locales.locales,
    compile(root) {
        // The PHP stage of the production image has compiled the catalog already; the plugin still validates the generated files.
        if (phpArtifactsArePreGenerated) {
            return;
        }

        execFileSync('php', ['artisan', 'texts:cache:compile'], { cwd: root, stdio: 'inherit' });
    },
}),
