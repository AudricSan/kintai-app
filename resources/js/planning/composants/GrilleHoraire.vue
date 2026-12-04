<script setup>
// Grille horaire : colonnes = jours (vue semaine) ou employés (vue jour), axe vertical de 24 h.
// Ce composant ne parle jamais au serveur : il émet des intentions (ouvrir, déplacer, redimensionner, créer, supprimer).
import { computed, onBeforeUnmount, ref } from 'vue';
import { conflitsEmploye, placerEnVoies } from '../logique/collisions.js';
import { appliquer, deplacer, estInchange, redimensionner } from '../logique/deplacement.js';
import { arrondir, PAS_MINUTES, pixelsVersMinutes } from '../logique/geometrie.js';
import { segmentsDuShift } from '../logique/segments.js';
import { zoneVersCreneau } from '../logique/selection.js';
import { bornesAbsolues, depuisMinutes } from '../logique/temps.js';
import { formaterDate, t } from '../i18n.js';

const props = defineProps({
    /** Colonnes : { cle, date, employeId (vue jour), titre, sousTitre } */
    colonnes: { type: Array, required: true },
    mode: { type: String, required: true },
    shifts: { type: Array, required: true },
    types: { type: Array, required: true },
    aujourdhui: { type: String, default: '' },
    peutModifier: { type: Boolean, default: false },
    peutCreer: { type: Boolean, default: false },
});

const emit = defineEmits(['ouvrir', 'deplacer', 'redimensionner', 'creer', 'supprimer']);

const PIXELS_PAR_HEURE = 40;
const SEUIL_PIXELS = 4;
const SEUIL_ZONE = 8;
const MOTIF_COULEUR = /^#[0-9a-f]{6}$/i;

const heures = Array.from({ length: 24 }, (_, h) => depuisMinutes(h * 60));
const elementsColonnes = [];
const apercu = ref(null);
const zone = ref(null);

let glisse = null;
// Après un déplacement au clavier, le bloc (recréé dans une autre colonne) reprend le focus.
let aRefocaliser = null;

const couleurs = computed(() => new Map(props.types.map((type) => [type.id, MOTIF_COULEUR.test(type.couleur ?? '') ? type.couleur : null])));

/** Shifts affichés : pendant un glisser, le shift déplacé est remplacé par son aperçu. */
const affiches = computed(() => {
    if (apercu.value === null) {
        return props.shifts;
    }

    return props.shifts.map((shift) => (shift.id === apercu.value.id ? apercu.value.local : shift));
});

const blocsParColonne = computed(() =>
    props.colonnes.map((colonne) => {
        const elements = [];

        for (const shift of affiches.value) {
            if (props.mode === 'jour' && shift.user_id !== colonne.employeId) {
                continue;
            }

            for (const segment of segmentsDuShift(shift)) {
                if (segment.date === colonne.date) {
                    elements.push({ cle: shift.id + '-' + segment.date, shift, ...segment });
                }
            }
        }

        return placerEnVoies(elements);
    }),
);

function styleBloc(bloc) {
    const couleur = couleurs.value.get(bloc.shift.type_id) ?? null;
    const style = {
        '--k-top': bloc.debut,
        '--k-hauteur': bloc.fin - bloc.debut,
        '--k-voie': bloc.voie,
        '--k-voies': bloc.voies,
    };

    if (couleur !== null) {
        style['--color-chip'] = couleur;
    }

    return style;
}

function etiquette(bloc) {
    const type = props.types.find((x) => x.id === bloc.shift.type_id);

    return t('planning.shift_label', {
        employe: bloc.shift.employe ?? '',
        debut: bloc.shift.debut,
        fin: bloc.shift.fin,
        date: formaterDate(bloc.shift.date, { weekday: 'long', day: 'numeric', month: 'long' }),
        type: type ? type.nom : '',
    });
}

function titreBloc(bloc) {
    return props.mode === 'semaine' ? (bloc.shift.employe ?? '') : bloc.shift.debut + ' – ' + bloc.shift.fin;
}

/** Bloc trop bas (une heure ou moins) pour une ligne de coût séparée : le coût rejoint la ligne du sous-titre. */
function blocCourt(bloc) {
    return bloc.fin - bloc.debut <= 60;
}

/** Coût affiché une fois, sur le bloc de départ d'une nuit (jamais sur la suite de la veille). */
function coutAffiche(bloc) {
    return bloc.suiteDeLaVeille ? null : coutBloc(bloc);
}

