import * as Sentry from '@sentry/browser';
import { loadWindowWithLocalStorage } from '../../services/ui/list_filter_helper.js';
import { btnSignalementFileDeleteAddEventListeners } from '../../services/file/file_delete.js';
import { btnSignalementFileEditAddEventListeners } from '../../controllers/back_signalement_edit_file/back_signalement_edit_file.js';
import { initTinyMCE } from '../../services/form/form_helper.js';
import { initZipSelectionPhotos } from './zip_selection_photos.js';

/**
 * Réinitialise les tooltips DSFR dans un conteneur donné
 * @param {HTMLElement} container - Le conteneur dans lequel réinitialiser les tooltips
 */
function reinitDsfrTooltips(container) {
  if (!container) return;

  const tooltips = container.querySelectorAll('.fr-tooltip');

  tooltips.forEach((tooltip) => {
    const parent = tooltip.closest('.signalement-file-item, .fr-col-6');

    if (parent) {
      if (globalThis.dsfr && globalThis.dsfr.core && globalThis.dsfr.core.register) {
        globalThis.dsfr.core.register(parent);
      }
    }
  });
}

if (document?.querySelector('.fr-breadcrumb.can-fix')) {
  window.onscroll = function () {
    const yPos = window.scrollY;
    if (yPos > 150) {
      document?.querySelector('.fr-breadcrumb.can-fix').classList.add('fixed');
    } else {
      document?.querySelector('.fr-breadcrumb.can-fix').classList.remove('fixed');
    }
  };
}

const signalementView = document.getElementById('signalement-view');

signalementView?.addEventListener('click', (e) => {
  const button = e.target.closest('.open-panel-reinit-affectation');
  if (button) {
    document.querySelector('#panel-reinit-affectation .partner-nom').textContent =
      button.dataset.partnerNom;
    document.querySelector('form#form-reinit-affectation').action = button.dataset.action;
  }
});

document.querySelectorAll('.btn-list-all-photo-situation').forEach((button) => {
  button.addEventListener('click', (e) => {
    e.preventDefault();
    button.setAttribute('disabled', 'disabled');
    button.textContent = 'Chargement...';
    const url = e.target.dataset.url;
    const context = e.target.dataset.context;

    fetch(url, { method: 'GET' }).then((response) => {
      if (response.ok) {
        response.json().then((data) => {
          // Cibler uniquement le container avec le bon contexte
          const container = document.querySelector(`.container-context-${context}`);

          if (container) {
            container.innerHTML = data.html;
            openPhotoAlbumAddEventListeners();
            btnSignalementFileEditAddEventListeners();
            btnSignalementFileDeleteAddEventListeners();

            const zipSelectionButton = document.getElementById('btn-enter-zip-selection');
            if (zipSelectionButton) {
              zipSelectionButton.disabled = false;
              zipSelectionButton.classList.remove('disabled');
              zipSelectionButton.removeAttribute('aria-disabled');
              zipSelectionButton.title = 'Choisir les photos à télécharger au format zip';
            }
            initZipSelectionPhotos();

            // Réinitialiser les tooltips DSFR
            reinitDsfrTooltips(container);
          }
        });
      }
    });
  });
});

openPhotoAlbumAddEventListeners();

// Les boutons .open-photo-album sont recréés lors du rechargement AJAX des vignettes,
// cette fonction doit donc être rappelée après chaque rechargement.
export function openPhotoAlbumAddEventListeners() {
  document?.querySelectorAll('.open-photo-album')?.forEach((btn) => {
    if (btn.dataset.albumBound) {
      return;
    }
    btn.dataset.albumBound = '1';
    const swipeId = btn.getAttribute('data-id');
    btn.addEventListeners('click touchdown', () => {
      document?.querySelectorAll('.photos-album')?.forEach((element) => {
        element.classList?.remove('fr-hidden');
        displayPhotoAlbum(swipeId);
      });
    });
  });
}

// L'album photo (#photos-album-container) est remplacé lors des rechargements AJAX :
// les écouteurs sont donc délégués à #signalement-view pour survivre au remplacement des boutons.
initPhotoAlbumListeners();

