import prettier from 'eslint-config-prettier';
import vue from 'eslint-plugin-vue';

import { defineConfigWithVueTs, vueTsConfigs } from '@vue/eslint-config-typescript';
// @esoul-slot eslint-imports

export default defineConfigWithVueTs(
    vue.configs['flat/essential'],
    vueTsConfigs.recommended,
    {
        // `.agents`, `.claude` and `.codex` hold the installed agent skills (eSoul skills installer), not project code.
        // Generated or vendored code is not linted.
        ignores: [
            '.agents/',
            '.claude/',
            '.codex/',
            'vendor',
            'node_modules',
            'build',
            'temp',
            'tmp',
            'logs',
            'upload',
            // @esoul-slot eslint-ignores
        ],
    },
    {
        rules: {
            'vue/multi-word-component-names': 'off',
        },
    },
    // @esoul-slot eslint-configs
    prettier,
);
