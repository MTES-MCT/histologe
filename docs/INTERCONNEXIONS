## 1. Interconnexions métier avec les SI des partenaires (données personnelles transmises)

| Interconnexion | Sens | Données | Code |
| --- | --- | --- | --- |
| **Esabora SI-SH** (ARS, SISH) | Envoi des dossiers (dossier, personnes, adresse) et récupération de l'état des dossiers, des visites et des arrêtés (`SISH_ETAT_DOSSIER_SAS`, `SISH_VISITES_DOSSIER_SAS`, `SISH_ARRETES_DOSSIER_SAS`) | Identité et coordonnées de l'occupant et du propriétaire, adresse, désordres, pièces jointes | EsaboraSISHService.php |
| **Esabora SCHS** (services communaux d'hygiène et de santé) | Envoi des dossiers et synchronisation de l'état, des événements et des fichiers (`WS_ETAT_DOSSIER_SAS`, `WS_EVT_DOSSIER_SAS`) | Mêmes données | EsaboraSCHSService.php |
| **iDoss** (état civil / SCHS) | Création du dossier, envoi des fichiers (20 au maximum), récupération des statuts | Dossier et pièces jointes | IdossService.php |
- Pour Esabora et iDoss, l'URL et les identifiants (token ou OAuth2) sont configurés **par partenaire**, donc il y a une instance par collectivité.
- Les échanges sont asynchrones (Messenger + crons) et chaque appel est tracé dans `JobEvent` (requête et réponse). C'est à signaler pour la durée de conservation.

## 2. API publiques de l'État appelées par le serveur

| API | Usage | Données envoyées |
| --- | --- | --- |
| **Géoplateforme IGN / BAN** (`data.geopf.fr/geocodage`) | Géocodage des adresses, contrôle des codes postaux | Adresse du logement |
| **RNB** (`rnb-api.beta.gouv.fr`) | Identifiant du bâtiment | Identifiant RNB ou coordonnées |
| **RIAL (DGFiP)** (`URL_DGFIP`, OAuth2) | Recherche des locaux fiscaux par adresse BAN ou par invariant fiscal. Réservé à `ROLE_ADMIN` (outil BO et fiche signalement) | Adresse, identifiant fiscal. Retourne des données fiscales sur le local |
| **TOPO DGFiP** (`data.economie.gouv.fr`) | Référentiel des voies | Codes de voie (aucune donnée personnelle) |
| **geo.api.gouv.fr** | Chargement des EPCI et des communes (commande `LoadEpciCommand`) | Aucune donnée personnelle |
| **DocumentIA** (socle IA interministériel, OCR + LLM) | Extraction de données depuis des documents. Outil réservé à `ROLE_ADMIN`, activé par `DOCUMENT_IA_ENABLE` | **Le document lui-même**, qui peut contenir des données personnelles. Point sensible pour l'AIPD |
| **ProConnect** | Authentification des agents (OIDC) | Identité de l'agent |
| `api.ipify.org` | Uniquement en cas d'erreur 401 sur RIAL, pour journaliser l'IP sortante | Aucune |
| CSV des communes fusionnées (`NEW_COMMUNES_CSV_URL`, data.gouv) | Mise à jour du référentiel | Aucune |

## 3. Sous-traitants et services techniques

- **Brevo** : envoi des emails (`symfony/brevo-mailer`) et **webhook entrant** `/webhook/brevo` (événements de délivrabilité, filtrés par IP). Données : emails, noms et contenu des notifications.
- **OVH S3** : stockage des fichiers déposés (photos, documents).
- **Scalingo** (Outscale) : hébergement, MySQL, Redis, sauvegardes.
- **Sentry** (`sentry.incubateur.net`, back et front) : erreurs et traces, qui peuvent contenir des données personnelles.
- **Matomo** (`stats.beta.gouv.fr`) : mesure d'audience, activable.
- **ClamAV** : antivirus local en conteneur, sans flux externe.
- **Metabase** (`signal-logement-metabase`) : iframes signées dans le BO. Une base « silo » est alimentée chaque nuit par une **copie de la sauvegarde de production** (scripts/sync-db.sh), soit une duplication complète des données vers une autre application.
- **Sites Faciles** : site vitrine et FAQ, liens uniquement.

## 4. Interconnexions entrantes

- **API REST partenaires** (`/api/...`, JWT) : création et liste des signalements, affectations, suivis, visites, arrêtés, upload de fichiers. Documentation sur `/api/doc`.
- **Formulaire « services de secours »** : routes dédiées par service.
- **Webhooks** : `/webhook/brevo` et `/webhook/cron-report-mail` (token `SEND_ERROR_EMAIL_TOKEN`).
- **Iframe** `/demande-lien-signalement` : intégrable sur des sites tiers.

## 5. Appels faits depuis le navigateur de l'usager (CSP)

- Tuiles cartographiques **OpenStreetMap** et **openmaptiles** (geo.data.gouv). L'IP de l'usager est exposée à OSM.
- Appels directs du formulaire usager vers **data.geopf.fr** et **rnb-api**.
- **JeDonneMonAvis** et **VoxUsagers** (numerique.gouv) après la confirmation.
- CDN autorisés dans la CSP : `cdn.jsdelivr.net`, `fonts.googleapis.com` / `fonts.gstatic.com` (Google Fonts, à vérifier côté RGPD), `cdn.redoc.ly` (doc API), `koumoul.com`. Dans les emails, `img.mailinblue.com` (Brevo).
