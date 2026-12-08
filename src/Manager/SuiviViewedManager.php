<?php

namespace App\Manager;

use App\Entity\Signalement;
use App\Entity\SuiviView;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

class SuiviViewedManager
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function markViewedForUserAndSignalement(User $user, Signalement $signalement, bool $isUsager = false): void
    {
        foreach ($signalement->getSuivis() as $suivi) {
            $alreadyViewed = false;
            foreach ($suivi->getSuiviViews() as $suiviView) {
                if ($suiviView->getUser()->getId() === $user->getId() && $suiviView->isUsager() === $isUsager) {
                    $alreadyViewed = true;
                    break;
                }
            }
            if ($alreadyViewed) {
                continue;
            }
            $newSuiviView = new SuiviView();
            $newSuiviView->setSuivi($suivi);
            $newSuiviView->setUser($user);
            $newSuiviView->setUsager($isUsager);
            $suivi->addSuiviView($newSuiviView);
            $this->entityManager->persist($newSuiviView);
        }
    }
}
