const copy = createCatalog({ locale });
installCatalog(app, copy);
followBackendLocale(copy, initialLocale);
