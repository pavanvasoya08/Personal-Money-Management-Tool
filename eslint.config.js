import js from '@eslint/js';
import globals from 'globals';

export default [
    js.configs.recommended,
    {
        files: ['resources/js/**/*.js'],
        languageOptions: {
            ecmaVersion: 2022,
            sourceType: 'module',
            globals: { ...globals.browser },
        },
        rules: {
            'no-unused-vars': ['error', { argsIgnorePattern: '^_' }],
            'no-implicit-globals': 'error',
            eqeqeq: ['error', 'always'],
            'prefer-const': 'error',
        },
    },
    {
        // Phase 15: the PWA service worker (plain script, worker scope).
        files: ['public/sw.js'],
        languageOptions: { ecmaVersion: 2022, sourceType: 'script', globals: { ...globals.serviceworker } },
        rules: { eqeqeq: ['error', 'always'], 'prefer-const': 'error' },
    },
];
