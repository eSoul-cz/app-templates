import type { Database } from '../Database.ts';
import type { Settings } from '../Settings.ts';
import type { Admin } from '../Sessions.ts';
import { checkAuthorizeRequest, issueAuthorizationCode, type AuthorizeCheck } from './OAuth.ts';
import type { Scope } from './scopes.ts';

/** The consent page: its texts (Czech and English), the language choice and what an approval or a refusal does. */
export type Language = 'cs' | 'en';

export const consentTexts = {
    cs: {
        title: 'Připojení asistenta',
        heading: (client: string, app: string) => `${client} se chce připojit k aplikaci ${app}`,
        signedInAs: (email: string) => `Jste přihlášen(a) jako ${email}.`,
        lead: (app: string) =>
            `Pokud přístup potvrdíte, bude asistent v aplikaci ${app} pracovat jako vy: uvidí to, co vidíte v administraci vy, a smí jen to, co smíte vy.`,
        canHeading: 'Asistent bude moci',
        cannotHeading: 'Asistent nebude moci',
        scopes: {
            'content:read': 'Číst: vypsat a přečíst to, co vidíte v administraci (přesměrování starých adres).',
            'content:write': 'Navrhovat změny: asistent změnu jen navrhne, na živém webu se projeví až poté, co ji v administraci sami použijete.',
        } satisfies Record<Scope, string>,
        cannot: [
            'Změnit živý web: každou změnu musíte schválit vy.',
            'Mazat data, měnit nastavení, uživatele ani přihlášení.',
            'Měnit kód, šablony ani nasazení aplikace.',
        ],
        dataNotice:
            'Co asistent přečte, odchází k poskytovateli AI, se kterým ho používáte (například Anthropic nebo OpenAI), a řídí se vašimi podmínkami u něj.',
        revokeNotice: 'Asistenta můžete kdykoli odpojit v administraci v sekci „Připojení asistenti“. Každá akce asistenta se zaznamenává.',
        returnsTo: (host: string) => `Po vašem rozhodnutí budete přesměrováni na ${host}.`,
        approve: 'Povolit',
        cancel: 'Zrušit',
        continue: 'Pokračovat',
        redirecting: 'Přesměrování zpět k asistentovi…',
        errorTitle: 'Připojení se nepodařilo',
        errors: {
            unknown_client: 'Neznámý asistent. Zkuste ho připojit znovu.',
            bad_redirect_uri: 'Adresa, kam se má vrátit odpověď, není pro tohoto asistenta zaregistrovaná.',
            expired: 'Žádost vypršela nebo není platná. Zkuste asistenta připojit znovu.',
        },
    },
    en: {
        title: 'Connect an assistant',
        heading: (client: string, app: string) => `${client} wants to connect to ${app}`,
        signedInAs: (email: string) => `You are signed in as ${email}.`,
        lead: (app: string) =>
            `If you approve, the assistant works in ${app} as you: it sees what you see in the admin and may only do what you may do.`,
        canHeading: 'The assistant will be able to',
        cannotHeading: 'The assistant will not be able to',
        scopes: {
            'content:read': 'Read: list and read what you see in the admin (redirects of old addresses).',
            'content:write':
                'Propose changes: the assistant only proposes a change, and it reaches the live site only after you apply it in the admin.',
        } satisfies Record<Scope, string>,
        cannot: [
            'Change the live site: you approve every change.',
            'Delete data, or change settings, users or sign-ins.',
            'Change code, templates or the deployment.',
        ],
        dataNotice:
            'What the assistant reads is sent to the AI provider you use it with (for example Anthropic or OpenAI) and falls under your terms with them.',
        revokeNotice:
            'You can disconnect the assistant at any time in the admin under "Připojení asistenti". Every action of the assistant is logged.',
        returnsTo: (host: string) => `After your decision you are sent back to ${host}.`,
        approve: 'Approve',
        cancel: 'Cancel',
        continue: 'Continue',
        redirecting: 'Taking you back to the assistant…',
        errorTitle: 'The connection failed',
        errors: {
            unknown_client: 'Unknown assistant. Try to connect it again.',
            bad_redirect_uri: 'The address for the answer is not registered for this assistant.',
            expired: 'The request is invalid or expired. Try to connect the assistant again.',
        },
    },
} as const;

