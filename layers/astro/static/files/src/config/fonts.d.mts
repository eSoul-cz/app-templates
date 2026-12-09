/** The faces of a local font family, as `fontProviders.local()` takes them. */
export interface FontVariant {
    weight: string;
    style: 'normal' | 'italic' | 'oblique';
    src: [string, ...string[]];
    /** Optional: the code points the file covers. */
    unicodeRange?: [string, ...string[]];
}

export interface SiteFont {
    name: string;
    cssVariable: string;
    fallbacks: string[];
    options: { variants: [FontVariant, ...FontVariant[]] };
}

export declare const fonts: SiteFont[];