function getAlbumPhotoIds() {
  return Array.from(document.querySelectorAll('.photos-album-image-item')).map((element) =>
    Number(element.getAttribute('data-id'))
  );
}

function initPhotoAlbumListeners() {
  signalementView?.addEventListener('click', (e) => {
    const target = e.target;
    if (!(target instanceof Element)) {
      return;
    }

    if (target.closest('.photos-album-btn-close')) {
      document.querySelectorAll('.photos-album').forEach((element) => {
        element.classList.add('fr-hidden');
      });
      return;
    }

    const swipeBtn = target.closest('.photos-album-swipe');
    if (swipeBtn) {
      const swipeDirection = Number(swipeBtn.getAttribute('data-direction'));
      const photoIds = getAlbumPhotoIds();
      const currentElement = document.querySelector('.photos-album-image-item.loop-current');
      const currentId = currentElement ? Number(currentElement.getAttribute('data-id')) : null;
      let newIndex = photoIds.indexOf(currentId) + swipeDirection;
      if (newIndex < 0) {
        newIndex = photoIds.length - 1;
      }
      if (newIndex > photoIds.length - 1) {
        newIndex = 0;
      }
      displayPhotoAlbum(photoIds[newIndex]);
      return;
    }

    const editBtn = target.closest('.photos-album-main-btn-edit');
    if (editBtn) {
      const photoId = editBtn.dataset.id;
      editBtn.classList.add('fr-hidden');
      document
        .querySelector('.photos-album-list-btn-edit[data-id="' + photoId + '"]')
        ?.classList.remove('fr-hidden');
      return;
    }

    const rotateLeftBtn = target.closest('.photo-album-rotate-left-btn');
    if (rotateLeftBtn) {
      rotatePhotoAlbumImage(rotateLeftBtn.dataset.id, 'left');
      return;
    }

    const rotateRightBtn = target.closest('.photo-album-rotate-right-btn');
    if (rotateRightBtn) {
      rotatePhotoAlbumImage(rotateRightBtn.dataset.id, 'right');
      return;
    }

    const saveRotationBtn = target.closest('.photo-album-save-rotation');
    if (saveRotationBtn) {
      const photoId = saveRotationBtn.dataset.id;
      const rotate = document.querySelector('.photos-album-image[data-id="' + photoId + '"]')
        .dataset.rotate;
      const form = document.querySelector('#form-save-file-rotation');
      form.querySelector('input[name="rotate"]').value = rotate;
      form.action = saveRotationBtn.dataset.action;
      form.submit();
      return;
    }

    const zoomInBtn = target.closest('.photos-album-btn-zoom-in');
    if (zoomInBtn) {
      setZoom(zoomInBtn.dataset.id, true);
      return;
    }

    const zoomOutBtn = target.closest('.photos-album-btn-zoom-out');
    if (zoomOutBtn) {
      setZoom(zoomOutBtn.dataset.id, false);
    }
  });
}

const setZoom = (photoId, isZoomIn) => {
  const img = document.querySelector('.photos-album-image[data-id="' + photoId + '"]');
  let scale = parseFloat(img.dataset.scale) || 1;

  scale = isZoomIn ? Math.min(scale + 0.25, 4) : Math.max(scale - 0.25, 1);
  img.dataset.scale = scale;
  img.style.transformOrigin = 'left top';
  img.style.transform = `scale(${scale})`;

  // Center inside the scroll zone
  let parent = img.parentElement;
  parent.scrollLeft = (parent.scrollWidth - parent.clientWidth) / 2;
  parent.scrollTop = (parent.scrollHeight - parent.clientHeight) / 2;

  // correct transform scale with margin if necessary
  let newHeight = img.height * scale;
  let newWidth = img.width * scale;

  if (newHeight > parent.clientHeight && newWidth < parent.clientWidth) {
    let diffW = newWidth - img.width;
    img.style.marginLeft = '-' + diffW + 'px';
  }
  if (newHeight < parent.clientHeight && newWidth > parent.clientWidth) {
    let diffH = newHeight - img.height;
    img.style.marginTop = '-' + diffH + 'px';
  }
  if (scale == 1) {
    img.style.marginLeft = '0px';
    img.style.marginTop = '0px';
  }
};

