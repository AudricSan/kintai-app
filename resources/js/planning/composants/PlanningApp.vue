<script setup>
// Îlot du planning (semaine/jour) : charge les données, orchestre les écritures et ne décide de rien :
// toute règle (droits, chevauchement, disponibilité, fuseau) est jugée par le serveur via ShiftWriter.
import { computed, onMounted, reactive, ref } from 'vue';
import { appeler, messagesDErreur } from '../api.js';
import { appliquer } from '../logique/deplacement.js';
import { ajouterJours, joursDeSemaine } from '../logique/temps.js';
import { formaterDate, t } from '../i18n.js';
import DialogueConfirmation from './DialogueConfirmation.vue';
import DialogueShift from './DialogueShift.vue';
import GrilleHoraire from './GrilleHoraire.vue';

const props = defineProps({
    config: { type: Object, required: true },
});

const vue = ref(props.config.vue === 'jour' ? 'jour' : 'semaine');
const date = ref(props.config.date);
const magasinId = ref(props.config.magasin);
const filtreEmploye = ref('');
const filtreType = ref('');

const donnees = reactive({
    magasin: null,
    magasins: [],
    employes: [],
    types: [],
    shifts: [],
    absences: [],
    totaux_cout: null,
    droits: { creer: false, modifier: false, supprimer: false },
});

const chargement = ref(true);
const erreurGlobale = ref('');
const annonce = ref('');
const occupe = ref(false);
const brouillon = ref(null);
const erreursDialogue = ref([]);
const avertissements = ref([]);
let resoudreConfirmation = null;

// --- Fenêtre et colonnes ------------------------------------------------------

const premierJour = computed(() => donnees.magasin?.semaine_debut ?? 1);
const aujourdhui = computed(() => donnees.magasin?.aujourdhui ?? props.config.aujourdhui);

const fenetre = computed(() => {
    if (vue.value === 'jour') {
        return { debut: date.value, fin: date.value };
    }

    const jours = joursDeSemaine(date.value, premierJour.value);

    return { debut: jours[0], fin: jours[6] };
});

const employesAffiches = computed(() =>
    donnees.employes.filter((employe) => filtreEmploye.value === '' || employe.id === Number(filtreEmploye.value)),
);

/** Absences (congés...) d'un jour local, avec le filtre d'employé de l'écran ; texte déjà traduit côté serveur. */
function absencesDuJour(jour, employeId, avecNom) {
    return donnees.absences
        .filter(
            (absence) =>
                absence.debut <= jour &&
                absence.fin >= jour &&
                (employeId === null || absence.user_id === employeId) &&
                (filtreEmploye.value === '' || absence.user_id === Number(filtreEmploye.value)),
        )
        .map((absence) => {
            const nom = donnees.employes.find((employe) => employe.id === absence.user_id)?.nom ?? '';

            return avecNom && nom !== '' ? nom + ' : ' + absence.libelle : absence.libelle;
        });
}

/** Total de coût d'une colonne (libellé serveur), « Aucun » si rien ; null si le coût n'est pas visible pour l'utilisateur. */
function coutColonne(cle, parJour) {
    const totaux = donnees.totaux_cout;

    if (!totaux) {
        return null;
    }

    return (parJour ? totaux.par_jour : totaux.par_employe)[cle] ?? null;
}

const colonnes = computed(() => {
    if (vue.value === 'jour') {
        return employesAffiches.value.map((employe) => ({
            cle: 'u' + employe.id,
            date: date.value,
            employeId: employe.id,
            titre: employe.nom,
            sousTitre: '',
            absences: absencesDuJour(date.value, employe.id, false),
            total: coutColonne(employe.id, false),
        }));
    }

    return joursDeSemaine(date.value, premierJour.value).map((jour) => ({
        cle: jour,
        date: jour,
        employeId: null,
        titre: formaterDate(jour, { weekday: 'short' }),
        sousTitre: formaterDate(jour, { day: 'numeric', month: 'short' }),
        absences: absencesDuJour(jour, null, true),
        total: coutColonne(jour, true),
    }));
});

const shiftsFiltres = computed(() =>
    donnees.shifts.filter(
        (shift) =>
            (filtreEmploye.value === '' || shift.user_id === Number(filtreEmploye.value)) &&
            (filtreType.value === '' || shift.type_id === Number(filtreType.value)),
    ),
);

