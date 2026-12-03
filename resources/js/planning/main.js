// Point d'entrée de l'îlot du planning : chargé par import() dynamique depuis app.js quand la page porte [data-planning].
import { createApp } from 'vue';
import PlanningApp from './composants/PlanningApp.vue';
import { definirLangue } from './i18n.js';

export function monter(racine) {
    let config;

    try {
        config = JSON.parse(racine.dataset.config ?? '{}');
    } catch {
        return;
    }

    definirLangue(config.langue ?? 'fr', config.messages ?? {});
    createApp(PlanningApp, { config }).mount(racine);
}