const resetZoom = (photoId) => {
  const img = document.querySelector('.photos-album-image[data-id="' + photoId + '"]');
  const scale = 1;
  img.dataset.scale = scale;
  img.style.transform = `scale(${scale})`;
  img.style.marginLeft = '0px';
  img.style.marginTop = '0px';
  img.style.transformOrigin = 'center center';
};

const displayPhotoAlbum = (photoId) => {
  document
    ?.querySelector('.photos-album-main-btn-edit[data-id="' + photoId + '"]')
    ?.classList?.remove('fr-hidden');
  document
    ?.querySelector('.photos-album-list-btn-edit[data-id="' + photoId + '"]')
    ?.classList?.add('fr-hidden');

  document?.querySelectorAll('.photos-album-image-item.loop-current')?.forEach((element) => {
    element.classList?.remove('loop-current');
    element.classList?.add('fr-hidden');
  });
  document
    ?.querySelectorAll('.photos-album-image-item[data-id="' + photoId + '"]')
    ?.forEach((element) => {
      element.classList?.add('loop-current');
      element.classList?.remove('fr-hidden');
      document.querySelector('.photos-album-image[data-id="' + photoId + '"]').dataset.rotate = 1;
      rotatePhotoAlbumImage(photoId, 'left');
      resetZoom(photoId);
    });
};
const rotatePhotoAlbumImage = (photoId, direction) => {
  resetZoom(photoId);
  const imgElement = document.querySelector('.photos-album-image[data-id="' + photoId + '"]');
  const parentElement = imgElement.parentElement;

  imgElement.dataset.rotate = parseInt(imgElement.dataset.rotate) + (direction === 'left' ? -1 : 1);
  if (imgElement.dataset.rotate > 3 || imgElement.dataset.rotate < -3) {
    imgElement.dataset.rotate = 0;
  }
  let rotation = 0;
  rotation += parseInt(imgElement.dataset.rotate) * 90;
  imgElement.style.transform = `rotate(${rotation}deg)`;
  if (rotation % 180 !== 0) {
    imgElement.style.width = parentElement.clientHeight + 'px';
    imgElement.style.height = parentElement.clientWidth + 'px';
  } else {
    imgElement.style.width = parentElement.clientWidth + 'px';
    imgElement.style.height = parentElement.clientHeight + 'px';
  }
  if (imgElement.dataset.rotate !== '0') {
    document
      .querySelector('.photo-album-save-rotation[data-id="' + photoId + '"]')
      .removeAttribute('disabled');
  } else {
    document
      .querySelector('.photo-album-save-rotation[data-id="' + photoId + '"]')
      .setAttribute('disabled', 'disabled');
  }
};

loadWindowWithLocalStorage('click', '[data-filter-list-signalement]', 'back_link_signalement_view');

document.querySelectorAll('button[data-cloture-type]').forEach((button) => {
  button.addEventListener('click', (e) => {
    const element = e.target;
    if (element && element?.dataset) {
      document.getElementById('cloture_type').value = element.dataset.clotureType;
    }
  });
});

export function updateBtnAddSuiviForm() {
  const isVisibleForUsagerChoice = document.getElementById('add_suivi_isVisibleForUsager');
  const isVisibleForBailleurChoice = document.getElementById('add_suivi_isVisibleForBailleur');
  const signalementAddSuiviSubmitBtn = document.getElementById('signalement-add-suivi-submit');
  if (isVisibleForUsagerChoice?.checked && isVisibleForBailleurChoice?.checked) {
    signalementAddSuiviSubmitBtn.textContent = "Envoyer le suivi à l'usager et au bailleur";
  } else if (isVisibleForUsagerChoice?.checked) {
    signalementAddSuiviSubmitBtn.textContent = "Envoyer le suivi à l'usager";
  } else if (isVisibleForBailleurChoice?.checked) {
    signalementAddSuiviSubmitBtn.textContent = 'Envoyer le suivi au bailleur';
  } else {
    signalementAddSuiviSubmitBtn.textContent = 'Enregistrer le suivi interne';
  }
}

