import { describe, expect, it } from 'vitest';

import { translate } from './useTranslations';

const translations = { 'sign-in': { login: { title: 'Sign in' }, greeting: 'Welcome, :name.' } };

describe('translate', () => {
    it('finds a nested text', () => {
        expect(translate(translations, 'sign-in.login.title')).toBe('Sign in');
    });

    it('replaces the named placeholders', () => {
        expect(translate(translations, 'sign-in.greeting', { name: 'Eva' })).toBe('Welcome, Eva.');
    });

    it('inserts a replacement literally, whatever dollar signs it holds', () => {
        expect(translate(translations, 'sign-in.greeting', { name: 'Eva $$ $&' })).toBe('Welcome, Eva $$ $&.');
    });

    it('returns the key of a text that does not exist, or that is a group instead of a text', () => {
        expect(translate(translations, 'sign-in.login.missing')).toBe('sign-in.login.missing');
        expect(translate(translations, 'sign-in.login')).toBe('sign-in.login');
    });
});
