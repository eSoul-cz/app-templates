import { ESLint, type Linter } from 'eslint';
import astro from 'eslint-plugin-astro';
import { describe, expect, it } from 'vitest';

import designSystem from './eslint-config.mjs';

async function rules(filePath: string, code: string): Promise<string[]> {
    const config: Linter.Config[] = [...astro.configs.recommended, ...designSystem];
    const eslint = new ESLint({ overrideConfigFile: true, overrideConfig: config });
    const [result] = await eslint.lintText(code, { filePath });
    return (result?.messages ?? []).map((message) => message.ruleId ?? `fatal: ${message.message}`);
}

describe('eslint rules of the design system in .astro files', () => {
    it('bans <style>, a style attribute and the engine in a page, and allows <style> in a component of the design system', async () => {
        const page = '---\nimport { DropdownMenuRoot } from \'reka-ui\';\n---\n<p style="color: red">x</p>\n<style>p { color: red }</style>\n';
        expect((await rules('src/pages/index.astro', page)).sort()).toEqual([
            'design-system/no-engine-imports',
            'design-system/no-inline-style',
            'design-system/no-style-block',
        ]);
        const component = '---\n---\n<p>x</p>\n<style>@layer components { p { margin: 0 } }</style>\n';
        expect(await rules('src/components/ui/AppTeaser/AppTeaser.astro', component)).toEqual([]);
    });

    it('lets a page import the entry point only', async () => {
        const deep = "---\nimport AppCard from '../components/ui/AppCard/AppCard.astro';\n---\n<AppCard />\n";
        expect(await rules('src/pages/index.astro', deep)).toEqual(['design-system/no-deep-imports']);
        const entry = "---\nimport { AppCard } from '../components/ui';\n---\n<AppCard />\n";
        expect(await rules('src/pages/index.astro', entry)).toEqual([]);
    });
});
