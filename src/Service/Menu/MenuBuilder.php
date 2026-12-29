<?php

namespace App\Service\Menu;

use App\Entity\User;
use App\Security\Voter\InjonctionBailleurVoter;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

readonly class MenuBuilder
{
    public function __construct(
        private readonly Security $currentRoute,
        #[Autowire(env: 'FEATURE_METABASE_STATS_ENABLE')]
        private readonly bool $featureMetabaseStats,
        #[Autowire(env: 'FEATURE_CALENDAR')]
        private readonly bool $featureCalendar,
    ) {
    }

    public function build(): MenuItem
    {
        /** @var User $user */
        $user = $this->currentRoute->getUser();
        $listRouteParameters = ['isImported' => 'oui'];
        if ($this->currentRoute->isGranted(User::ROLE_ADMIN)) {
            $listRouteParameters['status'] = 'nouveau';
        } elseif ($user->isUserPartner()) {
            $listRouteParameters['showMySignalementsOnly'] = 'oui';
        }
        $signalementsSubMenu = (new MenuItem(label: 'Signalements', roleGranted: User::ROLE_USER))
            ->addChild(new MenuItem(label: 'Liste', route: 'back_signalements_index', routeParameters: $listRouteParameters, roleGranted: User::ROLE_USER));
        if ($this->currentRoute->isGranted(InjonctionBailleurVoter::INJONCTION_BAILLEUR_SEE)) {
            $signalementsSubMenu->addChild(new MenuItem(label: 'Signalements en démarche accélérée', route: 'back_injonction_signalement_index', roleGranted: User::ROLE_USER));
        }
        $signalementsSubMenu->addChild(new MenuItem(label: 'Historique des adresses', route: 'back_addresses_history_index', roleGranted: User::ROLE_ADMIN_TERRITORY));
        $signalementsSubMenu
            ->addChild(new MenuItem(label: 'Mes brouillons', route: 'back_signalement_drafts', roleGranted: User::ROLE_USER))
            ->addChild(new MenuItem(label: 'Créer un signalement', route: 'back_signalement_create', roleGranted: User::ROLE_USER))
            ->addChild(new MenuItem(route: 'back_signalement_view'))
        ;

        $donneesChiffreesSubMenu = (new MenuItem(label: 'Données chiffrées', roleGranted: User::ROLE_USER))
            ->addChild(new MenuItem(label: 'Cartographie', route: 'back_cartographie', roleGranted: User::ROLE_USER))
            ->addChild(new MenuItem(label: 'Statistiques', route: 'back_statistiques', roleGranted: User::ROLE_USER));

        if ($this->featureMetabaseStats) {
            $donneesChiffreesSubMenu
                ->addChild(new MenuItem(label: 'Statistiques (nouvelle version)', route: 'back_beta_statistiques', roleGranted: User::ROLE_ADMIN_TERRITORY));

            $donneesChiffreesSubMenu->addChild(new MenuItem(label: 'Statistiques (nouvelle version)', route: 'back_beta_statistiques_agent', roleGranted: User::ROLE_USER, roleNotGranted: User::ROLE_ADMIN_TERRITORY));
        }

        $mesOutilsSubMenu = (new MenuItem(label: 'Mes outils', roleGranted: User::ROLE_USER))
            ->addChild(new MenuItem(label: 'Gérer les partenaires', route: 'back_partner_index', roleGranted: User::ROLE_ADMIN_TERRITORY));
        foreach ($user->getPartners() as $partner) {
            $partnerName = $user->getPartners()->count() > 1 ? ' '.$partner->getNom() : '';
            $mesOutilsSubMenu->addChild(new MenuItem(label: 'Mon partenaire'.$partnerName, route: 'back_partner_view', routeParameters: ['id' => $partner->getId()], roleGranted: User::ROLE_ADMIN_PARTNER, roleNotGranted: User::ROLE_ADMIN_TERRITORY));
        }
        $mesOutilsSubMenu->addChild(new MenuItem(label: 'Gérer les utilisateurs', route: 'back_user_index', roleGranted: User::ROLE_ADMIN_TERRITORY));
        $mesOutilsSubMenu->addChild(new MenuItem(label: $user->isSuperAdmin() ? 'Gérer les territoires' : 'Gérer mon territoire', route: 'back_territory_management_index', roleGranted: User::ROLE_ADMIN_TERRITORY));
        $mesOutilsSubMenu->addChild(new MenuItem(route: 'back_territory_management_zone_index'))
            ->addChild(new MenuItem(route: 'back_territory_management_tags_index'))
            ->addChild(new MenuItem(route: 'back_partner_new'))
            ->addChild(new MenuItem(route: 'back_partner_edit'))
            ->addChild(new MenuItem(route: 'back_partner_edit_perimetre'))
            ->addChild(new MenuItem(route: 'back_territory_management_zone_show'))
            ->addChild(new MenuItem(route: 'back_territory_management_zone_edit'))
        ;
        $mesOutilsSubMenu->addChild(new MenuItem(label: 'Espace documentaire', route: 'back_territory_files_index', roleGranted: User::ROLE_USER));
        $mesOutilsSubMenu->addChild(new MenuItem(label: 'Annuaire des agents', route: 'back_annuaire_index', roleGranted: User::ROLE_USER));
        $mesOutilsSubMenu->addChild(new MenuItem(label: 'Besoin d\'aide ?', externalLink: 'https://documentation.signal-logement.beta.gouv.fr', roleGranted: User::ROLE_USER));

        $superAdminToolsSubItem = (new MenuItem(label: 'Best of', roleGranted: User::ROLE_ADMIN))
            ->addChild(new MenuItem(label: 'Partenaires archivés', route: 'back_archived_partner_index', roleGranted: User::ROLE_ADMIN))
            ->addChild(new MenuItem(label: 'Comptes archivés', route: 'back_archived_users_index', roleGranted: User::ROLE_ADMIN))
            ->addChild(new MenuItem(label: 'Signalements archivés', route: 'back_archived_signalements_index', roleGranted: User::ROLE_ADMIN))
            ->addChild(new MenuItem(label: 'Affectations sans prise en charge', route: 'back_affectation_without_subscription_index', roleGranted: User::ROLE_ADMIN))
            ->addChild(new MenuItem(label: 'Événements', route: 'back_config_club_event_index', routeParameters: ['isInFuture' => 1], roleGranted: User::ROLE_ADMIN))
            ->addChild(new MenuItem(label: 'Règles d\'auto-affectation', route: 'back_auto_affectation_rule_index', roleGranted: User::ROLE_ADMIN))
            ->addChild(new MenuItem(label: 'Bandeaux de communication', route: 'back_config_in_app_communication_index', roleGranted: User::ROLE_ADMIN))
            ->addChild(new MenuItem(label: 'Connexions SI externes', route: 'back_interconnexion_index', roleGranted: User::ROLE_ADMIN))
        ;
        $superAdminToolsSubItem
            ->addChild(new MenuItem(route: 'back_archived_users_reactiver'))
            ->addChild(new MenuItem(route: 'back_auto_affectation_rule_new'))
            ->addChild(new MenuItem(route: 'back_auto_affectation_rule_edit'))
            ->addChild(new MenuItem(route: 'back_auto_assigner_simulator_index'))
        ;

        $techAdminToolsSubItem = (new MenuItem(label: 'Maxi Best of', roleGranted: User::ROLE_ADMIN))
            ->addChild(new MenuItem(label: 'Permissions utilisateurs API', route: 'back_api_user_index', roleGranted: User::ROLE_ADMIN))
            ->addChild(new MenuItem(label: 'Services secours', route: 'back_config_service_secours_route_index', roleGranted: User::ROLE_ADMIN))
            ->addChild(new MenuItem(label: 'Bailleurs', route: 'back_bailleur_index', roleGranted: User::ROLE_ADMIN))
            ->addChild(new MenuItem(label: 'Communes', route: 'back_commune_index', roleGranted: User::ROLE_ADMIN))
            ->addChild(new MenuItem(label: 'Historique des modifications', route: 'back_history_entry_diff', roleGranted: User::ROLE_ADMIN))
            ->addChild(new MenuItem(label: 'Outil RIAL par BAN ID', route: 'back_tools_rial', roleGranted: User::ROLE_ADMIN))
            ->addChild(new MenuItem(label: 'Outil OCR (Tesseract)', route: 'back_tools_document_extractor', roleGranted: User::ROLE_ADMIN))
            ->addChild(new MenuItem(label: 'Relances automatiques', route: 'back_relance_auto_list', roleGranted: User::ROLE_ADMIN))
            ->addChild(new MenuItem(label: 'État des services', route: 'back_health_check_index', roleGranted: User::ROLE_ADMIN))
        ;
        $techAdminToolsSubItem
            ->addChild(new MenuItem(route: 'back_territories_edit'))
            ->addChild(new MenuItem(route: 'back_bailleur_edit'))
        ;

        $listRouteBOParameters = [];
        if (!$this->currentRoute->isGranted(User::ROLE_ADMIN_PARTNER)) {
            $listRouteBOParameters = ['mesDossiersMessagesUsagers' => '1', 'mesDossiersAverifier' => '1', 'mesDossiersActiviteRecente' => '1'];
        }

        $menu = (new MenuItem(label: 'root', route: ''))
            ->addChild(new MenuItem(label: 'Tableau de bord', route: 'back_dashboard', routeParameters: $listRouteBOParameters, icon: 'fr-icon-home-4-fill', roleGranted: User::ROLE_USER))
            ->addChild($signalementsSubMenu);
        if ($this->featureCalendar) {
            $menu
                ->addChild(new MenuItem(label: 'Calendrier', route: 'back_calendar', roleGranted: User::ROLE_USER));
        }
        $menu
            ->addChild($donneesChiffreesSubMenu)
            ->addChild($mesOutilsSubMenu)
            ->addChild($superAdminToolsSubItem)
            ->addChild($techAdminToolsSubItem)
        ;

        return $menu;
    }
}
