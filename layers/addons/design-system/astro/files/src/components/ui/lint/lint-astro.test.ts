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
    it('reports a <style> element outside the design system as a warning, not an error', async () => {
        const config: Linter.Config[] = [...astro.configs.recommended, ...designSystem];
        const eslint = new ESLint({ overrideConfigFile: true, overrideConfig: config });
        const [result] = await eslint.lintText('---\n---\n<p>x</p>\n<style>p { color: red }</style>\n', { filePath: 'src/pages/index.astro' });
        expect(result?.messages.map((message) => [message.ruleId, message.severity])).toEqual([['design-system/no-style-block', 1]]);
        expect(result?.errorCount).toBe(0);
    });

    it('reports a <style> element in a component of the design system as an error', async () => {
        const config: Linter.Config[] = [...astro.configs.recommended, ...designSystem];
        const eslint = new ESLint({ overrideConfigFile: true, overrideConfig: config });
        const [result] = await eslint.lintText('---\n---\n<p>x</p>\n<style>@layer components { p { margin: 0 } }</style>\n', {
            filePath: 'src/components/ui/AppTeaser/AppTeaser.astro',
        });
        expect(result?.messages.map((message) => [message.ruleId, message.severity])).toEqual([['design-system/no-style-block', 2]]);
        expect(result?.errorCount).toBe(1);
    });

    it('bans a style attribute and the engine and warns about <style> in a page, and allows a component of the design system without a <style>', async () => {
        const page = '---\nimport { DropdownMenuRoot } from \'reka-ui\';\n---\n<p style="color: red">x</p>\n<style>p { color: red }</style>\n';
        expect((await rules('src/pages/index.astro', page)).sort()).toEqual([
            'design-system/no-engine-imports',
            'design-system/no-inline-style',
            'design-system/no-style-block',
        ]);
        const component = "---\nimport './AppTeaser.css';\n---\n<p>x</p>\n";
        expect(await rules('src/components/ui/AppTeaser/AppTeaser.astro', component)).toEqual([]);
    });

    it('lets a component of the design system set custom properties in a style attribute, and nothing else', async () => {
        const inside = 'src/components/ui/AppMarquee/AppMarquee.astro';
        const markup = (attribute: string) => `---\n---\n<p ${attribute}>x</p>\n`;
        for (const attribute of [
            'style="--marquee-duration: 225s"',
            'style="--x: 1; --y: 2"',
            "style={{ '--marquee-duration': duration }}",
            'style={`--marquee-duration: ${n}s`}',
            'style={`--a: ${x}; --b: 1`}',
        ]) {
            expect(await rules(inside, markup(attribute))).toEqual([]);
            expect(await rules('src/pages/index.astro', markup(attribute))).toEqual(['design-system/no-inline-style']);
        }
        for (const attribute of [
            'style="color: red"',
            'style="--x: 1; color: red"',
            "style={{ color: 'red' }}",
            "style={{ '--x': 1, color: 'red' }}",
            'style={`color: ${x}`}',
            'style={`--a: 1; color: ${x}`}',
            'style={`${name}: 1`}',
            'style={`--${name}: 1`}',
            'style={`--a: 1;${rest}`}',
            'style={styles}',
        ]) {
            expect(await rules(inside, markup(attribute))).toEqual(['design-system/no-inline-style']);
        }
    });

    it('lets a page import the entry point only', async () => {
        const deep = "---\nimport AppCard from '../components/ui/AppCard/AppCard.astro';\n---\n<AppCard />\n";
        expect(await rules('src/pages/index.astro', deep)).toEqual(['design-system/no-deep-imports']);
        const entry = "---\nimport { AppCard } from '../components/ui';\n---\n<AppCard />\n";
        expect(await rules('src/pages/index.astro', entry)).toEqual([]);
    });
});
