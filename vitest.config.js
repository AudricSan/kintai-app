import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vitest/config';

// La logique pure tourne sans DOM (environnement node par défaut) ; les tests de composants
// demandent jsdom avec la ligne `// @vitest-environment jsdom` en tête de fichier.
export default defineConfig({
    plugins: [vue()],
    test: {
        environment: 'node',
        include: ['resources/js/**/*.test.js'],
    },
});
