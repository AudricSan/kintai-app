// Service worker de Kintai, servi par la route /sw.js (jamais un fichier statique).
// Les marqueurs __CACHE__, __PRECACHE__ et __OFFLINE__ sont remplacés par le serveur : le nom du cache dépend
// du build des assets et de la version du noyau, donc chaque déploiement purge l'ancien cache tout seul.
//
// Règle de confidentialité : on ne met JAMAIS en cache de HTML d'application, de réponse d'API ni de Livewire
// (un appareil partagé ne doit rien garder d'un autre utilisateur). Seuls sont conservés les assets de build
// (publics, à empreinte) et la page « hors ligne », elle aussi publique.
const CACHE = '__CACHE__';
const PRECACHE = __PRECACHE__;
const OFFLINE = '__OFFLINE__';

self.addEventListener('install', (evenement) => {
    evenement.waitUntil(
        caches.open(CACHE).then((cache) => cache.addAll([...PRECACHE, OFFLINE])).then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (evenement) => {
    evenement.waitUntil(
        caches
            .keys()
            .then((cles) => Promise.all(cles.filter((cle) => cle.startsWith('kintai-') && cle !== CACHE).map((cle) => caches.delete(cle))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (evenement) => {
    const requete = evenement.request;
    const url = new URL(requete.url);

    // Autre origine, ou autre chose qu'une lecture : le navigateur s'en charge seul.
    if (url.origin !== self.location.origin || requete.method !== 'GET') {
        return;
    }

    // Navigation : toujours le réseau ; hors ligne seulement, la page dédiée (jamais une page d'application mise en cache).
    if (requete.mode === 'navigate') {
        evenement.respondWith(fetch(requete).catch(() => caches.match(OFFLINE).then((reponse) => reponse || Response.error())));

        return;
    }

    // Assets de build : cache d'abord (leurs noms portent l'empreinte de leur contenu).
    if (PRECACHE.includes(url.pathname)) {
        evenement.respondWith(caches.match(requete).then((reponse) => reponse || fetch(requete)));
    }
    // Tout le reste (API, Livewire, données) : non intercepté.
});
