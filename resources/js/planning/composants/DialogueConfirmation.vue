<script setup>
// Confirmation d'un avertissement de disponibilité : le serveur a répondu 409 et n'a rien écrit.
import { ref, watch } from 'vue';
import { t } from '../i18n.js';

const props = defineProps({
    avertissements: { type: Array, default: () => [] },
});

const emit = defineEmits(['confirmer', 'annuler']);

const dialogue = ref(null);
let resolu = false;

watch(
    () => props.avertissements,
    (liste) => {
        if (liste.length > 0 && dialogue.value && !dialogue.value.open) {
            resolu = false;
            dialogue.value.showModal();
        }
    },
    { immediate: true, flush: 'post' },
);

function confirmer() {
    resolu = true;
    dialogue.value.close();
    emit('confirmer');
}

// Échap ou fermeture du dialogue sans choix : refus.
function surFermeture() {
    if (!resolu) {
        emit('annuler');
    }
}
</script>

<template>
    <dialog ref="dialogue" class="dialogue" aria-labelledby="planning-confirmation-titre" @close="surFermeture">
        <h2 id="planning-confirmation-titre" class="dialogue__titre">{{ t('planning.warning_title') }}</h2>
        <ul>
            <li v-for="avertissement in avertissements" :key="avertissement">{{ avertissement }}</li>
        </ul>
        <div class="dialogue__actions">
            <button class="button" type="button" @click="confirmer">{{ t('planning.save_anyway') }}</button>
            <button class="button button--ghost" type="button" autofocus @click="dialogue.close()">{{ t('planning.cancel') }}</button>
        </div>
    </dialog>
</template>
