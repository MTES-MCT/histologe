<?php

namespace App\Service\ListFilters;

use App\Entity\Territory;
use App\Form\Type\TerritoryChoiceType;
use App\Service\Behaviour\SearchQueryTrait;
use Symfony\Component\Form\Attribute\AsFormType;
use Symfony\Component\Form\Attribute\FormField;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\SearchType;

#[AsFormType([
    'csrf_protection' => false,
    'method' => 'GET',
    'attr' => ['id' => 'search-archived-signalement-form', 'class' => 'fr-pt-4v bo-filter-form'],
])]
class SearchArchivedSignalement
{
    use SearchQueryTrait;

    #[FormField(SearchType::class, [
        'required' => false,
        'label' => 'Référence de signalement',
        'attr' => ['placeholder' => 'Taper la référence'],
    ])]
    private ?string $queryReference = null;

    #[FormField(TerritoryChoiceType::class)]
    private ?Territory $territory = null;

    #[FormField(ChoiceType::class, [
        'choices' => [
            'Ordre alphabétique (A -> Z)' => 's.nomOccupant-ASC',
            'Ordre alphabétique inversé (Z -> A)' => 's.nomOccupant-DESC',
            'Ordre croissant' => 's.reference-ASC',
            'Ordre décroissant' => 's.reference-DESC',
            'Le plus récent' => 's.createdAt-DESC',
            'Le plus ancien' => 's.createdAt-ASC',
        ],
        'required' => false,
        'placeholder' => false,
        'label' => 'Trier par',
        'data' => 's.createdAt-ASC',
    ])]
    private ?string $orderType = null;

    public function getQueryReference(): ?string
    {
        return $this->queryReference;
    }

    public function setQueryReference(?string $queryReference): void
    {
        $this->queryReference = $queryReference;
    }

    public function getTerritory(): ?Territory
    {
        return $this->territory;
    }

    public function setTerritory(?Territory $territory): void
    {
        $this->territory = $territory;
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