['add_suivi_isVisibleForUsager', 'add_suivi_isVisibleForBailleur'].forEach((id) => {
  document?.getElementById(id)?.addEventListener('change', updateBtnAddSuiviForm);
});

initMarkActivityAsSeen();

// Le DSFR émet dsfr.disclose à chaque ouverture de l'onglet, y compris à l'affichage initial
//les suivis et notifications ne sont marqués comme vus que lorsque l'onglet est réellement affiché.
function initMarkActivityAsSeen() {
  const activitePanel = document.getElementById('tabpanel-activite-panel');
  const url = activitePanel?.dataset.markAsSeenUrl;
  if (!url) {
    return;
  }

  let isMarkedAsSeen = false;
  let isPending = false;
  activitePanel.addEventListener('dsfr.disclose', async (event) => {
    if (event.target !== activitePanel || isMarkedAsSeen || isPending) {
      return;
    }
    isPending = true;
    try {
      const response = await fetch(url, {
        method: 'POST',
        body: new URLSearchParams({ _token: activitePanel.dataset.markAsSeenToken }),
      });
      if (!response.ok || response.redirected) {
        throw new Error(`Erreur HTTP ${response.status} lors du marquage de l'activité`);
      }
      const { notificationCount } = await response.json();
      document.querySelectorAll('.notification-icon .notification-count').forEach((counter) => {
        counter.textContent = `(${notificationCount})`;
        counter.classList.toggle('fr-hidden', notificationCount === 0);
      });
      document.querySelectorAll('.notification-icon .notification-badge').forEach((badge) => {
        badge.classList.toggle('fr-hidden', notificationCount === 0);
      });
      isMarkedAsSeen = true;
    } catch (error) {
      Sentry.captureException(error);
    } finally {
      isPending = false;
    }
  });
}

document
  ?.getElementById('fr-modal-historique-affectation')
  ?.addEventListener('dsfr.disclose', (event) => {
    const signalementId = event.target.dataset.signalementId;

    document?.querySelectorAll('#signalement-historique-affectation-loader-row').forEach((el) => {
      el.classList.toggle('fr-hidden');
    });

    if (!signalementId) {
      console.warn('Aucun signalementId trouvé');
      return;
    }

    fetch('/bo/history/signalement/' + signalementId + '/affectations', {
      method: 'GET',
    })
      .then((response) => response.json())
      .then((data) => {
        if (data.historyEntries) {
          if (data.historyEntries.length === 0) {
            const loadingMessage = document.getElementById(
              'fr-modal-historique-affectation-loading-message'
            );
            loadingMessage.textContent = "Il n'y a pas d'historique pour ce signalement";
            loadingMessage.classList.remove('fr-hidden');
          } else {
            const historyEntries = data.historyEntries;
            const loadingMessage = document.getElementById(
              'fr-modal-historique-affectation-loading-message'
            );
            loadingMessage.classList.add('fr-hidden');
            const modalContent = document.getElementById('fr-modal-historique-affectation-content');
            modalContent.innerHTML = '';

            for (const [partner, partnerData] of Object.entries(historyEntries)) {
              const partnerTitle = document.createElement('h3');
              partnerTitle.classList.add('fr-h6');
              partnerTitle.textContent = partner;
              if (partnerData.statutLabel) {
                const statutBadge = document.createElement('span');
                statutBadge.classList.add(
                  'fr-badge',
                  'fr-badge--sm',
                  'fr-badge--no-icon',
                  'fr-ml-2v'
                );
                if (partnerData.badgeClass) {
                  partnerData.badgeClass
                    .split(' ')
                    .forEach((cls) => statutBadge.classList.add(cls));
                }
                statutBadge.textContent = partnerData.statutLabel;
                partnerTitle.appendChild(statutBadge);
              }
              modalContent.appendChild(partnerTitle);

              const list = document.createElement('ul');
              partnerData.events.forEach((event) => {
                const item = document.createElement('li');
                if (!event.Date) {
                  item.textContent = event.Action;
                } else {
                  const dateObj = new Date(event.Date);
                  const formattedDate =
                    dateObj.toLocaleDateString('fr-FR', {
                      year: 'numeric',
                      month: '2-digit',
                      day: '2-digit',
                    }) +
                    ' à ' +
                    dateObj.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
                  item.textContent = `${formattedDate} - ${event.Action}`;
                }
                list.appendChild(item);
              });

              modalContent.appendChild(list);

              const separator = document.createElement('hr');
              separator.classList.add('hr--blue-france', 'fr-mt-4v');
              modalContent.appendChild(separator);
            }
          }
        } else {
          console.warn('Erreur de récupération des données :', data.response);
        }
      })
      .catch(function (err) {
        console.warn('Something went wrong.', err);
      });
  });

