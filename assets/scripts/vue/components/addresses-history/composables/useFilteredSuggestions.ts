import { computed, shallowRef, watch } from 'vue'
import { store } from './useAddressesHistoryStore'
import { useAddressesHistoryApi } from '../api'

const EPCI_PREFIX = 'EPCI : '

// Ids des adresses par zone, conservés pour la durée de la page (évite de recharger une zone déjà sélectionnée)
const zoneAddressIdsCache = new Map<number, Set<number>>()

/**
 * Suggestions d'adresses et de communes limitées par les filtres sélectionnés.
 * - Commune : les adresses suggérées sont celles de la commune (filtrage local ; ignoré pour un EPCI, non connu côté adresse)
 * - Zone (si `withZone`) : adresses et communes suggérées limitées à la zone. Les ids des adresses de la zone
 *   sont chargés à la sélection de la zone ; en attendant (ou en cas d'erreur), les suggestions ne sont pas limitées.
 */
export function useFilteredSuggestions(options: { withZone: boolean }) {
  const state = store.state
  const api = useAddressesHistoryApi(store.props)

  const selectedZoneId = computed<number | null>(() =>
    options.withZone && state.input.filters.zone ? Number(state.input.filters.zone) : null
  )

  const selectedCommune = computed<string | null>(() => {
    const commune = state.input.filters.communeOuEpci
    return commune && !commune.startsWith(EPCI_PREFIX) ? commune : null
  })

  const zoneAddressIds = shallowRef<Set<number> | null>(null)
  const loadingZoneAddresses = shallowRef(false)
  let abortController: AbortController | null = null

  const loadZoneAddressIds = async (zoneId: number | null): Promise<void> => {
    abortController?.abort()
    abortController = null
    zoneAddressIds.value = null
    loadingZoneAddresses.value = false

    if (zoneId === null || Number.isNaN(zoneId)) return

    const cached = zoneAddressIdsCache.get(zoneId)
    if (cached) {
      zoneAddressIds.value = cached
      return
    }

    const controller = new AbortController()
    abortController = controller
    loadingZoneAddresses.value = true
    try {
      const ids = new Set(await api.fetchZoneAddressIds(zoneId, { signal: controller.signal }))
      zoneAddressIdsCache.set(zoneId, ids)
      if (abortController === controller) {
        zoneAddressIds.value = ids
      }
    } catch (error) {
      if (abortController === controller) {
        console.error('Error loading zone addresses:', error)
      }
    } finally {
      if (abortController === controller) {
        loadingZoneAddresses.value = false
        abortController = null
      }
    }
  }

  if (options.withZone) {
    // Couvre tous les chemins de modification du filtre (sélection, URL au chargement, réinitialisation, retrait)
    watch(selectedZoneId, (zoneId) => loadZoneAddressIds(zoneId), { immediate: true })
  }

  // Zone sélectionnée et ses adresses chargées : sinon, pas de limitation par zone
  const isZoneFilterActive = computed(() => selectedZoneId.value !== null && zoneAddressIds.value !== null)

  const addressesInZone = computed(() => {
    const ids = zoneAddressIds.value
    if (!isZoneFilterActive.value || ids === null) return state.addressesWithCommune
    return state.addressesWithCommune.filter((a) => ids.has(a.id))
  })

  const addressesSuggestions = computed<string[]>(() => {
    if (!isZoneFilterActive.value && selectedCommune.value === null) {
      return state.addressesSuggestions
    }
    const commune = selectedCommune.value
    return addressesInZone.value
      .filter((a) => commune === null || a.commune === commune)
      .map((a) => a.address)
  })

  const communesSuggestions = computed<string[]>(() => {
    if (!isZoneFilterActive.value) return state.communes
    const communes = addressesInZone.value.map((a) => a.commune).filter((c): c is string => !!c)
    return Array.from(new Set(communes)).sort((a, b) => a.localeCompare(b))
  })

  return { addressesSuggestions, communesSuggestions, loadingZoneAddresses }
}
