# Historique des adresses : filtres dépendants (zone, territoire)

Guide pour modifier les listes de suggestions des filtres de l'écran « Historique des adresses » (Vue.js) qui dépendent d'un autre filtre.

## Deux mécanismes, selon le filtre

| Filtre | Mécanisme | Pourquoi |
|---|---|---|
| **Territoire** | Appel Ajax `GET /bo/settings?context=addresses-history&territoryId=X` → le store est remplacé | Les données changent complètement, le volume est trop grand pour tout charger |
| **Zone** | Appel Ajax `GET /bo/historique-des-adresses/zones/{zone}/addresses` à la sélection de la zone, puis **filtrage local** | L'appartenance d'une adresse à une zone est géométrique et coûteuse : la calculer pour toutes les zones à chaque chargement des settings prenait plusieurs secondes sur les territoires à grandes zones (ex. arrondissements des Alpes-Maritimes) |
| **Commune** | **Filtrage local côté front**, sans appel Ajax | Les adresses du territoire sont déjà chargées avec leur commune |

## Filtres zone et commune

- **Back** :
  - `AddressesHistoryQuery::findAllList($territory)` renvoie pour chaque adresse `id`, `address` et `commune`.
    - `commune` = ville de l'adresse, les arrondissements de Paris/Lyon/Marseille étant regroupés sous le nom de la commune (`CommuneHelper::getCommuneFromArrondissement`), comme la liste de communes proposée et le filtre de recherche (`applyFilters`).
    - Ces données transitent par `SearchFilterOptionDataProvider::getData()` (mis en cache) puis `Settings::$addresses`.
  - `AddressesHistoryController::zoneAddresses()` (`GET /bo/historique-des-adresses/zones/{zone}/addresses`, route `back_addresses_history_zone_addresses`) renvoie `{addressIds: [...]}` : les adresses de la zone, via `AddressesHistoryQuery::findAddressIdsInZone()` (`ST_Contains(zone.area, address.point)`), la même requête que le filtre zone de la recherche (`applyFilters`).
    - Accès : super admin, ou utilisateur ayant un partenaire sur le territoire de la zone.
    - Mis en cache 1h ; la clé contient `zone.updatedAt` (renouvelée quand la zone est modifiée) et le tag est celui des settings du contexte pour le territoire.
- **Front** :
  - L'URL de la route est passée par `data-ajaxurl-zone-addresses` (avec `REPLACE` à la place de l'id) → `store.props.ajaxurlZoneAddresses` → `api.fetchZoneAddressIds()`.
  - `handleSettingsResponse()` remplit `store.state.addressesSuggestions` (liste complète, non filtrée) **et** `store.state.addressesWithCommune` (`{id, address, commune}`).
  - `composables/useFilteredSuggestions.ts` calcule les suggestions filtrées (computed) : `useFilteredSuggestions({ withZone })` → `addressesSuggestions`, `communesSuggestions`, `loadingZoneAddresses`.
    - **Commune sélectionnée** → adresses limitées à cette commune (sans effet pour un EPCI : l'adresse ne porte pas son EPCI).
    - **Zone sélectionnée** (seulement si `withZone: true`) → un `watch` sur le filtre zone charge les ids des adresses de la zone (gardés en mémoire pour la page, requête précédente annulée si la zone change). Une fois chargés : adresses de la zone, et communes proposées = communes de ces adresses (les EPCI ne sont alors pas proposés). Pendant le chargement ou en cas d'erreur, les suggestions ne sont pas limitées par la zone.
    - Le `watch` couvre tous les chemins qui modifient la zone (sélection, URL au chargement, réinitialisation, retrait du filtre).
  - `AddressesHistoryListFilters.vue` : `withZone: true`, placeholders « Chargement… » des champs adresse et commune pendant `loadingZoneAddresses`. `AddressesHistoryMapFilters.vue` : `withZone: false` (pas de filtre zone sur la carte), donc seul le filtre commune y limite les adresses.
  - `onZoneChange` (liste) vide commune et adresse, incrémente `resetKey` puis notifie ; aucun rechargement des settings. Le changement de commune ne vide pas l'adresse (champ de recherche libre).
- Ne pas modifier les listes du store pour filtrer : passer par le composable.

## Flux du territoire (Ajax)

```
AddressesHistoryListFilters.vue.onTerritoryChange → useAddressesHistoryFilters.reloadSettings()
  → api.ts getSettings → SettingsController::index (/bo/settings)
    → SettingsFactory::createInstanceFrom → SearchFilterOptionDataProvider::getData (cache par territoire/contexte)
  ← handleSettingsResponse() remplit le store
```

`AddressesHistory.vue` appelle `initFiltersFromUrl()` puis `reloadSettings()` au montage : une zone présente dans l'URL est donc appliquée localement dès le chargement.

## Ajouter un nouveau filtre qui limite d'autres listes

1. Si les données nécessaires sont déjà chargées (ou peuvent l'être légèrement) : ajouter l'attribut dans le tableau renvoyé par `findAllList()` (et `types.ts` / `handleSettingsResponse`, `AddressWithCommune`), puis l'exploiter dans `useFilteredSuggestions.ts`. Cas particulier : le calcul sur les adresses d'une zone est coûteux, on le charge à la demande.
2. Sinon seulement : passer par un paramètre de `/bo/settings` (`SettingsController` avec contrôle d'accès → `SettingsFactory` → `getData()`), et **l'ajouter à `getCacheKey()`**.
3. Dans le handler de changement, vider les filtres dépendants et incrémenter `resetKey`.
4. Penser aux autres chemins qui modifient le filtre : `onFiltersReset` et `onRemoveFilter` (les computed se mettent à jour seuls, mais les filtres dépendants restent à vider si besoin).

## Pièges

- La zone n'a pas de lien direct avec `Address` : l'appartenance est géométrique (`ST_Contains`, avec `zone.territory_id = address.territory_id`).
- Ne pas charger `Zone::area` inutilement (colonne lourde) : `ZoneRepository::findForUserAndTerritory` utilise un `partial`.
- La liste renvoyée par `findAllList` est mise en cache 1h ; l'invalidation passe par les tags `SearchFilterOptionDataProvider::CACHE_TAG` (ex. `ArreteImportController`). Les adresses d'une zone sont renouvelées quand la zone est modifiée (`updatedAt` dans la clé de cache), mais une nouvelle adresse n'apparaît qu'à l'expiration du cache (1h).
- Ne pas recalculer l'appartenance de toutes les adresses à toutes les zones dans `/bo/settings` : avec des zones de dizaines de milliers de sommets couvrant tout un département, cela coûte plusieurs secondes.
- Dans `findAllList`, le bloc « au moins 2 signalements ou 1 arrêté » est actuellement commenté (WIP branche #5948).