const submitModalDuplicateAddresses = document.getElementById(
  'btn-submit-modal-duplicate-addresses'
);
if (submitModalDuplicateAddresses) {
  submitModalDuplicateAddresses.addEventListener('click', function (event) {
    event.preventDefault();
    const urlToRedirect = this.dataset.url;
    const dismissCheckbox = document.getElementById('dismiss-modal-duplicate-addresses');
    if (dismissCheckbox && dismissCheckbox.checked) {
      this.setAttribute('disabled', 'disabled');
      const form = document.getElementById('form-modal-duplicate-addresses');
      const formData = new FormData(form);
      fetch(form.action, {
        method: 'POST',
        body: formData,
      }).then(() => {
        window.location.href = urlToRedirect;
      });
    } else {
      window.location.href = urlToRedirect;
    }
  });
}

signalementView?.addEventListener('click', (event) => {
  const btn = event.target.closest('.btn-edit-suivi');
  if (!btn) {
    return;
  }
  const url = btn.dataset.url;
  document.querySelector('#panel-edit-suivi button[type="submit"]').disabled = true;
  document.querySelector('#panel-edit-suivi-form-container').innerHTML = 'Chargement en cours...';
  fetch(url).then((response) => {
    if (response.ok) {
      response.json().then((response) => {
        document.querySelector('#panel-edit-suivi-form-container').innerHTML = response.content;
        tinymce.remove('#edit_suivi_description');
        initTinyMCE('#edit_suivi_description');
        window.dispatchEvent(new Event('refreshSearchCheckboxContainerEvent'));
        document.querySelector('#panel-edit-suivi button[type="submit"]').disabled = false;
      });
    } else {
      const content =
        '<div class="fr-notice fr-notice--alert"><div class="fr-container"><div class="fr-notice__body"><p><span class="fr-notice__title">Erreur</span><span class="fr-notice__desc">Une erreur s\'est produite. Veuillez actualiser la page.</span></p></div></div></div>';
      document.querySelector('#panel-edit-suivi-form-container').innerHTML = content;
    }
  });
});

document.addEventListener('click', (event) => {
  const btn = event.target.closest('.btn-edit-invariant-fiscal');
  if (!btn) {
    return;
  }
  const url = btn.dataset.urlGetInvariantList;
  document.querySelector('#panel-edit-invariant-fiscal .list-invariants').innerHTML =
    'Chargement en cours...';
  fetch(url).then((response) => {
    if (response.ok) {
      response.json().then((response) => {
        document.querySelector('#panel-edit-invariant-fiscal .list-invariants').innerHTML =
          response.html;
      });
    } else {
      const content =
        '<div class="fr-notice fr-notice--alert"><div class="fr-container"><div class="fr-notice__body"><p><span class="fr-notice__title">Erreur</span><span class="fr-notice__desc">Une erreur s\'est produite. Veuillez actualiser la page.</span></p></div></div></div>';
      document.querySelector('#panel-edit-invariant-fiscal .list-invariants').innerHTML = content;
    }
  });
});

