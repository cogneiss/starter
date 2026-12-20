import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import babel from '@rolldown/plugin-babel';
import tailwindcss from '@tailwindcss/vite';
import react, { reactCompilerPreset } from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { defineConfig, type Plugin } from 'vite-plus';

/**
 * Sonner appends its stylesheet in an un-nonced <style> on import, which the
 * nonce-only CSP blocks. resources/css/app.css bundles the same stylesheet, so
 * the injection is dropped. Fails the build if sonner stops making the call.
 */
const sonnerWithoutInjectedStyles: Plugin = {
    name: 'sonner-without-injected-styles',
    transform(code, id) {
        if (!/[\\/]sonner[\\/]dist[\\/]index\.m?js(\?.*)?$/.test(id)) {
            return;
        }

        const stripped = code.replace(/^__insertCSS\(".*"\);?$/m, '');

        if (stripped === code) {
            this.error('sonner no longer calls __insertCSS; revisit the CSP workaround in vite.config.ts');
        }

        return stripped;
    },
};

export default defineConfig({
    lint: {
        options: {
            typeAware: true,
            typeCheck: true,
        },
        categories: {
            correctness: 'error',
        },
        plugins: [
            'eslint',
            'typescript',
            'unicorn',
            'oxc',
            'react',
            'jsx-a11y',
        ],
        jsPlugins: ['eslint-plugin-better-tailwindcss'],
        settings: {
            'better-tailwindcss': { entryPoint: 'resources/css/app.css' },
        },
        rules: {
            'typescript/no-misused-promises': 'error',
            'typescript/no-unsafe-assignment': 'error',
            'typescript/no-unsafe-return': 'error',
            'typescript/no-unsafe-type-assertion': 'error',
            'typescript/no-unnecessary-condition': 'error',
            'typescript/switch-exhaustiveness-check': 'error',
            'typescript/no-floating-promises': 'error',
            'react/no-unstable-nested-components': 'error',
            // Every autoFocus sits on the first field of a single-purpose auth form or dialog, where focus belongs there anyway.
            'jsx-a11y/no-autofocus': 'off',
            // Flags valid ARIA widgets (combobox listbox/option, splitter separator, grouped fields) that have no native tag equivalent.
            'jsx-a11y/prefer-tag-over-role': 'off',
            // A focusable separator is the WAI-ARIA window splitter pattern (data-table-resizer.tsx).
            'jsx-a11y/no-noninteractive-tabindex': ['error', { roles: ['separator'] }],
            'better-tailwindcss/no-unknown-classes': 'error',
            'better-tailwindcss/no-conflicting-classes': 'error',
            'better-tailwindcss/no-deprecated-classes': 'error',
        },
        ignorePatterns: [
            'vite.config.ts',
            'resources/js/components/ui/*',
            'resources/js/actions/*',
            'resources/js/routes/*',
            'resources/js/wayfinder/*',
            'resources/js/types/generated.d.ts',
        ],
    },
    fmt: {
        printWidth: 80,
        tabWidth: 4,
        useTabs: false,
        semi: true,
        singleQuote: true,
        overrides: [
            {
                files: ['**/*.yml'],
                options: {
                    tabWidth: 2,
                },
            },
        ],
        sortTailwindcss: {
            functions: ['cn'],
            stylesheet: 'resources/css/app.css',
        },
        sortImports: {
            groups: [
                'builtin',
                'external',
                'internal',
                'parent',
                'sibling',
                'index',
            ],
            newlinesBetween: false,
        },
        ignorePatterns: [
            'resources/js/components/ui/*',
            'resources/views/mail/*',
            'resources/js/actions/*',
            'resources/js/routes/*',
            'resources/js/wayfinder/*',
            'resources/js/types/generated.d.ts',
        ],
    },
    optimizeDeps: {
        // Pre-bundled dependencies skip plugin transforms, so sonner stays out
        exclude: ['sonner'],
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        inertia(),
        sonnerWithoutInjectedStyles,
        react(),
        babel({
            presets: [reactCompilerPreset()],
        }),
        tailwindcss(),
        wayfinder({
            formVariants: true,
        }),
    ],
});
