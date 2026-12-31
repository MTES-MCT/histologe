document.getElementById('table-list-results')?.addEventListener('click', (event) => {
  const btn = event.target.closest('.btn-delete-user-api-permission');
  if (btn) {
    document.querySelector('#user_api_permission_delete_form').action = btn.dataset.url;
    document.querySelector('#fr-modal-user-api-permission-delete-description').innerHTML =
      btn.dataset.description;
  }

  const regeneratePasswordBtn = event.target.closest('.btn-regenerate-user-api-password');
  if (regeneratePasswordBtn) {
    const form = document.querySelector('#user_api_regenerate_password_form');
    form.action = regeneratePasswordBtn.dataset.url;
    form.querySelector('#fr-modal-api-user-regenerate-password-token').value = regeneratePasswordBtn.dataset.token;
    document.querySelector('#fr-modal-api-user-regenerate-password-email').textContent = regeneratePasswordBtn.dataset.email;
  }

  const toggle = event.target.closest('.js-api-permission-toggle');
  if (toggle) {
    const cell = toggle.closest('td');
    if (!cell) {
      return;
    }
    const expanded = toggle.getAttribute('aria-expanded') === 'true';
    cell.querySelectorAll('.js-api-permission-extra').forEach((row) => {
      row.classList.toggle('fr-hidden', expanded);
    });
    toggle.setAttribute('aria-expanded', String(!expanded));
    toggle.textContent = expanded ? toggle.dataset.showLabel : toggle.dataset.hideLabel;
  }
});

const partnerSelect = document.querySelector('#user_api_permission_partner');
const territoryFilter = document.querySelector('#user_api_permission_territoryFilter');
if (partnerSelect) {
  const allPartnersOptions = Array.from(partnerSelect.options);

  function filterPartners() {
    const selectedTerritoryId = territoryFilter.value;
    partnerSelect.innerHTML = '';
    const emptyOption = allPartnersOptions.find((option) => option.value === '');
    partnerSelect.appendChild(emptyOption.cloneNode(true));

    allPartnersOptions.forEach((option) => {
      const territoryId = option.getAttribute('data-territoryid');
      if (!selectedTerritoryId || territoryId === selectedTerritoryId) {
        partnerSelect.appendChild(option.cloneNode(true));
      }
    });
  }
  territoryFilter.addEventListener('change', filterPartners);
  filterPartners();
}
