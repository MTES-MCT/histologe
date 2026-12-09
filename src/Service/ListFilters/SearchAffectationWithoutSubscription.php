<?php

namespace App\Service\ListFilters;

use App\Entity\Enum\SignalementStatus;
use App\Entity\Territory;
use App\Form\Type\TerritoryChoiceType;
use App\Service\Behaviour\SearchQueryTrait;
use Symfony\Component\Form\Attribute\AsFormType;
use Symfony\Component\Form\Attribute\FormField;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;

#[AsFormType([
    'csrf_protection' => false,
    'method' => 'GET',
    'attr' => ['id' => 'search-affectation-form', 'class' => 'fr-pt-4v bo-filter-form'],
])]
class SearchAffectationWithoutSubscription
{
    use SearchQueryTrait;

    #[FormField(TerritoryChoiceType::class)]
    private ?Territory $territory = null;

    #[FormField(EnumType::class, [
        'class' => SignalementStatus::class,
        'label' => 'Statut du signalement',
        'choice_label' => 'label',
        'required' => false,
        'placeholder' => 'Tous les statuts',
    ])]
    private ?SignalementStatus $signalementStatus = null;

    #[FormField(ChoiceType::class, [
        'choices' => [
            'Date de création (plus récente en premier)' => 'a.createdAt-DESC',
            'Date de création (plus ancienne en premier)' => 'a.createdAt-ASC',
        ],
        'required' => false,
        'placeholder' => false,
        'label' => 'Trier par',
        'data' => 'a.createdAt-DESC',
    ])]
    private ?string $orderType = null;

    public function getTerritory(): ?Territory
    {
        return $this->territory;
    }

    public function setTerritory(?Territory $territory): void
    {
        $this->territory = $territory;
    }

    public function getSignalementStatus(): ?SignalementStatus
    {
        return $this->signalementStatus;
    }

    public function setSignalementStatus(?SignalementStatus $signalementStatus): void
    {
        $this->signalementStatus = $signalementStatus;
    }

    public function getOrderType(): ?string
    {
        return $this->orderType;
    }

    public function setOrderType(?string $orderType): void
    {
        $this->orderType = $orderType;
    }
}