/** `?lang=cs|en` wins, then the browser's `Accept-Language`; English otherwise. */
export function pickLanguage(url: URL, acceptLanguage: string | null): Language {
    const asked = url.searchParams.get('lang');
    if (asked === 'cs' || asked === 'en') return asked;
    return /^\s*cs\b/i.test(acceptLanguage ?? '') ? 'cs' : 'en';
}

/** After the sign-in an admin goes back to the authorization request, and nowhere else (no open redirect). */
export function safeLoginNext(value: string | null | undefined): string | undefined {
    if (!value || !value.startsWith('/oauth/authorize?') || value.startsWith('//') || /[\\\r\n]/.test(value)) return undefined;
    return value;
}

export type Decision = 'approve' | 'deny';

export type DecisionOutcome =
    { readonly ok: true; readonly redirectTo: string } | { readonly ok: false; readonly message: keyof (typeof consentTexts)['en']['errors'] };

const withParams = (uri: string, values: Record<string, string | null>): string => {
    const url = new URL(uri);
    for (const [key, value] of Object.entries(values)) if (value !== null) url.searchParams.set(key, value);
    return url.href;
};

/** Where an invalid but attributable request goes back to the client with its error (RFC 6749 4.1.2.1). */
export const errorRedirect = (check: Extract<AuthorizeCheck, { kind: 'redirect' }>): string =>
    withParams(check.redirectUri, { error: check.error, error_description: check.description, state: check.state });

/**
 * What an admin's answer on the consent page does: the request is checked again from the posted fields (never trusted from
 * the page), then a refusal goes back with `access_denied`, an approval with a single-use code.
 */
export function decideAuthorization(
    db: Database,
    resource: string,
    params: URLSearchParams,
    admin: Admin,
    decision: Decision,
    now = Date.now(),
): DecisionOutcome {
    const check = checkAuthorizeRequest(db, resource, params);
    if (!check.ok) {
        if (check.kind === 'page') return { ok: false, message: check.message as 'unknown_client' | 'bad_redirect_uri' };
        return { ok: true, redirectTo: errorRedirect(check) };
    }
    const { request } = check;
    if (decision === 'deny') return { ok: true, redirectTo: withParams(request.redirectUri, { error: 'access_denied', state: request.state }) };
    const code = issueAuthorizationCode(db, request, admin.id, now);
    return { ok: true, redirectTo: withParams(request.redirectUri, { code, state: request.state }) };
}

export type ConsentPost =
    { readonly ok: true; readonly params: URLSearchParams; readonly decision: string } | { readonly ok: false; readonly status: 401 | 403 | 404 };

/**
 * The checks and the fields of a post to the consent page, in the order that matters: the switch (404), the Origin of the
 * posting page (403, a post from another site is refused; Astro checks it as well), the admin's session (401). The fields
 * are the hidden ones of the form, never trusted: the request is checked again by `decideAuthorization`.
 */
export async function readConsentPost(request: Request, settings: Settings, admin: Admin | undefined): Promise<ConsentPost> {
    if (!settings.aiConnector.enabled) return { ok: false, status: 404 };
    const origin = request.headers.get('origin');
    if (origin !== null && origin !== new URL(settings.siteUrl).origin) return { ok: false, status: 403 };
    if (!admin) return { ok: false, status: 401 };
    const form = await request.formData();
    const params = new URLSearchParams();
    for (const [name, value] of form) if (typeof value === 'string' && name !== 'decision') params.set(name, value);
    return { ok: true, params, decision: String(form.get('decision') ?? '') };
}