const titrePeriode = computed(() => {
    if (vue.value === 'jour') {
        return formaterDate(date.value, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    }

    return formaterDate(fenetre.value.debut, { day: 'numeric', month: 'short' }) + ' – ' + formaterDate(fenetre.value.fin, { day: 'numeric', month: 'short', year: 'numeric' });
});

function parametres(extra = {}) {
    return new URLSearchParams({ magasin: String(magasinId.value ?? ''), date: date.value, ...extra }).toString();
}

const urlImpression = computed(() => props.config.urls.impression + '?' + parametres({ date: fenetre.value.debut, autoprint: '1' }));
const urlMois = computed(() => props.config.urls.mois + '?' + parametres());
const urlListe = computed(() => props.config.urls.liste + '?' + parametres());

// --- Chargement -------------------------------------------------------------------

async function charger() {
    chargement.value = true;
    erreurGlobale.value = '';

    const requete = new URLSearchParams({ debut: fenetre.value.debut, fin: fenetre.value.fin });

    if (magasinId.value) {
        requete.set('magasin', String(magasinId.value));
    }

    const reponse = await appeler('GET', props.config.urls.donnees + '?' + requete.toString(), { csrf: props.config.csrf });

    chargement.value = false;

    if (reponse.statut !== 200) {
        erreurGlobale.value = messageStatut(reponse.statut, reponse.donnees);

        return;
    }

    // `totaux_cout` est absent de la réponse sans `salaries.view` : on repart de null pour ne jamais garder ceux d'un autre magasin.
    Object.assign(donnees, { totaux_cout: null }, reponse.donnees);
    magasinId.value = donnees.magasin.id;
    memoriserUrl();
}

function memoriserUrl() {
    const adresse = new URL(window.location.href);
    adresse.search = parametres({ vue: vue.value });
    window.history.replaceState(null, '', adresse);
}

function messageStatut(statut, corps) {
    if (statut === 0) {
        return t('planning.error_network');
    }

    if (statut === 401 || statut === 419) {
        return t('planning.error_session');
    }

    if (statut === 403) {
        return t('planning.error_forbidden');
    }

    return messagesDErreur(corps)[0] ?? t('planning.error_generic');
}

// --- Navigation -------------------------------------------------------------------

function changerVue(nouvelle) {
    vue.value = nouvelle;
    charger();
}

function decaler(sens) {
    date.value = ajouterJours(date.value, sens * (vue.value === 'jour' ? 1 : 7));
    charger();
}

function allerAujourdhui() {
    date.value = aujourdhui.value;
    charger();
}

function changerDate(evenement) {
    if (evenement.target.value !== '') {
        date.value = evenement.target.value;
        charger();
    }
}

function changerMagasin(evenement) {
    magasinId.value = Number(evenement.target.value);
    filtreEmploye.value = '';
    filtreType.value = '';
    charger();
}

// --- Écritures ----------------------------------------------------------------------

function demanderConfirmation(liste) {
    avertissements.value = liste;

    return new Promise((resolu) => {
        resoudreConfirmation = resolu;
    });
}

function terminerConfirmation(reponse) {
    avertissements.value = [];

    if (resoudreConfirmation) {
        resoudreConfirmation(reponse);
        resoudreConfirmation = null;
    }
}

function integrer(shift) {
    const index = donnees.shifts.findIndex((existant) => existant.id === shift.id);

    if (index === -1) {
        donnees.shifts.push(shift);
    } else {
        donnees.shifts.splice(index, 1, shift);
    }
}

/**
 * Envoie une écriture (création ou modification) ; sur 409 demande confirmation puis renvoie avec `confirmer`.
 * @returns {Promise<{ok: boolean, erreurs: string[]}>}
 */
async function ecrire(shift, corps, confirme = false) {
    const envoi = confirme ? { ...corps, confirmer: true } : corps;
    const reponse = shift === null
        ? await appeler('POST', props.config.urls.shifts, { corps: { store_id: donnees.magasin.id, ...envoi }, csrf: props.config.csrf })
        : await appeler('PATCH', props.config.urls.shifts + '/' + shift.id, { corps: envoi, csrf: props.config.csrf });

    if (reponse.statut === 409 && reponse.donnees?.confirmation_requise) {
        if (await demanderConfirmation(reponse.donnees.avertissements ?? [])) {
            return ecrire(shift, corps, true);
        }

        return { ok: false, erreurs: [] };
    }

    if (reponse.statut === 200 || reponse.statut === 201) {
        integrer(reponse.donnees.shift);

        return { ok: true, erreurs: [] };
    }

    const erreurs = messagesDErreur(reponse.donnees);

    return { ok: false, erreurs: erreurs.length > 0 && reponse.statut === 422 ? erreurs : [messageStatut(reponse.statut, reponse.donnees)] };
}

/** Écriture lancée par la grille (glisser ou clavier) : une seule à la fois, erreur annoncée sans casser l'affichage. */
async function ecrireDepuisGrille({ shift, donnees: modifications }) {
    if (occupe.value) {
        return;
    }

    occupe.value = true;
    erreurGlobale.value = '';

    try {
        const resultat = await ecrire(shift, modifications);

        if (resultat.ok) {
            const apres = appliquer(shift, modifications);
            annonce.value = t('planning.moved', { employe: shift.employe ?? '', debut: apres.debut, fin: apres.fin, date: formaterDate(apres.date, { weekday: 'long', day: 'numeric', month: 'long' }) });
        } else if (resultat.erreurs.length > 0) {
            erreurGlobale.value = resultat.erreurs.join(' ');
            annonce.value = erreurGlobale.value;
        }
    } finally {
        occupe.value = false;
    }
}

function ouvrirCreation(valeurs) {
    erreursDialogue.value = [];
    brouillon.value = {
        shift: null,
        valeurs: { user_id: valeurs.user_id ?? '', shift_type_id: '', date: valeurs.date, heure_debut: valeurs.heure_debut, heure_fin: valeurs.heure_fin, pause_minutes: '', notes: '' },
    };
}

function ouvrirEdition(shift) {
    erreursDialogue.value = [];
    brouillon.value = {
        shift,
        valeurs: {
            user_id: shift.user_id,
            shift_type_id: shift.type_id ?? '',
            date: shift.date,
            heure_debut: shift.debut,
            heure_fin: shift.fin,
            pause_minutes: shift.pause_minutes,
            notes: shift.notes ?? '',
        },
    };
}

function nouveauShift() {
    // Aujourd'hui (chez le magasin) s'il est dans la fenêtre affichée, sinon le premier jour affiché.
    const dansLaFenetre = aujourdhui.value >= fenetre.value.debut && aujourdhui.value <= fenetre.value.fin;

    ouvrirCreation({
        date: dansLaFenetre ? aujourdhui.value : fenetre.value.debut,
        heure_debut: '09:00',
        heure_fin: '17:00',
        user_id: filtreEmploye.value === '' ? '' : Number(filtreEmploye.value),
    });
}

async function enregistrerDialogue(valeurs) {
    if (occupe.value || brouillon.value === null) {
        return;
    }

    occupe.value = true;
    erreursDialogue.value = [];

    try {
        const resultat = await ecrire(brouillon.value.shift, valeurs);

        if (resultat.ok) {
            annonce.value = t('planning.saved');
            brouillon.value = null;
        } else {
            erreursDialogue.value = resultat.erreurs;
        }
    } finally {
        occupe.value = false;
    }
}

async function supprimer(shift) {
    if (occupe.value || !window.confirm(t('planning.confirm_delete'))) {
        return;
    }

    occupe.value = true;

    try {
        const reponse = await appeler('DELETE', props.config.urls.shifts + '/' + shift.id, { csrf: props.config.csrf });

        if (reponse.statut === 204) {
            donnees.shifts = donnees.shifts.filter((existant) => existant.id !== shift.id);
            annonce.value = t('planning.deleted');
            brouillon.value = null;
        } else {
            const message = messageStatut(reponse.statut, reponse.donnees);
            erreursDialogue.value = [message];
            erreurGlobale.value = brouillon.value === null ? message : '';
        }
    } finally {
        occupe.value = false;
    }
}

onMounted(charger);
</script>

<template>
    <section class="planning" :aria-busy="chargement">
        <div class="planning__barre">
            <div class="field">
                <label for="planning-magasin">{{ t('planning.store') }}</label>
                <select id="planning-magasin" :value="magasinId" @change="changerMagasin">
                    <option v-for="magasin in donnees.magasins" :key="magasin.id" :value="magasin.id">{{ magasin.nom }}</option>
                </select>
            </div>

            <div class="planning__groupe" role="group" :aria-label="t('planning.view')">
                <button class="button" type="button" :class="{ 'button--ghost': vue !== 'semaine' }" :aria-pressed="vue === 'semaine'" @click="changerVue('semaine')">{{ t('planning.view_week') }}</button>
                <button class="button" type="button" :class="{ 'button--ghost': vue !== 'jour' }" :aria-pressed="vue === 'jour'" @click="changerVue('jour')">{{ t('planning.view_day') }}</button>
            </div>

            <div class="planning__groupe" role="group" :aria-label="t('planning.navigation')">
                <button class="button button--ghost" type="button" @click="decaler(-1)">{{ t('planning.prev') }}</button>
                <button class="button button--ghost" type="button" @click="allerAujourdhui">{{ t('planning.today') }}</button>
                <button class="button button--ghost" type="button" @click="decaler(1)">{{ t('planning.next') }}</button>
            </div>

            <div class="field">
                <label for="planning-date-nav">{{ t('planning.field_date') }}</label>
                <input id="planning-date-nav" type="date" :value="date" @change="changerDate">
            </div>

            <div class="field">
                <label for="planning-filtre-employe">{{ t('planning.employee_filter') }}</label>
                <select id="planning-filtre-employe" v-model="filtreEmploye">
                    <option value="">{{ t('planning.all_employees') }}</option>
                    <option v-for="employe in donnees.employes" :key="employe.id" :value="employe.id">{{ employe.nom }}</option>
                </select>
            </div>

            <div class="field">
                <label for="planning-filtre-type">{{ t('planning.type_filter') }}</label>
                <select id="planning-filtre-type" v-model="filtreType">
                    <option value="">{{ t('planning.all_types') }}</option>
                    <option v-for="type in donnees.types" :key="type.id" :value="type.id">{{ type.nom }}</option>
                </select>
            </div>

            <button v-if="donnees.droits.creer" class="button" type="button" @click="nouveauShift">{{ t('planning.new_shift') }}</button>
            <a class="button button--ghost" :href="urlImpression" target="_blank" rel="noopener">{{ t('planning.print') }}</a>
        </div>

        <h2 class="planning__periode">{{ titrePeriode }}</h2>

        <p v-if="erreurGlobale !== ''" class="planning__erreur" role="alert">{{ erreurGlobale }}</p>
        <p v-if="chargement" class="planning__chargement">{{ t('planning.loading') }}</p>
        <p v-else-if="donnees.magasin !== null && colonnes.length === 0" class="planning__vide">{{ t('planning.no_employees') }}</p>

        <GrilleHoraire
            v-if="donnees.magasin !== null && colonnes.length > 0"
            :colonnes="colonnes"
            :mode="vue"
            :shifts="shiftsFiltres"
            :types="donnees.types"
            :aujourdhui="aujourdhui"
            :peut-modifier="donnees.droits.modifier"
            :peut-creer="donnees.droits.creer"
            @ouvrir="ouvrirEdition"
            @deplacer="ecrireDepuisGrille"
            @redimensionner="ecrireDepuisGrille"
            @creer="ouvrirCreation"
            @supprimer="supprimer"
        />

        <p class="planning__liens">
            <a :href="urlMois">{{ t('planning.view_month') }}</a>
            <a :href="urlListe">{{ t('planning.view_list') }}</a>
        </p>

        <DialogueShift
            :brouillon="brouillon"
            :employes="donnees.employes"
            :types="donnees.types"
            :peut-modifier="donnees.droits.modifier"
            :peut-supprimer="donnees.droits.supprimer"
            :peut-creer="donnees.droits.creer"
            :erreurs="erreursDialogue"
            :occupe="occupe"
            @enregistrer="enregistrerDialogue"
            @supprimer="supprimer"
            @fermer="brouillon = null"
        />

        <DialogueConfirmation :avertissements="avertissements" @confirmer="terminerConfirmation(true)" @annuler="terminerConfirmation(false)" />

        <p class="planning__annonce" role="status" aria-live="polite">{{ annonce }}</p>
    </section>
</template>
