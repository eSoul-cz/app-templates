// @vitest-environment happy-dom

import { afterEach, describe, expect, it } from 'vitest';
import { createApp, h, nextTick, ref } from 'vue';

import FormField from './FormField.vue';

const mounted: Array<() => void> = [];

afterEach(() => {
    mounted.splice(0).forEach((unmount) => unmount());
});

async function mountField(props: Record<string, unknown>): Promise<HTMLElement> {
    const container = document.createElement('div');
    document.body.append(container);
    const value = ref('');
    const app = createApp({
        render: () =>
            h(FormField, {
                name: 'email',
                label: 'Email',
                modelValue: value.value,
                'onUpdate:modelValue': (next: string) => (value.value = next),
                ...props,
            }),
    });
    app.mount(container);
    mounted.push(() => {
        app.unmount();
        container.remove();
    });
    await nextTick();

    return container;
}

describe('FormField', () => {
    it('ties the label to the input', async () => {
        const container = await mountField({ type: 'email', autocomplete: 'username' });
        const input = container.querySelector('input');
        const label = container.querySelector('label');

        expect(input?.id).toBeTruthy();
        expect(label?.getAttribute('for')).toBe(input?.id);
        expect(label?.textContent).toBe('Email');
        expect(input?.getAttribute('autocomplete')).toBe('username');
        expect(input?.type).toBe('email');
    });

    it('marks the input invalid and ties the error and the hint to it', async () => {
        const container = await mountField({ error: 'Wrong.', hint: 'At least 12 characters.' });
        const input = container.querySelector('input');
        const describedBy = (input?.getAttribute('aria-describedby') ?? '').split(' ');

        expect(input?.getAttribute('aria-invalid')).toBe('true');
        expect(describedBy).toHaveLength(2);
        expect(describedBy.map((id) => container.querySelector(`#${CSS.escape(id)}`)?.textContent)).toEqual(['At least 12 characters.', 'Wrong.']);
    });

    it('has no invalid state and no description without an error or a hint', async () => {
        const container = await mountField({});
        const input = container.querySelector('input');

        expect(input?.hasAttribute('aria-invalid')).toBe(false);
        expect(input?.hasAttribute('aria-describedby')).toBe(false);
    });
});
