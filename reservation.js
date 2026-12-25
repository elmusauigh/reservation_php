// 1. Les champs du formulaire client.
const salle = document.getElementById('salle');
const mois = document.getElementById('mois');
const debut = document.getElementById('heure_debut');
const fin = document.getElementById('heure_fin');
const envoyer = salle.form.querySelector('button[type="submit"]');
const heures = Array.from(debut.options, option => option.value).slice(1);

// Sans JavaScript, le formulaire conserve ses champs PHP classiques.
const dateInitiale = document.getElementById('date_reservation');
const date = document.createElement('select');
date.id = date.name = 'date_reservation';
date.required = true;
dateInitiale.replaceWith(date);
mois.parentElement.hidden = false;
mois.parentElement.className = 'field';
mois.value = dateInitiale.value.slice(0, 7) || mois.min;
mois.required = true;

function remplir(menu, titre, valeurs, selection) {
    menu.replaceChildren(new Option(titre, ''));
    for (const valeur of valeurs) {
        const texte = menu === date ? valeur.split('-').reverse().join('/') : valeur;
        menu.add(new Option(texte, valeur));
    }
    menu.value = valeurs.includes(selection) ? selection : '';
    menu.disabled = valeurs.length === 0;
}

// 2. Proposer de 1 à la capacité de la salle.
function afficherPlaces(capacite) {
    const ancien = document.getElementById('participants');
    const aide = document.getElementById('aide-places');
    aide.textContent = capacite ? 'Maximum : ' + capacite + ' personnes.' : 'Choisissez une salle.';

    // Pour une très grande salle, éviter une liste de milliers de nombres.
    const champ = document.createElement(capacite > 500 ? 'input' : 'select');
    champ.id = champ.name = 'participants';
    champ.required = true;
    if (capacite > 500) {
        champ.type = 'number';
        champ.min = 1;
        champ.max = capacite;
        if (Number(ancien.value) <= capacite) champ.value = ancien.value;
    } else {
        const places = [];
        for (let i = 1; i <= capacite; i++) places.push(String(i));
        remplir(champ, 'Choisir le nombre', places, ancien.value);
    }
    ancien.replaceWith(champ);
}

// 3. Afficher uniquement les équipements de la salle.
function changerSalle() {
    const infos = salle.selectedOptions[0].dataset;
    afficherPlaces(Number(infos.capacite || 0));
    const offres = (infos.equipements || '').split(' · ');
    for (const caseOption of cases) {
        caseOption.disabled = !offres.includes(caseOption.value);
        caseOption.parentElement.hidden = caseOption.disabled;
        if (caseOption.disabled) caseOption.checked = false;
    }
    actualiserTous();
    let aide = 'Choisissez les équipements souhaités.';
    if (!infos.equipements) aide = 'Aucun équipement proposé dans cette salle.';
    if (!salle.value) aide = 'Choisissez une salle pour voir ses équipements.';
    document.getElementById('aide-equipements').textContent = aide;
    chargerMois();
}

// 4. Les deux heures doivent appartenir à une même plage libre.
let calendrier = {};
let plages = [];
let demande = 0;

function afficherFins(choix) {
    const plage = plages.find(([a, b]) => a <= debut.value && debut.value < b);
    const fins = plage ? heures.filter(h => h > debut.value && h <= plage[1]) : [];
    remplir(fin, 'Choisir une heure', fins, choix);
    afficherPrix();
    document.getElementById('aide-fin').textContent = plage
        ? 'Fin possible jusqu’à ' + plage[1] + '.'
        : 'Choisissez une heure de début.';
}

function afficherDebuts(ancienDebut, ancienneFin) {
    plages = calendrier[date.value] || [];
    const debuts = heures.filter(h => plages.some(([a, b]) => a <= h && h < b));
    remplir(debut, 'Choisir une heure', debuts, ancienDebut);
    afficherFins(ancienneFin);
    envoyer.disabled = debut.disabled;
    document.getElementById('aide-debut').textContent = debuts.length
        ? 'Heure de Casablanca, par tranches de 15 minutes.'
        : 'Choisissez une date disponible.';
}

// 5. Chaque pas dans la liste complète des heures vaut 15 minutes.
function afficherPrix() {
    const bloc = document.getElementById('prix-reservation');
    const detail = document.getElementById('detail-prix');
    const total = document.getElementById('prix-total');
    const tarif = salle.selectedOptions[0].dataset.tarif;
    const tranches = heures.indexOf(fin.value) - heures.indexOf(debut.value);

    bloc.hidden = !salle.value || !debut.value || !fin.value || tranches <= 0;
    detail.textContent = '';
    total.textContent = '';
    if (bloc.hidden) return;
    if (!tarif) {
        total.textContent = 'Tarif non défini';
        return;
    }

    // Comme sur la facture, multiplier en centimes avant de convertir en MAD.
    const centimes = Number(tarif.replace('.', ''));
    const montant = tranches * centimes / 100;
    detail.textContent = tranches + ' × 15 min à ' + tarif.replace('.', ',') + ' MAD';
    total.textContent = montant.toLocaleString('fr-FR', {minimumFractionDigits: 2}) + ' MAD';
}

// 6. Charger une seule fois toutes les dates disponibles du mois.
async function chargerMois() {
    const numero = ++demande;
    const jour = numero === 1 ? dateInitiale.value : date.value;
    const ancienDebut = debut.value;
    const ancienneFin = fin.value;
    const aide = document.getElementById('aide-date');
    calendrier = {};
    remplir(date, 'Choisir une date', []);
    afficherDebuts();
    if (!salle.value || !mois.value || !mois.validity.valid) {
        aide.textContent = 'Choisissez une salle et un mois.';
        return;
    }

    aide.textContent = 'Vérification des disponibilités…';
    const parametres = new URLSearchParams({
        horaires: 1, salle: salle.value, mois: mois.value, edit: salle.form.elements.edit.value
    });
    try {
        const reponse = await fetch('client.php?' + parametres);
        if (!reponse.ok) throw new Error();
        const resultat = await reponse.json();
        if (numero !== demande) return; // Ignorer la réponse si le choix a changé.
        calendrier = resultat;
        const jours = Object.keys(calendrier);
        remplir(date, 'Choisir une date', jours, jour);
        afficherDebuts(ancienDebut, ancienneFin);
        aide.textContent = jours.length ? 'Seuls les jours disponibles sont affichés.' : 'Aucun jour libre. Choisissez un autre mois.';
    } catch {
        if (numero === demande) aide.textContent = 'Calendrier indisponible. Rechargez la page.';
    }
}

salle.onchange = changerSalle;
mois.onchange = chargerMois;
date.onchange = () => afficherDebuts(debut.value, fin.value);
debut.onchange = () => afficherFins(fin.value);
fin.onchange = afficherPrix;
changerSalle();
window.addEventListener('pageshow', event => {
    if (event.persisted) changerSalle();
});
