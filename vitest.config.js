import { defineConfig } from 'vitest/config';

// Logique pure de la grille : environnement node, aucun DOM.
export default defineConfig({
    test: {
        environment: 'node',
        include: ['resources/js/**/*.test.js'],
    },
});
