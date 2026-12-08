import { readFile, stat } from 'node:fs/promises';
import { relative } from 'node:path';

/**
 * `export {default as AppButton} from './AppButton/AppButton.astro';` -> `{AppButton: {from: './AppButton/AppButton.astro', imported: 'default'}}`.
 * Only named value re-exports are read (`export {…} from`, no `type` names); the barrel has no other form.
 */
export function parseBarrel(source) {
    const exports = new Map();
    for (const [, names, from] of source.matchAll(/^export\s*\{([^}]*)\}\s*from\s*['"]([^'"]+)['"]/gm)) {
        for (const name of names.split(',')) {
            if (/^\s*type\s/.test(name)) continue;
            const [imported, exported = imported] = name.trim().split(/\s+as\s+/);
            if (imported) exports.set(exported, { from, imported });
        }
    }
    return exports;
}

/**
 * Rewrites `import {A, B} from <barrel>` into one import per component file. The names the barrel does not export stay in the original import.
 * `declarations` are the ImportDeclaration nodes of `code` (ESTree), `target(from)` gives the specifier of a barrel file for the importing module.
 */
export function rewriteBarrelImports(code, declarations, exports, target) {
    let result = code;
    for (const declaration of [...declarations].sort((a, b) => b.start - a.start)) {
        const specifiers = declaration.specifiers;
        if (specifiers.length === 0 || !specifiers.every((specifier) => specifier.type === 'ImportSpecifier')) continue;
        const own = [];
        const rest = [];
        for (const specifier of specifiers) {
            const name = specifier.imported.name ?? specifier.imported.value;
            const entry = exports.get(name);
            (entry ? own : rest).push([specifier, entry]);
        }
        if (own.length === 0) continue;
        const local = (specifier) => specifier.local.name;
        const lines = own.map(
            ([specifier, entry]) => `import {${entry.imported} as ${local(specifier)}} from ${JSON.stringify(target(entry.from))};`,
        );
        if (rest.length > 0) {
            const names = rest.map(([specifier]) => code.slice(specifier.start, specifier.end));
            lines.push(`import {${names.join(', ')}} from ${code.slice(declaration.source.start, declaration.source.end)};`);
        }
        // The replacement keeps the line count, so the lines of the rest of the module do not move.
        const newlines = '\n'.repeat(code.slice(declaration.start, declaration.end).split('\n').length - 1);
        result = result.slice(0, declaration.start) + lines.join(' ') + newlines + result.slice(declaration.end);
    }
    return result;
}

/**
 * Pages import UI from the barrel (`@/components/ui`), but Astro hangs the CSS and the scripts of a page on every module the page reaches through
 * its imports, and the barrel reaches all of them: every page would load the CSS of the whole design system. This plugin rewrites the imports of
 * the barrel in the compiled modules into imports of the component files, so a page reaches only the components it names. The source keeps the barrel.
 */
function barrelPlugin({ barrel = 'src/components/ui/index.ts' } = {}) {
    let root;
    let barrelId;
    let cached;

    async function barrelExports() {
        const modified = (await stat(barrelId)).mtimeMs;
        if (cached?.modified !== modified) cached = { modified, exports: parseBarrel(await readFile(barrelId, 'utf8')) };
        return cached.exports;
    }

    return {
        name: 'design-system:barrel',
        enforce: 'post',
        configResolved(config) {
            root = config.root;
            barrelId = new URL(barrel, `file://${root}/`).pathname;
        },
        async transform(code, id) {
            const path = id.split('?')[0];
            // The barrel is `…/ui` or `…/ui/index`; the cheap test spares the parse of every module.
            if (id.includes('/node_modules/') || path === barrelId || !/\/ui(\/index(\.ts)?)?['"]/.test(code)) return null;
            const declarations = this.parse(code).body.filter((node) => node.type === 'ImportDeclaration');
            const candidates = [];
            for (const declaration of declarations) {
                const resolved = await this.resolve(declaration.source.value, id, { skipSelf: true });
                if (resolved?.id.split('?')[0] === barrelId) candidates.push(declaration);
            }
            if (candidates.length === 0) return null;
            const barrelDir = barrelId.slice(0, barrelId.lastIndexOf('/') + 1);
            const rewritten = rewriteBarrelImports(code, candidates, await barrelExports(), (from) => {
                // A root-relative specifier resolves the same way in the build and in the dev server.
                const file = new URL(from, `file://${barrelDir}`).pathname;
                return `/${relative(root, file)}`;
            });
            return rewritten === code ? null : { code: rewritten, map: null };
        },
    };
}

/** The first `@layer a, b, c;` statement of the file: the one order of the layers. */
export function parseLayerOrder(source) {
    return source.match(/^@layer\s+[^{;]+;/m)?.[0];
}

/** Puts the layer order in front of CSS that opens layers without stating it. */
export function withLayerOrder(css, statement) {
    return css.includes(statement) || !/@layer\s[^{;]*\{/.test(css) ? css : `${statement}\n${css}`;
}

/**
 * The layers of the design system are ordered by one statement (`@layer reset, tokens, …;`, in `src/styles/design-system/layers.css`), and the
 * order of the first one the browser meets wins. Astro puts the CSS of a page in the page in any sequence, so every piece of CSS that opens a
 * layer must carry the statement, or a component's `@layer components { … }` met before the global CSS would rank below the reset and the base.
 * The CSS files of the components state it themselves; this plugin adds it to the `<style>` of the Astro components and to any other CSS that lacks it.
 */
function layerOrderPlugin({ layers = 'src/styles/design-system/layers.css' } = {}) {
    let layersId;
    let cached;

    async function statement() {
        const modified = (await stat(layersId)).mtimeMs;
        if (cached?.modified !== modified) cached = { modified, statement: parseLayerOrder(await readFile(layersId, 'utf8')) };
        return cached.statement;
    }

    return {
        name: 'design-system:layer-order',
        enforce: 'pre',
        configResolved(config) {
            layersId = new URL(layers, `file://${config.root}/`).pathname;
        },
        async transform(code, id) {
            const path = id.split('?')[0];
            if (id.includes('/node_modules/') || path === layersId || !(/\.css$/.test(path) || /[?&]type=style/.test(id))) return null;
            const order = await statement();
            const result = order && withLayerOrder(code, order);
            return result && result !== code ? { code: result, map: null } : null;
        },
    };
}

/** The Vite plugins of the Astro design system: add the result of this call to `vite.plugins` in astro.config.mjs. */
export function designSystem(options = {}) {
    return [barrelPlugin(options), layerOrderPlugin(options)];
}
