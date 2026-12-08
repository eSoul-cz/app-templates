import type { Plugin } from 'vite';

export interface BarrelExport {
    from: string;
    imported: string;
}

/** The ImportDeclaration nodes of ESTree the rewrite reads. */
export interface ImportDeclarationNode {
    start: number;
    end: number;
    source: { start: number; end: number };
    specifiers: {
        type: string;
        start: number;
        end: number;
        local: { name: string };
        imported?: { name?: string; value?: string };
    }[];
}

export function parseBarrel(source: string): Map<string, BarrelExport>;
export function rewriteBarrelImports(
    code: string,
    declarations: readonly ImportDeclarationNode[],
    exports: Map<string, BarrelExport>,
    target: (from: string) => string,
): string;
export function parseLayerOrder(source: string): string | undefined;
export function withLayerOrder(css: string, statement: string): string;
export function designSystem(options?: { barrel?: string; layers?: string }): Plugin[];
