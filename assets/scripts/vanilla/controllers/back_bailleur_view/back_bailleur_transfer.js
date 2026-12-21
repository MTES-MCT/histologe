// Panel de transfert des signalements d'un bailleur : filtre la liste des bailleurs sur le territoire sélectionné
// et affiche le nombre de signalements concernés
const territorySelect = document.querySelector('[data-transfer-territory-select]');
const bailleurSelect = document.querySelector('[data-transfer-bailleur-select]');

if (territorySelect && bailleurSelect) {
  const allBailleurOptions = Array.from(bailleurSelect.options);
  const countElements = document.querySelectorAll('[data-transfer-count-territory]');

  function filterBailleurs() {
    const selectedTerritoryId = territorySelect.value;
    const selectedBailleurId = bailleurSelect.value;
    bailleurSelect.innerHTML = '';

    allBailleurOptions.forEach((option) => {
      const territoryIds = (option.dataset.territoryIds || '').split(',');
      if (option.value === '' || territoryIds.includes(selectedTerritoryId)) {
        bailleurSelect.appendChild(option.cloneNode(true));
      }
    });

    // Conserve le bailleur choisi s'il est toujours présent sur le territoire
    bailleurSelect.value = selectedBailleurId;
    if (bailleurSelect.value !== selectedBailleurId) {
      bailleurSelect.value = '';
    }
    bailleurSelect.disabled = selectedTerritoryId === '';
  }

  function displayCount() {
    countElements.forEach((element) => {
      element.classList.toggle(
        'fr-hidden',
        element.dataset.transferCountTerritory !== territorySelect.value
      );
    });
  }

  territorySelect.addEventListener('change', () => {
    filterBailleurs();
    displayCount();
  });
  filterBailleurs();
  displayCount();
}
