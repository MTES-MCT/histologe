import {
  disableHeaderAndFooterButtonOfModal,
  enableHeaderAndFooterButtonOfModal,
} from '../../services/ui/modales_helper.js';

import { attacheAutocompleteAddressEvents } from '../../services/component/component_search_address.js';
import { initComponentAddress } from '../../services/component/component_search_address.js';
attacheAutocompleteAddressEvents();
if (document.querySelector('#coordonnees_bailleur_adresseCompleteProprio')) {
  initComponentAddress('#coordonnees_bailleur_adresseCompleteProprio');
}
if (document.querySelector('#coordonnees_agence_adresseCompleteAgence')) {
  initComponentAddress('#coordonnees_agence_adresseCompleteAgence');
}

const fieldsetVisitorType = document?.querySelector('#fieldset-visitor-type');
if (fieldsetVisitorType) {
  document
    .querySelectorAll('#radio-visitor-type-occupant, #radio-visitor-type-declarant')
    .forEach((element) => {
      element.addEventListener('change', () => {
        refreshLoginFields();
      });
    });

  function refreshLoginFields() {
    const listVisibleOccupant = document.querySelectorAll('.visible-if-occupant');
    const listVisibleDeclarant = document.querySelectorAll('.visible-if-declarant');
    if (document.querySelector('#radio-visitor-type-occupant').checked) {
      listVisibleOccupant.forEach((element) => {
        element.classList.remove('fr-hidden');
      });
      listVisibleDeclarant.forEach((element) => {
        element.classList.add('fr-hidden');
      });
    } else {
      listVisibleOccupant.forEach((element) => {
        element.classList.add('fr-hidden');
      });
      listVisibleDeclarant.forEach((element) => {
        element.classList.remove('fr-hidden');
      });
    }
  }
}