function sousTitreBloc(bloc) {
    const base = props.mode === 'semaine' ? bloc.shift.debut + ' – ' + bloc.shift.fin : (props.types.find((x) => x.id === bloc.shift.type_id)?.nom ?? '');
    const cout = blocCourt(bloc) ? coutAffiche(bloc) : null;

    return cout === null ? base : base === '' ? cout : base + ' · ' + cout;
}

/** Infobulle : libellé complet du shift, coût compris (le bloc peut être trop petit pour tout montrer). */
function infobulleBloc(bloc) {
    const cout = coutAffiche(bloc);

    return cout === null ? etiquette(bloc) : etiquette(bloc) + ', ' + cout;
}

/** Coût du shift (présent seulement avec `salaries.view` sur son magasin), affiché une fois, sur le bloc de départ d'une nuit. */
function coutBloc(bloc) {
    if (!('cout_libelle' in bloc.shift)) {
        return null;
    }

    const montant = bloc.shift.cout_libelle ?? t('planning.cost_unknown');

    return bloc.shift.cout_ajuste ? montant + ' (' + t('planning.cost_adjusted') + ')' : montant;
}

// --- Géométrie des colonnes -------------------------------------------------

function indexColonne(x, rectangles) {
    const trouve = rectangles.findIndex((r) => x >= r.left && x < r.right);

    if (trouve !== -1) {
        return trouve;
    }

    return x < rectangles[0].left ? 0 : rectangles.length - 1;
}

function rectanglesColonnes() {
    return props.colonnes.map((_, i) => elementsColonnes[i].getBoundingClientRect());
}

// Un glisser n'est jamais laissé en suspens : le toucher qui défile (pointercancel), la perte de focus de la fenêtre
// ou un relâchement hors fenêtre l'annulent, sinon le prochain geste serait lu avec l'état de l'ancien.
function ecouterFenetre() {
    window.addEventListener('pointermove', surDeplacement);
    window.addEventListener('pointerup', surRelachement);
    window.addEventListener('pointercancel', arreterGlisser);
    window.addEventListener('blur', arreterGlisser);
    window.addEventListener('keydown', surTouche);
}

function arreterGlisser() {
    window.removeEventListener('pointermove', surDeplacement);
    window.removeEventListener('pointerup', surRelachement);
    window.removeEventListener('pointercancel', arreterGlisser);
    window.removeEventListener('blur', arreterGlisser);
    window.removeEventListener('keydown', surTouche);
    glisse = null;
    apercu.value = null;
    zone.value = null;
}

onBeforeUnmount(arreterGlisser);

function surTouche(evenement) {
    // Échap annule le glisser en cours sans rien envoyer.
    if (evenement.key === 'Escape') {
        arreterGlisser();
    }
}

// --- Déplacer un shift existant ---------------------------------------------

function debuterBloc(evenement, bloc) {
    if (evenement.button !== 0 || glisse !== null) {
        return;
    }

    glisse = {
        type: props.peutModifier && evenement.pointerType !== 'touch' ? 'deplacer' : 'toucher',
        shift: bloc.shift,
        x0: evenement.clientX,
        y0: evenement.clientY,
        indexDepart: indexColonne(evenement.clientX, rectanglesColonnes()),
        rectangles: rectanglesColonnes(),
        bouge: false,
    };

    ecouterFenetre();
}

function debuterPoignee(evenement, bloc) {
    if (evenement.button !== 0 || glisse !== null || !props.peutModifier) {
        return;
    }

    glisse = { type: 'redimensionner', shift: bloc.shift, y0: evenement.clientY, bouge: false };

    ecouterFenetre();
}

function calculerApercu(evenement) {
    const dy = evenement.clientY - glisse.y0;
    const deltaMinutes = arrondir(pixelsVersMinutes(dy, PIXELS_PAR_HEURE), PAS_MINUTES);

    if (glisse.type === 'redimensionner') {
        return redimensionner(glisse.shift, deltaMinutes);
    }

    const index = indexColonne(evenement.clientX, glisse.rectangles);
    const deltaColonnes = index - glisse.indexDepart;

    if (props.mode === 'semaine') {
        return deplacer(glisse.shift, { deltaMinutes, deltaJours: deltaColonnes });
    }

    return deplacer(glisse.shift, { deltaMinutes, userId: props.colonnes[index].employeId });
}

