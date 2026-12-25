const fenetre = document.getElementById('justificatif');
const apercu = document.getElementById('apercu-document');
const identite = document.getElementById('identite-client');
const copie = document.getElementById('copie-document');

// Charger uniquement la pièce demandée, au moment du clic.
for (const lien of document.querySelectorAll('.voir-justificatif')) {
    lien.onclick = function (event) {
        event.preventDefault();
        identite.textContent = lien.dataset.client + ' · Carte n° ' + lien.dataset.carte;
        const url = new URL(lien.href);
        url.searchParams.delete('apercu');
        copie.href = url.href;
        fenetre.showModal();

        const pdf = lien.dataset.type === 'application/pdf';
        if (pdf && navigator.pdfViewerEnabled === false) {
            apercu.textContent = 'Le lecteur PDF de ce navigateur est désactivé.';
            return;
        }
        const vue = document.createElement(pdf ? 'iframe' : 'img');
        vue.title = 'Justificatif d’identité';
        if (!pdf) {
            vue.alt = vue.title;
            vue.onclick = () => vue.classList.toggle('agrandie');
            vue.onerror = () => apercu.textContent = 'Impossible d’afficher cette image.';
        }
        vue.src = lien.href;
        apercu.replaceChildren(vue);
    };
}

// Retirer le document et les informations personnelles à la fermeture.
fenetre.onclose = function () {
    apercu.replaceChildren();
    identite.textContent = '';
    copie.removeAttribute('href');
};