const modalUploadFiles = document?.querySelector('#fr-modal-upload-files-usager');
if (modalUploadFiles) {
  const uploadedFilesForm = document.querySelector('#uploaded-file-form');
  const uploadedFilesList = document.querySelector('#uploaded-files-list');
  const dropArea = document.querySelector('.modal-upload-drop-section');
  const listContainer = document.querySelector('.modal-upload-list');
  const fileSelector = document.querySelector('.modal-upload-files-selector');
  const fileSelectorInput = document.querySelector('.modal-upload-files-selector-input');
  const addFileRoute = modalUploadFiles.dataset.addFileRoute;
  const addFileToken = modalUploadFiles.dataset.addFileToken;
  const deleteTmpFileRoute = modalUploadFiles.dataset.deleteTmpFileRoute;
  const deleteTmpFileToken = modalUploadFiles.dataset.deleteTmpFileToken;
  const selectTypeSituationToClone = document.querySelector('#select-type-situation-to-clone');
  const editFileRoute = modalUploadFiles.dataset.editFileRoute;
  const editFileToken = modalUploadFiles.dataset.editFileToken;
  const btnValidate = document.querySelector('#btn-validate-modal-upload-files');
  const ancre = document.querySelector('#modal-upload-file-dynamic-content');
  let nbFilesProccessing = 0;

  fileSelector.onclick = () => fileSelectorInput.click();
  fileSelectorInput.onchange = () => {
    [...fileSelectorInput.files].forEach((file) => {
      if (typeValidation(file)) {
        uploadFile(file);
      }
    });
    ancre.scrollIntoView({ block: 'start' });
  };

  dropArea.ondragover = (e) => {
    e.preventDefault();
    [...e.dataTransfer.items].forEach(() => {
      dropArea.classList.add('drag-over-effect');
    });
  };

  dropArea.ondragleave = () => {
    dropArea.classList.remove('drag-over-effect');
  };

  dropArea.ondrop = (e) => {
    e.preventDefault();
    dropArea.classList.remove('drag-over-effect');
    if (e.dataTransfer.items) {
      [...e.dataTransfer.items].forEach((item) => {
        if (item.kind === 'file') {
          const file = item.getAsFile();
          if (typeValidation(file)) {
            uploadFile(file);
          }
        }
      });
    } else {
      [...e.dataTransfer.files].forEach((file) => {
        if (typeValidation(file)) {
          uploadFile(file);
        }
      });
    }
    ancre.scrollIntoView({ block: 'start' });
  };

  function typeValidation(file) {
    const acceptedType = fileSelectorInput.getAttribute('accept');
    const acceptedTypes = acceptedType.split(',').map((type) => type.trim());
    if (acceptedTypes.includes(file.type)) {
      return true;
    }
    const notice = document.createElement('div');
    notice.classList.add('fr-notice', 'fr-notice--alert', 'fr-mb-5v');

    const container = document.createElement('div');
    container.classList.add('fr-container');

    const body = document.createElement('div');
    body.classList.add('fr-notice__body');

    const p = document.createElement('p');

    const span = document.createElement('span');
    span.classList.add('fr-notice__desc');
    span.textContent =
      "Impossible d'ajouter le fichier " +
      file.name +
      " car le format n'est pas pris en charge. Veuillez sélectionner un fichier au format " +
      modalUploadFiles.dataset.acceptedExtensions +
      '.';

    p.appendChild(span);
    body.appendChild(p);
    container.appendChild(body);
    notice.appendChild(container);

    listContainer.prepend(notice);

    return false;
  }

  function uploadFile(file) {
    nbFilesProccessing++;
    disableHeaderAndFooterButtonOfModal(modalUploadFiles);

    const div = document.createElement('div');
    div.classList.add(
      'fr-grid-row',
      'fr-grid-row--gutters',
      'fr-grid-row--middle',
      'fr-mb-2w',
      'modal-upload-list-item'
    );
    div.innerHTML = initInnerHtml(file);
    div.querySelector('.name').textContent = file.name;
    const btnDeleteTmpFile = div.querySelector('a.delete-tmp-file');
    addEventListenerDeleteTmpFile(btnDeleteTmpFile);
    listContainer.prepend(div);
    const http = new XMLHttpRequest();
    const data = new FormData();
    data.append('signalement-add-file[]', file);
    data.append('_token', addFileToken);
    http.upload.onprogress = (e) => {
      const percentComplete = (e.loaded / e.total) * 100;
      div.querySelectorAll('span')[0].style.width = percentComplete + '%';
      div.querySelectorAll('span')[1].innerHTML = Math.round(percentComplete) + '%';
    };
    http.onreadystatechange = function () {
      if (this.readyState === XMLHttpRequest.DONE) {
        nbFilesProccessing--;
        if (nbFilesProccessing <= 0) {
          nbFilesProccessing = 0;
          enableHeaderAndFooterButtonOfModal(modalUploadFiles);
        }
        const response = JSON.parse(this.response);
        if (this.status === 200) {
          modalUploadFiles.dataset.hasChanges = true;
          let clone;
          clone = selectTypeSituationToClone.cloneNode(true);
          clone.id = 'select-type-' + response.response;
          clone.dataset.fileId = response.response;
          if (clone.querySelectorAll('option').length === 1) {
            clone.remove();
          } else {
            div.querySelector('.select-container').appendChild(clone);
            addEventListenerSelectTypeDesordre(clone);
          }
          btnDeleteTmpFile.href = btnDeleteTmpFile.href + '?file_id=' + response.response;
          btnDeleteTmpFile.classList.remove('fr-hidden', 'delete-html');
          addHtmlFile(file, response);
        } else {
          div.querySelector('.file-error').innerHTML =
            '<div class="fr-notice fr-notice--alert"><div class="fr-container"><div class="fr-notice__body"><p><span class="fr-notice__title">' +
            response.response +
            '</span></p></div></div></div>';
          btnDeleteTmpFile.classList.remove('fr-hidden');
        }
      }
    };
    http.open('POST', addFileRoute, true);
    http.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
    http.send(data);
  }

  function addHtmlFile(file, response) {
    if (uploadedFilesList) {
      const div = document.createElement('div');
      div.id = 'uploaded-file-' + response.response;
      div.classList.add('fr-grid-row', 'fr-grid-row--middle', 'fr-mb-2v');
      const divTitre = document.createElement('div');
      divTitre.classList.add('fr-col-9');
      const textNode = document.createTextNode(file.name);
      divTitre.appendChild(textNode);
      div.appendChild(divTitre);
      const divButton = document.createElement('div');
      divButton.classList.add('fr-col-3', 'fr-text--right');
      const deleteFileLink = document.createElement('a');
      deleteFileLink.href = deleteTmpFileRoute + '?file_id=' + response.response;
      deleteFileLink.classList.add(
        'uploaded-file-delete',
        'fr-ml-2v',
        'fr-btn',
        'fr-btn--tertiary',
        'fr-btn--icon-left',
        'fr-icon-delete-line'
      );
      deleteFileLink.title = 'Supprimer';
      deleteFileLink.innerHTML = 'Supprimer';
      divButton.appendChild(deleteFileLink);
      div.appendChild(divButton);
      uploadedFilesList.appendChild(div);
      deleteFileLink.addEventListener('click', (e) => {
        e.preventDefault();
        deleteFileLink.style.display = 'none';
        fetch(deleteFileLink.href, {
          method: 'DELETE',
          body: new URLSearchParams({ _token: deleteTmpFileToken }),
        })
          .then((response) => response.json())
          .then((data) => {
            div.querySelectorAll('.file-error').forEach((errorEl) => errorEl.remove());
            if (data.success) {
              document.getElementById('uploaded-file-' + data.fileId).remove();
            } else {
              deleteFileLink.style.display = '';
              div.insertAdjacentHTML(
                'beforeend',
                '<div class="fr-notice fr-notice--alert"><div class="fr-container"><div class="fr-notice__body"><p><span class="fr-notice__title">Une erreur est survenue lors de la suppression du fichier.</span></p></div></div></div>'
              );
            }
          })
          .catch(() => {
            deleteFileLink.style.display = '';
            div.querySelectorAll('.file-error').forEach((errorEl) => errorEl.remove());
            div.insertAdjacentHTML(
              'beforeend',
              '<div class="fr-notice fr-notice--alert"><div class="fr-container"><div class="fr-notice__body"><p><span class="fr-notice__title">Une erreur est survenue lors de la suppression du fichier.</span></p></div></div></div>'
            );
          });
      });
    }
  }

  function initInnerHtml(file) {
    let innerHTML = '<div class="fr-col-12 file-error"></div>';
    if (file.type == 'image/jpeg' || file.type == 'image/png' || file.type == 'image/gif') {
      innerHTML += `
            <div class="fr-col-2">
                <img class="fr-content-media__img" src="${URL.createObjectURL(file)}">
            </div>
            <div class="fr-col-6">`;
    } else {
      innerHTML += '<div class="fr-col-8">';
    }
    innerHTML += `
            <div class="file-name">
                <div class="name"></div>
            </div>
            <div class="file-progress">
                <span></span>
            </div>
            <div class="file-size">
                <div class="size">${(file.size / (1024 * 1024)).toFixed(2)} MB</div>
                <span>0%</span>
            </div>
        </div>
        `;
    innerHTML += '<div class="fr-col-3 select-container"></div>';
    innerHTML += `<div class="fr-col-1">
            <a href="${deleteTmpFileRoute}" title="Supprimer" class="fr-btn fr-btn--sm fr-btn--secondary fr-background--white fr-fi-delete-line fr-hidden delete-tmp-file delete-html"></a>         
        </div>
        `;
    return innerHTML;
  }

  function addEventListenerSelectTypeDesordre(select) {
    select.addEventListener('change', function () {
      const selectField = this;
      const http = new XMLHttpRequest();
      const data = new FormData();
      data.append('file_id', selectField.dataset.fileId);
      data.append('documentType', selectField.value);
      data.append('_token', editFileToken);
      http.onreadystatechange = function () {
        if (this.readyState === XMLHttpRequest.DONE) {
          const response = JSON.parse(this.response);
          const parent = selectField.closest('.modal-upload-list-item');
          if (this.status === 200) {
            parent.querySelector('.file-error').innerHTML = '';
          } else {
            parent.querySelector('.file-error').innerHTML =
              '<div class="fr-notice fr-notice--alert"><div class="fr-container"><div class="fr-notice__body"><p><span class="fr-notice__title">' +
              response.response +
              '</span></p></div></div></div>';
          }
        }
      };
      http.open('POST', editFileRoute, true);
      http.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
      http.send(data);
    });
  }

  function addEventListenerDeleteTmpFile(button) {
    button.addEventListener('click', (e) => {
      e.preventDefault();
      button.setAttribute('disabled', '');
      if (button.classList.contains('delete-html')) {
        button.closest('.fr-grid-row').remove();
        return true;
      }
      fetch(button.href, {
        method: 'DELETE',
        body: new URLSearchParams({ _token: deleteTmpFileToken }),
      })
        .then((response) => response.json())
        .then((data) => {
          if (data.success) {
            button.closest('.fr-grid-row').remove();
            document.querySelector('#uploaded-file-' + data.fileId)?.remove();
          } else {
            button.removeAttribute('disabled');
          }
        });
    });
  }

  modalUploadFiles.addEventListener('dsfr.conceal', () => {
    if (
      modalUploadFiles.dataset.validated === 'true' &&
      modalUploadFiles.dataset.hasChanges === 'true'
    ) {
      return true;
    }
    document.querySelectorAll('a.delete-tmp-file').forEach((button) => {
      button.click();
    });
    modalUploadFiles.dataset.hasChanges = false;
  });

  modalUploadFiles.addEventListener('dsfr.disclose', () => {
    nbFilesProccessing = 0;
    listContainer.innerHTML = '';
    modalUploadFiles.dataset.validated = false;
    modalUploadFiles.dataset.hasChanges = false;
  });

  btnValidate.addEventListener('click', () => {
    if (uploadedFilesForm) {
      uploadedFilesForm.querySelectorAll('input[name="form[file][]"]').forEach((input) => {
        input.remove();
      });
      const filesToAdd = modalUploadFiles.querySelectorAll('.select-container select');
      if (filesToAdd.length > 0) {
        filesToAdd.forEach((select) => {
          const inputFileId = document.createElement('input');
          inputFileId.type = 'hidden';
          inputFileId.name = 'form[file][]';
          inputFileId.value = select.dataset.fileId;
          uploadedFilesForm.appendChild(inputFileId);
        });
        uploadedFilesForm.submit();
      }
    }

    modalUploadFiles.dataset.validated = true;
  });
}