function surDeplacement(evenement) {
    if (glisse === null) {
        return;
    }

    if (glisse.type === 'zone') {
        glisse.y2 = evenement.clientY;
        glisse.bouge = glisse.bouge || Math.abs(evenement.clientY - glisse.y1) > SEUIL_ZONE;
        mettreAJourZone();

        return;
    }

    if (glisse.type === 'toucher') {
        return;
    }

    if (!glisse.bouge && Math.hypot(evenement.clientX - (glisse.x0 ?? evenement.clientX), evenement.clientY - glisse.y0) < SEUIL_PIXELS) {
        return;
    }

    glisse.bouge = true;
    const donnees = calculerApercu(evenement);
    const local = appliquer(glisse.shift, donnees);
    const { debut, fin } = bornesAbsolues(local);

    glisse.donnees = donnees;
    apercu.value = {
        id: glisse.shift.id,
        local,
        conflit: conflitsEmploye(props.shifts, donnees.user_id, debut, fin, glisse.shift.id).length > 0,
    };
}

function surRelachement() {
    const etat = glisse;
    arreterGlisser();

    if (etat === null) {
        return;
    }

    if (etat.type === 'zone') {
        if (etat.bouge) {
            validerZone(etat);
        }

        return;
    }

    if (!etat.bouge) {
        emit('ouvrir', etat.shift);

        return;
    }

    if (etat.donnees && !estInchange(etat.shift, etat.donnees)) {
        emit(etat.type === 'redimensionner' ? 'redimensionner' : 'deplacer', { shift: etat.shift, donnees: etat.donnees });
    }
}

// --- Sélection d'une zone vide ----------------------------------------------

function debuterZone(evenement, index) {
    if (evenement.button !== 0 || glisse !== null || !props.peutCreer || evenement.pointerType === 'touch') {
        return;
    }

    glisse = {
        type: 'zone',
        index,
        y1: evenement.clientY,
        y2: evenement.clientY,
        bouge: false,
        haut: elementsColonnes[index].getBoundingClientRect().top,
    };

    ecouterFenetre();
    mettreAJourZone();
}

function creneauDeZone(etat) {
    return zoneVersCreneau({
        date: props.colonnes[etat.index].date,
        y1: etat.y1 - etat.haut,
        y2: etat.y2 - etat.haut,
        pixelsParHeure: PIXELS_PAR_HEURE,
    });
}

function mettreAJourZone() {
    if (glisse === null || !glisse.bouge) {
        zone.value = null;

        return;
    }

    const creneau = creneauDeZone(glisse);
    zone.value = { index: glisse.index, debut: creneau.debutMinutes, fin: creneau.finMinutes, libelle: creneau.heure_debut + ' – ' + creneau.heure_fin };
}

function validerZone(etat) {
    const creneau = creneauDeZone(etat);
    const colonne = props.colonnes[etat.index];

    emit('creer', {
        date: creneau.date,
        heure_debut: creneau.heure_debut,
        heure_fin: creneau.heure_fin,
        user_id: colonne.employeId ?? null,
    });
}

// --- Clavier ----------------------------------------------------------------

function refocaliser(element, bloc) {
    if (element && aRefocaliser === bloc.shift.id && !bloc.suiteDeLaVeille) {
        aRefocaliser = null;
        element.focus();
    }
}

function creerAuClavier(colonne) {
    if (!props.peutCreer) {
        return;
    }

    emit('creer', { date: colonne.date, heure_debut: '09:00', heure_fin: '17:00', user_id: colonne.employeId ?? null });
}

function surToucheBloc(evenement, bloc) {
    const shift = bloc.shift;
    const index = props.colonnes.findIndex((c) => c.date === bloc.date && (props.mode === 'semaine' || c.employeId === shift.user_id));

    if (evenement.key === 'Enter' || evenement.key === ' ') {
        evenement.preventDefault();
        emit('ouvrir', shift);

        return;
    }

    if (!props.peutModifier) {
        return;
    }

    if (evenement.key === 'Delete' || evenement.key === 'Backspace') {
        evenement.preventDefault();
        emit('supprimer', shift);

        return;
    }

    const pas = { ArrowUp: -PAS_MINUTES, ArrowDown: PAS_MINUTES }[evenement.key];

    if (pas !== undefined) {
        evenement.preventDefault();
        aRefocaliser = shift.id;
        setTimeout(() => { aRefocaliser = null; }, 2000);

        if (evenement.shiftKey) {
            emit('redimensionner', { shift, donnees: redimensionner(shift, pas) });
        } else {
            emit('deplacer', { shift, donnees: deplacer(shift, { deltaMinutes: pas }) });
        }

        return;
    }

    const cote = { ArrowLeft: -1, ArrowRight: 1 }[evenement.key];

    if (cote === undefined || evenement.shiftKey) {
        return;
    }

    evenement.preventDefault();
    aRefocaliser = shift.id;
    setTimeout(() => { aRefocaliser = null; }, 2000);

    if (props.mode === 'semaine') {
        emit('deplacer', { shift, donnees: deplacer(shift, { deltaJours: cote }) });

        return;
    }

    const cible = props.colonnes[index + cote];

    if (cible) {
        emit('deplacer', { shift, donnees: deplacer(shift, { userId: cible.employeId }) });
    }
}

