import { CountryCode, getExampleNumber } from 'libphonenumber-js'
import examples from 'libphonenumber-js/mobile/examples'
import { getCountryNameByCode } from '../countries'

// Exemple utilisé pour la France, y compris dans les messages des fichiers JSON de questions
export const FRENCH_PHONE_EXAMPLE = '0702030405'

/** Exemple de numéro au format national, sans espace ni ponctuation */
export function getPhoneExample (countryCode: CountryCode): string {
  if (countryCode === 'FR') {
    return FRENCH_PHONE_EXAMPLE
  }

  return getExampleNumber(countryCode, examples)?.formatNational().replace(/\D/g, '') ?? ''
}

export function getInvalidPhoneMessage (countryCode: CountryCode): string {
  const message = 'Veuillez renseigner un numéro de téléphone valide pour le pays sélectionné (' + getCountryNameByCode(countryCode) + ')'
  const example = getPhoneExample(countryCode)

  return example === '' ? message + '.' : message + ', exemple : ' + example + '.'
}
