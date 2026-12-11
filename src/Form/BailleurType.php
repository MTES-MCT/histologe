<?php

namespace App\Form;

use App\Entity\Bailleur;
use App\Entity\Territory;
use App\Form\Type\SearchCheckboxType;
use App\Repository\TerritoryRepository;
use Doctrine\ORM\Query\QueryException;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<mixed>
 */
class BailleurType extends AbstractType
{
    public function __construct(
        private readonly TerritoryRepository $territoryRepository,
    ) {
    }

    /**
     * @param array<string, mixed> $options
     *
     * @throws QueryException
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $bailleur = $builder->getData();
        $builder
            ->add('name', null, [
                'label' => 'Nom',
                'required' => false,
                'constraints' => [
                    new Assert\NotBlank(message: 'Veuillez fournir le nom du bailleur.'),
                ],
            ])
            ->add('raisonSociale', null, [
                'label' => 'Raison sociale',
                'help' => 'La raison sociale est le nom officiel de l\'entité. Si besoin, mettre le même nom que le nom du bailleur.',
                'required' => false,
                'constraints' => [
                    new Assert\NotBlank(message: 'Veuillez fournir la raison sociale du bailleur.'),
                ],
            ])
            ->add('siret', null, [
                'label' => 'SIRET',
                'help' => 'Le SIRET est un identifiant unique à 14 chiffres.',
                'required' => false,
                'constraints' => [
                    new Assert\NotBlank(message: 'Veuillez fournir le SIRET du bailleur.'),
                    new Assert\Regex(
                        pattern: '/^\d{14}$/',
                        message: 'Le SIRET doit contenir 14 chiffres.',
                    ),
                ],
            ])
            ->add('bailleurTerritories', SearchCheckboxType::class, [
                'class' => Territory::class,
                'choice_label' => 'zipAndName',
                'label' => 'Territoires associés',
                'noselectionlabel' => 'Sélectionnez un ou plusieurs territoires à associer',
                'nochoiceslabel' => 'Aucun territoire associable disponible',
                'mapped' => false,
                'choices' => $this->territoryRepository->findAllList(onlyActive: false),
                'data' => $bailleur
                    ->getBailleurTerritories()
                    ->map(static fn ($bt) => $bt->getTerritory())
                    ->toArray(),
                'required' => false,
                'constraints' => [
                    new Assert\NotBlank(message: 'Veuillez sélectionner au moins un territoire associé.'),
                ],
            ])
            ->add('submit', SubmitType::class, [
                'label' => 'Valider',
                'attr' => ['class' => 'fr-btn fr-icon-check-line fr-btn--icon-left'],
                'row_attr' => ['class' => 'fr-text--right'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Bailleur::class,
            'csrf_token_id' => 'bailleur_type',
        ]);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
