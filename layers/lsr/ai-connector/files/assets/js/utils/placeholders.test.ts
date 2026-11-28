import { describe, expect, it } from 'vitest';

import { fillPlaceholders } from './placeholders';

describe('fillPlaceholders', () => {
    it('fills each named placeholder', () => {
        expect(fillPlaceholders('{client} asks for access to {app}.', { client: 'Claude', app: 'Acme' })).toBe('Claude asks for access to Acme.');
    });

    it('does not substitute inside a value, whatever the order', () => {
        expect(fillPlaceholders('{client} asks for access to {app}.', { client: 'Evil {app}', app: 'Acme' })).toBe(
            'Evil {app} asks for access to Acme.',
        );
        expect(fillPlaceholders('{client} asks for access to {app}.', { client: 'Evil %s', app: 'Acme' })).toBe('Evil %s asks for access to Acme.');
    });

    it('leaves an unknown placeholder as it is', () => {
        expect(fillPlaceholders('{other}', { client: 'Claude' })).toBe('{other}');
    });
});
