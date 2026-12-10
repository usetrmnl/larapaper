import {
    defineConfig,
    lazyPlugins
} from 'vite-plus';
import laravel from 'laravel-vite-plugin';
import tailwindcss from "@tailwindcss/vite";


export default defineConfig({
    plugins: lazyPlugins(() => [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/passkeys.js',
            ],
            refresh: [`resources/views/**/*`],
        }),
        tailwindcss(),
    ]),
    server: {
        cors: true,
    },
    build: {
        rollupOptions: {
            output: {
                manualChunks: (id) => {
                    // Create a separate chunk for CodeMirror
                    if (id.includes('codemirror') ||
                        id.includes('@codemirror/') ||
                        id.includes('@fsegurai/codemirror-theme-github-light')) {
                        return 'codemirror';
                    }

                    // Create a separate chunk for the AI Assistant's markdown rendering
                    if (id.includes('markdown-it') || id.includes('highlight.js')) {
                        return 'assistant';
                    }
                }
            }
        }
    },
});
