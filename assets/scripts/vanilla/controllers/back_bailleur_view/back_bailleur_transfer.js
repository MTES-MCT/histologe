// Panel de transfert des signalements d'un bailleur : filtre la liste des bailleurs sur le territoire sélectionné
const territorySelect = document.querySelector('[data-transfer-territory-select]');
const bailleurSelect = document.querySelector('[data-transfer-bailleur-select]');

if (territorySelect && bailleurSelect) {
  const allBailleurOptions = Array.from(bailleurSelect.options);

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

  territorySelect.addEventListener('change', filterBailleurs);
  filterBailleurs();
}
