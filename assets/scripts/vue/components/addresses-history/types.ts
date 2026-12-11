import type { QueryParameter } from '../common/interfaces/queryParameter'
import type HistoInterfaceSelectOption from '../common/HistoInterfaceSelectOption'

export enum ViewMode {
  Map = 'map',
  List = 'list'
}

export enum NatureParc {
  Privee = 'privee',
  Public = 'public',
  NonRenseigne = 'non_renseigne'
}

export enum DossiersMultiples {
  All = '',
  Avec = 'oui',
  Sans = 'non'
}

export enum ArreteType {
  MiseEnSecurite = 'MISE_EN_SECURITE',
  ArreteL51111Impropre = 'ARRETE_L_511_11_IMPROPRE'
}

export interface AddressWithCommune {
  id: number
  address: string
  commune?: string | null
}

export interface Pagination {
  current_page: number
  total_pages: number
  total_items: number
  per_page: number
}

export interface AddressesState {
  filters: Record<string, unknown>
  list: Array<Record<string, unknown>>
  allAddresses: Array<Record<string, unknown>>
  pagination: Pagination
  zoneAreas: string[]
}

export interface Params {
  niveauxGris: boolean
  limitesAdministratives: boolean
  zonesTerritoire: boolean
  mainLeveeUniquement: boolean
}

export interface Filters {
  territoire?: string
  adresse?: string
  communeOuEpci?: string
  bailleurOuSyndic?: string
  zone?: string
  natureParc?: string
  dossiersMultiples?: string
  arreteTypes: string[]
}

export interface InputState {
  order: string
  queryParameters: QueryParameter[]
  filters: Filters
  params: Params
}

export interface UserState {
  isAdmin: boolean
  isResponsableTerritoire: boolean
  isAdministrateurPartenaire: boolean
  isAgent: boolean
  isMultiTerritoire: boolean
  partnerIds: string[]
}

export interface ArreteTypesGroup {
  title: string,
  titleInMapView: string,
  options: Array<{ Id: string; Text: string, TextInMapView: string }>
}

export interface StoreState {
  addresses: AddressesState
  input: InputState
  user: UserState
  territories: HistoInterfaceSelectOption[]
  addressesSuggestions: string[]
  addressesWithCommune: AddressWithCommune[]
  communes: string[]
  bailleursAndSyndic: string[]
  zones: HistoInterfaceSelectOption[]
  currentCommunes: string
  viewMode: ViewMode
  loadingSettings: boolean
  loadingList: boolean
  hasErrorLoading: boolean
  natureParcList: Array<{ Id: string; Text: string }>
  dossiersMultiplesList: Array<{ Id: string; Text: string }>
  arreteTypesGroups: ArreteTypesGroup[]
  filtersApplyKey: number
}

export interface StoreProps {
  ajaxurlAddresses: string
  baseAjaxUrlAddresses: string
  ajaxurlExportCsv: string
  ajaxurlSettings: string
  ajaxurlZoneAddresses: string
  platformName: string
  token: string
}

export interface RequestOptions {
  method?: string
  body?: unknown
  headers?: Record<string, string>
}

export interface AddressesResponse {
  addresses: {
    list: Array<Record<string, unknown>>
    allAddresses: Array<Record<string, unknown>>
    pagination: Pagination
    zoneAreas: string[]
  }
}

export interface SettingsResponse {
  roleLabel?: string
  isMultiTerritoire?: boolean
  territories?: Record<string, { id: string; zip: string; name: string }>
  addresses?: Record<string, { id: number; address: string; commune?: string | null }>
  communes?: Record<string, string>
  epcis?: Record<string, { code: string; nom: string }>
  zones?: Record<string, { id: number; name: string }>
  bailleursSociaux?: Record<string, string>
  arreteTypes?: Record<string, Array<{ Id: string; Text: string, TextInMapView: string }>>
}