document.addEventListener('DOMContentLoaded', function () {
  if (window.location.hash) {
    const elmnt = document.getElementById(window.location.hash.substring(1));
    elmnt?.scrollIntoView({ behavior: 'instant' });
  }
});
const closeNoticeButtons = document.querySelectorAll('button[name="closeNotice"]');
closeNoticeButtons.forEach((button) => {
  button.addEventListener('click', function () {
    const notice = this.parentNode.parentNode.parentNode;
    notice.parentNode.removeChild(notice);
  });
});

const infoProcedureAssuranceContactee = document.querySelector(
  '#procedure_assurance_infoProcedureAssuranceContactee'
);
if (infoProcedureAssuranceContactee) {
  const radioButtonsAssuranceContactee = document.querySelectorAll(
    'input[name="procedure_assurance[infoProcedureAssuranceContactee]"]'
  );
  const infoProcedureReponseAssurance = document.querySelector(
    '#procedure_assurance_infoProcedureReponseAssurance'
  ).parentNode;
  const toggleReponseAssurance = () => {
    const checkedRadio = document.querySelector(
      'input[name="procedure_assurance[infoProcedureAssuranceContactee]"]:checked'
    );
    if (checkedRadio && checkedRadio.value === 'oui') {
      infoProcedureReponseAssurance.classList.remove('fr-hidden');
    } else {
      infoProcedureReponseAssurance.classList.add('fr-hidden');
      document.querySelector('#procedure_assurance_infoProcedureReponseAssurance').value = '';
    }
  };

  radioButtonsAssuranceContactee.forEach((radio) => {
    radio.addEventListener('change', toggleReponseAssurance);
  });

  toggleReponseAssurance();
}

const fieldsetBailleurClotureProcedureReponse = document?.querySelector(
  '#bailleur_cloture_procedure_reponse'
);
if (fieldsetBailleurClotureProcedureReponse) {
  document
    .querySelectorAll('#bailleur_cloture_procedure_reponse input[type="radio"]')
    .forEach((element) => {
      element.addEventListener('change', () => {
        refreshBailleurClotureProcedurePrecision();
      });
    });

  function refreshBailleurClotureProcedurePrecision() {
    const containerBailleurClotureProcedurePrecision = document
      .querySelector('#bailleur_cloture_procedure_description')
      .closest('.fr-fieldset__element');
    if (document.querySelector('#bailleur_cloture_procedure_reponse_1').checked) {
      containerBailleurClotureProcedurePrecision.classList.remove('fr-hidden');
    } else {
      containerBailleurClotureProcedurePrecision.classList.add('fr-hidden');
      document.querySelector('#bailleur_cloture_procedure_reponse').value = '';
    }
  }
  refreshBailleurClotureProcedurePrecision();
}
