// Même bouton « Tous » pour le client et le propriétaire.
const tous = document.getElementById('tous-equipements');
const cases = document.querySelectorAll('.equipment-options input');

function actualiserTous() {
    const disponibles = document.querySelectorAll('.equipment-options input:enabled');
    const coches = document.querySelectorAll('.equipment-options input:enabled:checked');
    tous.parentElement.hidden = disponibles.length === 0;
    tous.checked = coches.length > 0 && coches.length === disponibles.length;
    tous.indeterminate = coches.length > 0 && !tous.checked;
}

tous.onchange = function () {
    for (const caseOption of cases) {
        if (!caseOption.disabled) caseOption.checked = tous.checked;
    }
};

for (const caseOption of cases) caseOption.onchange = actualiserTous;
actualiserTous();
