import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { fileURLToPath } from 'node:url';
import { defineConfig, lazyPlugins } from 'vite-plus';

// Vitest sets VITEST before it loads this file, and it loads it in "serve" mode.
// The Laravel plugin (asset pipeline, dev-server hot file, and a guard that refuses to
// start the HMR server when CI is set) and Wayfinder (runs `php artisan` to generate
// route types) serve the dev server and the production build only, so unit tests
// don't load them. Everything else (React, Inertia, Tailwind) is shared.
const isVitest = process.env.VITEST !== undefined;

export default defineConfig({
    plugins: lazyPlugins(() => [
        ...(isVitest
            ? []
            : [
                  laravel({
                      input: ['resources/css/app.css', 'resources/js/app.tsx'],
                      refresh: true,
                      fonts: [
                          bunny('Instrument Sans', {
                              weights: [400, 500, 600],
                          }),
                      ],
                  }),
              ]),
        inertia(),
        react({ compiler: true }),
        tailwindcss(),
        ...(isVitest
            ? []
            : [
                  wayfinder({
                      formVariants: true,
                  }),
              ]),
    ]),
    server: {
        // Inside Docker the dev server must listen on all interfaces, while the browser
        // (on the host) reaches it through the published port on localhost.
        ...(process.env.VITE_IN_DOCKER === 'true'
            ? {
                  host: '0.0.0.0',
                  port: 5173,
                  strictPort: true,
                  origin: 'http://localhost:5173',
                  hmr: { host: 'localhost' },
                  cors: { origin: 'http://localhost:8080' },
              }
            : {}),
        watch: {
            ignored: [
                '**/.agents/**',
                '**/.claude/**',
                '**/.cursor/**',
                '**/.junie/**',
                '**/vendor/**',
            ],
        },
    },
    test: {
        // The Laravel plugin provides this alias for the dev server and build; tests
        // don't load that plugin, so declare it here (same mapping as tsconfig.json).
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
        },
        environment: 'jsdom',
        include: ['resources/js/**/*.test.{ts,tsx}'],
        setupFiles: ['resources/js/test/setup.ts'],
        restoreMocks: true,
    },
    lint: {
        ignorePatterns: [
            'vendor/**',
            'node_modules/**',
            'public/**',
            'bootstrap/ssr/**',
            'tailwind.config.js',
            'resources/js/actions/**',
            'resources/js/components/ui/*',
            'resources/js/routes/**',
            'resources/js/wayfinder/**',
        ],
        options: {
            denyWarnings: true,
            typeAware: true,
        },
    },
    fmt: {
        printWidth: 80,
        tabWidth: 4,
        singleQuote: true,
        semi: true,
        singleAttributePerLine: false,
        htmlWhitespaceSensitivity: 'css',
        ignorePatterns: [
            '.github/**',
            'composer.json',
            'resources/js/components/ui/*',
            'resources/views/mail/*',
            'resources/js/actions/**',
            'resources/js/routes/**',
            'resources/js/wayfinder/**',
            'public/**',
            'bootstrap/ssr/**',
        ],
        sortTailwindcss: {
            functions: ['clsx', 'cn', 'cva'],
            stylesheet: 'resources/css/app.css',
        },
    },
});
