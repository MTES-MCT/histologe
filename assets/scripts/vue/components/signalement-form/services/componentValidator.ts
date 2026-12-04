import formStore from '../store'
import { isValidPhoneNumber } from 'libphonenumber-js'
import { FRENCH_PHONE_EXAMPLE, getInvalidPhoneMessage, getPhoneExample } from './phoneExample'
import { variableTester } from '../../common/utils/variableTester'

export const componentValidator = {
  validate (component: any, checkRequired: boolean = true) {
    const componentSlug: string = component.slug
    const value = formStore.data[componentSlug]
    if (!formStore.shouldShowField(component)) {
      return
    }
    let regexPattern
    // s'il y a une valeur, on vérifie si un pattern est requis (ou si c'est un type email)
    if (variableTester.isNotEmpty(value) && component.type === 'SignalementFormEmailfield') {
      // proche du mode strict du back : pas de ':' (ex : "mailto:"), pas de point en début/fin ou doublé,
      // labels de domaine ne commençant ni ne finissant par '-' ou '.' (ex : "@.gmail.com")
      regexPattern = /^[A-Za-z0-9!#$%&'*+/=?^_`{|}~-]+(\.[A-Za-z0-9!#$%&'*+/=?^_`{|}~-]+)*@([A-Za-z0-9]([A-Za-z0-9-]*[A-Za-z0-9])?\.)+[A-Za-z]{2,}$/
    } else if (variableTester.isNotEmpty(value) && component.validate?.pattern !== undefined) {
      regexPattern = new RegExp(component.validate.pattern)
    }
    if (regexPattern !== undefined) {
      if (!regexPattern.test(value)) {
        formStore.validationErrors[componentSlug] = component.validate?.patternMessage ?? 'Format invalide'
      }
    }

    if (variableTester.isNotEmpty(value) && component.type === 'SignalementFormPhonefield') {
      const countryCode = formStore.data[componentSlug + '_countrycode'].split(':')[0]
      if (!isValidPhoneNumber(value, countryCode)) {
        formStore.validationErrors[componentSlug] = getInvalidPhoneMessage(countryCode)
      }

      const valueTelSecond = formStore.data[componentSlug + '_secondaire']
      if (variableTester.isNotEmpty(valueTelSecond)) {
        const countryCodeSecond = formStore.data[componentSlug + '_secondaire_countrycode'].split(':')[0]
        if (!isValidPhoneNumber(valueTelSecond, countryCodeSecond)) {
          formStore.validationErrors[componentSlug + '_secondaire'] = getInvalidPhoneMessage(countryCodeSecond)
        }
      }
    }

    // la validation d'adresse contrôle surtout des champs requis
    if (checkRequired && component.type === 'SignalementFormAddress') {
      this.validateAddress(component)
    }

    if (variableTester.isNotEmpty(value) && component.type === 'SignalementFormDate') {
      if (component.validate?.max === 'today'){
        if (Date.parse(value) >= Date.now()){
          formStore.validationErrors[componentSlug] = component.validate?.maxMessage ?? 'Saisir une date passée, exemple : 14/07/1985.'
        }
      }
      if (component.validate?.min !== undefined) {
        if (Date.parse(value) < Date.parse(component.validate.min)) {
          formStore.validationErrors[componentSlug] = component.validate?.minMessage ?? 'Saisir une date valide, exemple : 14/07/1985.'
        }
      }
    }

    if (variableTester.isNotEmpty(value) && component.validate?.maxLength !== undefined) {
      if (value.length > component.validate?.maxLength) {
        const maxLength: string = component.validate?.maxLength.toString()
        formStore.validationErrors[componentSlug] = 'Saisir ' + maxLength + ' caractères maximum.'
      }
    }

    if (variableTester.isNotEmpty(value) && component.validate?.expression) {
      let isValid = false
      try {
        const data = formStore.data
        const safeExpression = component.validate.expression.replace(/formStore\.data/g, 'data')
        isValid = eval(safeExpression)
      } catch (e) {
        isValid = false
      }

      if (!isValid) {
        let expressionMessage: string = component.validate.expressionMessage ?? 'Valeur incorrecte.'
        // Adaptation du message d'erreur pour le champ téléphone : on remplace l'exemple français par un exemple du pays sélectionné
        if (component.type === 'SignalementFormPhonefield') {
          const countryCode = formStore.data[componentSlug + '_countrycode'].split(':')[0]
          expressionMessage = expressionMessage.replace(FRENCH_PHONE_EXAMPLE, getPhoneExample(countryCode))
        }
        formStore.validationErrors[componentSlug] = expressionMessage
      }
    }
  },

  validateAddress (component: any) {
    const componentSlug: string = component.slug
    const validationError = 'Veuillez renseigner et sélectionner l\'adresse du logement.'
    // si le composant est requis et que tous les champs sont vides, on affiche l'erreur sur le champ de recherche
    if (
      (component.validate === undefined || component.validate.required !== false) &&
      (variableTester.isEmpty(formStore.data[componentSlug])) &&
      (variableTester.isEmpty(formStore.data[componentSlug + '_detail_numero'])) &&
      (variableTester.isEmpty(formStore.data[componentSlug + '_detail_code_postal'])) &&
      (variableTester.isEmpty(formStore.data[componentSlug + '_detail_commune']))
    ) {
      formStore.validationErrors[componentSlug] = validationError

    // il y a eu une édition manuelle : on vérifie tous les sous-champs
    } else if (formStore.data[componentSlug + '_detail_manual'] !== 0 && formStore.data[componentSlug + '_detail_manual'] !== undefined) {
      const addressDetailNumero = formStore.data[componentSlug + '_detail_numero']
      if (variableTester.isEmpty(addressDetailNumero)) {
        formStore.validationErrors[componentSlug + '_detail_numero'] = 'Veuillez renseigner l\'adresse du logement.'
      } else {
        const regexPattern = /^[0-9]*$/
        if (regexPattern.test(addressDetailNumero) || addressDetailNumero.length < 6 || addressDetailNumero.length > 100) {
          formStore.validationErrors[componentSlug + '_detail_numero'] = 'Saisir le numéro et la voie, exemple : 12 rue de la Paix.'
        }
      }

      if (variableTester.isEmpty(formStore.data[componentSlug + '_detail_code_postal'])) {
        formStore.validationErrors[componentSlug + '_detail_code_postal'] = 'Veuillez renseigner le code postal du logement.'

      // vérification du code postal
      } else if (!/^\d{5}$/.test(formStore.data[componentSlug + '_detail_code_postal'])) {
        formStore.validationErrors[componentSlug + '_detail_code_postal'] = 'Saisir un code postal à 5 chiffres, exemple : 75011.'
      }

      const addressDetailCommune = formStore.data[componentSlug + '_detail_commune']
      if (variableTester.isEmpty(addressDetailCommune)) {
        formStore.validationErrors[componentSlug + '_detail_commune'] = 'Veuillez renseigner la commune du logement.'
      } else {
        // en bdd on peut mettre jusqu'à 100 caractères pour le nom de la commune, mais l'API BAN crash au-dessus de 200 caractères
        // et le nom de commune le plus long de France est Saint-Remy-en-Bouzemont-Saint-Genest-et-Isson (45 caractères)
        if (addressDetailCommune.length > 95) {
          formStore.validationErrors[componentSlug + '_detail_commune'] = 'Saisir une commune de 95 caractères maximum.'
        }
      }

      // sélection obligatoire du bâtiment si maison ou appartement
      if (
        formStore.data.type_logement_nature !== 'autre' &&
        !formStore.data[componentSlug + '_detail_rnb_id'] &&
        !formStore.data[componentSlug + '_detail_no_building_found']
      ) {
        formStore.validationErrors[componentSlug + '_detail_rnb_id'] = 'Veuillez sélectionner le bâtiment correspondant au logement.'
      }
    }
  }
}
