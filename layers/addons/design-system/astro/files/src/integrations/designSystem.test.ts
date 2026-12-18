import { mkdir, mkdtemp, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { parseAst } from 'vite';
import { afterAll, beforeAll, describe, expect, it } from 'vitest';

import { designSystem, parseBarrel, parseLayerOrder, rewriteBarrelImports, withLayerOrder, type ImportDeclarationNode } from './designSystem.mjs';

const exports = parseBarrel(`
export {default as AppButton} from './AppButton/AppButton.astro';
export {default as AppCard} from "./AppCard/AppCard.astro";
export {buttonIcons as icons, type ButtonIcon} from './AppButton/buttonIcons';
`);

function rewrite(code: string): string {
    const declarations = parseAst(code).body.filter((node) => node.type === 'ImportDeclaration');
    return rewriteBarrelImports(code, declarations as ImportDeclarationNode[], exports, (from) => from.replace('./', '/src/components/ui/'));
}

describe('barrel import rewrite', () => {
    it('reads the named value re-exports of the barrel, not the types', () => {
        expect([...exports]).toEqual([
            ['AppButton', { from: './AppButton/AppButton.astro', imported: 'default' }],
            ['AppCard', { from: './AppCard/AppCard.astro', imported: 'default' }],
            ['icons', { from: './AppButton/buttonIcons', imported: 'buttonIcons' }],
        ]);
    });

    it('turns each named import into an import of its component file, keeping the local names', () => {
        expect(rewrite(`import {AppButton, AppCard as Card} from '@/components/ui';\nrender(AppButton, Card);`)).toBe(
            `import {default as AppButton} from "/src/components/ui/AppButton/AppButton.astro"; import {default as Card} from "/src/components/ui/AppCard/AppCard.astro";\nrender(AppButton, Card);`,
        );
    });

    it('leaves the names the barrel does not export in the original import', () => {
        expect(rewrite(`import {AppCard, Unknown} from '@/components/ui';`)).toBe(
            `import {default as AppCard} from "/src/components/ui/AppCard/AppCard.astro"; import {Unknown} from '@/components/ui';`,
        );
    });

    it('keeps the line count of a multi-line import, and leaves default and namespace imports alone', () => {
        const multiline = `import {\n    AppButton,\n    AppCard,\n} from '@/components/ui';\nrender();`;
        expect(rewrite(multiline).split('\n')).toHaveLength(multiline.split('\n').length);
        for (const code of [`import ui from '@/components/ui';`, `import * as ui from '@/components/ui';`, `import '@/components/ui';`]) {
            expect(rewrite(code)).toBe(code);
        }
    });
});

describe('layer order', () => {
    const order = parseLayerOrder(
        '/* the order */\n@layer reset, tokens, base, layout, components, utilities;\n@import "./reset.css" layer(reset);',
    )!;

    it('reads the statement of the layers file', () => {
        expect(order).toBe('@layer reset, tokens, base, layout, components, utilities;');
    });

    it('puts the statement in front of CSS that opens a layer without stating the order', () => {
        const css = '@layer components {\n    .app-card { color: red }\n}\n';
        expect(withLayerOrder(css, order)).toBe(`${order}\n${css}`);
    });

    it('leaves CSS that states the order or opens no layer alone', () => {
        const stated = `${order}\n@layer components { .a { color: red } }`;
        expect(withLayerOrder(stated, order)).toBe(stated);
        expect(withLayerOrder('.a { color: red }', order)).toBe('.a { color: red }');
    });
});

/** The two hooks the plugins have, called the way Vite calls them. */
interface PluginHooks {
    configResolved(config: { root: string }): void;
    transform(this: unknown, code: string, id: string): Promise<{ code: string } | null>;
}

describe('a project in a folder with diacritics and spaces', () => {
    let root: string;

    beforeAll(async () => {
        root = await mkdtemp(join(tmpdir(), 'Práce s mezerou-'));
        await mkdir(join(root, 'src/components/ui'), { recursive: true });
        await mkdir(join(root, 'src/styles/design-system'), { recursive: true });
        await writeFile(join(root, 'src/components/ui/index.ts'), "export {default as AppButton} from './AppButton/AppButton.astro';\n");
        await writeFile(join(root, 'src/styles/design-system/layers.css'), '@layer reset, components;\n');
    });

    afterAll(() => rm(root, { recursive: true, force: true }));

    it('finds the barrel and rewrites its imports', async () => {
        const [barrel] = designSystem() as unknown as PluginHooks[];
        barrel.configResolved({ root });
        const context = { parse: (code: string) => parseAst(code), resolve: async () => ({ id: join(root, 'src/components/ui/index.ts') }) };
        const result = await barrel.transform.call(context, `import {AppButton} from '@/components/ui';`, join(root, 'src/pages/index.astro'));
        expect(result?.code).toBe(`import {default as AppButton} from "/src/components/ui/AppButton/AppButton.astro";`);
    });

    it('reads the layers file', async () => {
        const [, layerOrder] = designSystem() as unknown as PluginHooks[];
        layerOrder.configResolved({ root });
        const result = await layerOrder.transform.call({}, '@layer components { .a { color: red } }', join(root, 'src/pages/page.css'));
        expect(result?.code).toBe('@layer reset, components;\n@layer components { .a { color: red } }');
    });
});
