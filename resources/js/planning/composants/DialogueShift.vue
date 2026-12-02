<script setup>
// Création, édition (et lecture seule) d'un shift. Les erreurs du serveur (chevauchement, type, employé…) s'affichent ici.
import { reactive, ref, watch } from 'vue';
import { t } from '../i18n.js';

const props = defineProps({
    /** null = fermé ; sinon { shift (ou null), valeurs: {...} } */
    brouillon: { type: Object, default: null },
    employes: { type: Array, required: true },
    types: { type: Array, required: true },
    peutModifier: { type: Boolean, default: false },
    peutSupprimer: { type: Boolean, default: false },
    peutCreer: { type: Boolean, default: false },
    erreurs: { type: Array, default: () => [] },
    occupe: { type: Boolean, default: false },
});

const emit = defineEmits(['enregistrer', 'supprimer', 'fermer']);

const dialogue = ref(null);
const formulaire = reactive({ user_id: '', shift_type_id: '', date: '', heure_debut: '', heure_fin: '', pause_minutes: '', notes: '' });

watch(
    () => props.brouillon,
    (valeur) => {
        if (valeur === null) {
            if (dialogue.value?.open) {
                dialogue.value.close();
            }

            return;
        }

        const v = valeur.valeurs;
        formulaire.user_id = v.user_id ?? '';
        formulaire.shift_type_id = v.shift_type_id ?? '';
        formulaire.date = v.date;
        formulaire.heure_debut = v.heure_debut;
        formulaire.heure_fin = v.heure_fin;
        formulaire.pause_minutes = v.pause_minutes ?? '';
        formulaire.notes = v.notes ?? '';

        if (dialogue.value && !dialogue.value.open) {
            dialogue.value.showModal();
        }
    },
    { flush: 'post' },
);

const edition = () => props.brouillon !== null && props.brouillon.shift !== null;
const modifiable = () => (edition() ? props.peutModifier : props.peutCreer);

function enregistrer() {
    emit('enregistrer', {
        user_id: Number(formulaire.user_id),
        shift_type_id: formulaire.shift_type_id === '' ? null : Number(formulaire.shift_type_id),
        date: formulaire.date,
        heure_debut: formulaire.heure_debut,
        heure_fin: formulaire.heure_fin,
        pause_minutes: formulaire.pause_minutes === '' ? null : Number(formulaire.pause_minutes),
        notes: formulaire.notes,
    });
}

function surFermeture() {
    // Échap ou bouton : le parent oublie le brouillon.
    if (props.brouillon !== null) {
        emit('fermer');
    }
}
</script>

<template>
    <dialog ref="dialogue" class="dialogue" aria-labelledby="planning-dialogue-titre" @close="surFermeture">
        <form v-if="brouillon !== null" class="dialogue__formulaire" @submit.prevent="enregistrer">
            <h2 id="planning-dialogue-titre" class="dialogue__titre">
                {{ edition() ? t('planning.dialog_edit') : t('planning.dialog_create') }}
            </h2>

            <div v-if="erreurs.length > 0" class="dialogue__erreurs" role="alert">
                <p v-for="erreur in erreurs" :key="erreur">{{ erreur }}</p>
            </div>

            <div class="field">
                <label for="planning-employe">{{ t('planning.field_employee') }}</label>
                <select id="planning-employe" v-model="formulaire.user_id" required :disabled="!modifiable()">
                    <option value="" disabled>{{ t('planning.choose') }}</option>
                    <option v-for="employe in employes" :key="employe.id" :value="employe.id">{{ employe.nom }}</option>
                </select>
            </div>

            <div class="field">
                <label for="planning-type">{{ t('planning.field_type') }}</label>
                <select id="planning-type" v-model="formulaire.shift_type_id" :disabled="!modifiable()">
                    <option value="">{{ t('planning.no_type') }}</option>
                    <option v-for="type in types" :key="type.id" :value="type.id">{{ type.nom }}</option>
                </select>
            </div>

            <div class="field">
                <label for="planning-date">{{ t('planning.field_date') }}</label>
                <input id="planning-date" v-model="formulaire.date" type="date" required :disabled="!modifiable()">
            </div>

            <div class="dialogue__ligne">
                <div class="field">
                    <label for="planning-debut">{{ t('planning.field_start') }}</label>
                    <input id="planning-debut" v-model="formulaire.heure_debut" type="time" required :disabled="!modifiable()">
                </div>
                <div class="field">
                    <label for="planning-fin">{{ t('planning.field_end') }}</label>
                    <input id="planning-fin" v-model="formulaire.heure_fin" type="time" required :disabled="!modifiable()">
                </div>
            </div>

            <div class="field">
                <label for="planning-pause">{{ t('planning.field_break') }}</label>
                <input id="planning-pause" v-model="formulaire.pause_minutes" type="number" min="0" step="5" :disabled="!modifiable()">
                <small>{{ t('planning.break_hint') }}</small>
            </div>

            <div class="field">
                <label for="planning-notes">{{ t('planning.field_notes') }}</label>
                <textarea id="planning-notes" v-model="formulaire.notes" rows="3" maxlength="2000" :disabled="!modifiable()"></textarea>
            </div>

            <div class="dialogue__actions">
                <button v-if="modifiable()" class="button" type="submit" :disabled="occupe">{{ t('planning.save') }}</button>
                <button
                    v-if="edition() && peutSupprimer"
                    class="button button--danger"
                    type="button"
                    :disabled="occupe"
                    @click="emit('supprimer', brouillon.shift)"
                >
                    {{ t('planning.delete') }}
                </button>
                <button class="button button--ghost" type="button" @click="dialogue.close()">{{ t('planning.cancel') }}</button>
            </div>
        </form>
    </dialog>
</template>