const logementVacantPanel = document.querySelector('#panel-edit-logement-vacant');

logementVacantPanel?.addEventListener('change', (event) => {
  const radio = event.target.closest('input[name="logementVacant"]');
  if (!radio) return;

  const isVacant = radio.value === '1';
  document.getElementById('logement-vacant-warning')?.classList.toggle('fr-hidden', !isVacant);
  document
    .getElementById('logement-vacant-bailleur-warning')
    ?.classList.toggle('fr-hidden', !isVacant);

  // Reset DSFR error state when user makes a selection
  const fieldset = document.getElementById('logement-vacant-fieldset');
  fieldset?.classList.remove('fr-fieldset--error');
  document.getElementById('logement-vacant-fieldset-error')?.classList.add('fr-hidden');
});

logementVacantPanel?.querySelector('form')?.addEventListener('submit', (event) => {
  const fieldset = document.getElementById('logement-vacant-fieldset');
  if (!fieldset) return;

  const isChecked = fieldset.querySelector('input[name="logementVacant"]:checked');
  if (!isChecked) {
    event.preventDefault();
    fieldset.classList.add('fr-fieldset--error');
    document.getElementById('logement-vacant-fieldset-error')?.classList.remove('fr-hidden');
  }
});

export function clearProcedureEngageeForm() {
  const form = document.getElementById('panel-edit-procedure-engagee-form');
  if (!form) {
    return;
  }
  form.querySelectorAll('.search-checkbox-container input[type="checkbox"]').forEach((checkbox) => {
    checkbox.checked = false;
  });

  window.dispatchEvent(new Event('refreshSearchCheckboxContainerEvent'));

  const textarea = form.querySelector('textarea');
  if (textarea) {
    textarea.value = '';
    tinymce.get(textarea.id)?.setContent('');
  }
}

// Afficher / masquer une section (choix mémorisé par navigateur)
const getHiddenSectionStorageKey = (sectionId) => `hidden-section-${sectionId}`;

function applySectionVisibility(button, isHidden) {
  const section = document.getElementById(button.dataset.toggleSection);
  if (!section) return;

  const openedLabel = button.dataset.toggleSectionOpenedLabel || 'Masquer la section';
  const closedLabel = button.dataset.toggleSectionClosedLabel || 'Afficher la section';

  section.classList.toggle('fr-hidden', isHidden);
  button.setAttribute('aria-expanded', String(!isHidden));
  button.textContent = isHidden ? closedLabel : openedLabel;
  button.classList.toggle('fr-icon-eye-off-line', !isHidden);
  button.classList.toggle('fr-icon-eye-line', isHidden);
}

function initToggleSections() {
  document.querySelectorAll('[data-toggle-section]').forEach((button) => {
    let isHidden = false;
    try {
      isHidden =
        localStorage.getItem(getHiddenSectionStorageKey(button.dataset.toggleSection)) === '1';
    } catch {
      isHidden = false;
    }
    applySectionVisibility(button, isHidden);
  });
}

signalementView?.addEventListener('click', (event) => {
  const button = event.target.closest('[data-toggle-section]');
  if (!button) return;

  const isHidden = button.getAttribute('aria-expanded') === 'true';
  applySectionVisibility(button, isHidden);
  try {
    const storageKey = getHiddenSectionStorageKey(button.dataset.toggleSection);
    if (isHidden) {
      localStorage.setItem(storageKey, '1');
    } else {
      localStorage.removeItem(storageKey);
    }
  } catch {
    // localStorage indisponible : le choix ne sera simplement pas mémorisé
  }
});

initToggleSections();

// Le cadre "Bailleur, agence et syndic" est rechargé après l'édition des coordonnées du foyer :
// on réapplique alors l'état mémorisé
const bailleurAgenceSyndicContainer = document.getElementById(
  'signalement-bailleur-agence-syndic-container'
);
if (bailleurAgenceSyndicContainer) {
  new MutationObserver(initToggleSections).observe(bailleurAgenceSyndicContainer, {
    childList: true,
  });
}