const conflit = computed(() => apercu.value !== null && apercu.value.conflit);
</script>

<template>
    <div
        class="grille"
        :class="{ 'grille--glisse': apercu !== null, 'grille--conflit': conflit }"
        role="group"
        :aria-label="t('planning.grid_label')"
        :style="{ '--k-pph': PIXELS_PAR_HEURE, '--k-colonnes': colonnes.length }"
    >
        <div class="grille__entete">
            <div class="grille__coin" aria-hidden="true"></div>
            <div
                v-for="colonne in colonnes"
                :key="colonne.cle"
                class="grille__titre"
                :class="{ 'grille__titre--aujourdhui': mode === 'semaine' && colonne.date === aujourdhui }"
            >
                <span class="grille__titre-principal">{{ colonne.titre }}</span>
                <span v-if="colonne.sousTitre" class="grille__titre-secondaire">{{ colonne.sousTitre }}</span>
                <span v-if="colonne.total" class="grille__titre-secondaire grille__total">{{ t('planning.cost_total') }} : {{ colonne.total }}</span>
                <ul v-if="colonne.absences && colonne.absences.length > 0" class="grille__absences" :aria-label="t('planning.absences')">
                    <li v-for="(absence, position) in colonne.absences" :key="position" class="grille__absence">{{ absence }}</li>
                </ul>
            </div>
        </div>

        <div class="grille__corps">
            <div class="grille__heures" aria-hidden="true">
                <span v-for="heure in heures" :key="heure" class="grille__heure">{{ heure }}</span>
            </div>

            <div
                v-for="(colonne, index) in colonnes"
                :key="colonne.cle"
                :ref="(element) => (elementsColonnes[index] = element)"
                class="grille__colonne"
                :class="{ 'grille__colonne--aujourdhui': mode === 'semaine' && colonne.date === aujourdhui }"
                role="group"
                :tabindex="peutCreer ? 0 : -1"
                :aria-label="t('planning.column_label', { colonne: colonne.titre + (colonne.sousTitre ? ' ' + colonne.sousTitre : '') })"
                @pointerdown.self="debuterZone($event, index)"
                @keydown.enter.self.prevent="creerAuClavier(colonne)"
            >
                <div
                    v-for="bloc in blocsParColonne[index]"
                    :key="bloc.cle"
                    :ref="(element) => refocaliser(element, bloc)"
                    class="bloc"
                    :class="{
                        'bloc--fantome': apercu !== null && apercu.id === bloc.shift.id,
                        'bloc--conflit': apercu !== null && apercu.id === bloc.shift.id && apercu.conflit,
                        'bloc--suite': bloc.suiteDeLaVeille,
                        'bloc--continue': bloc.continueLeLendemain,
                        'bloc--modifiable': peutModifier,
                    }"
                    role="button"
                    tabindex="0"
                    :aria-label="infobulleBloc(bloc)"
                    :title="infobulleBloc(bloc)"
                    :aria-describedby="'planning-aide-clavier'"
                    :style="{ ...styleBloc(bloc) }"
                    @pointerdown.stop="debuterBloc($event, bloc)"
                    @keydown="surToucheBloc($event, bloc)"
                >
                    <span class="bloc__titre">{{ titreBloc(bloc) }}</span>
                    <span class="bloc__sous-titre">{{ sousTitreBloc(bloc) }}</span>
                    <span v-if="bloc.suiteDeLaVeille" class="bloc__indice">{{ t('planning.continued') }}</span>
                    <span v-else-if="!blocCourt(bloc) && coutBloc(bloc) !== null" class="bloc__indice bloc__cout">{{ coutBloc(bloc) }}</span>
                    <span
                        v-if="peutModifier && !bloc.continueLeLendemain"
                        class="bloc__poignee"
                        aria-hidden="true"
                        @pointerdown.stop.prevent="debuterPoignee($event, bloc)"
                    ></span>
                </div>

                <div
                    v-if="zone !== null && zone.index === index"
                    class="selection"
                    :style="{ '--k-top': zone.debut, '--k-hauteur': zone.fin - zone.debut }"
                >
                    <span class="selection__libelle">{{ zone.libelle }}</span>
                </div>
            </div>
        </div>

        <p id="planning-aide-clavier" class="grille__aide">{{ t('planning.keyboard_help') }}</p>
    </div>
</template>
