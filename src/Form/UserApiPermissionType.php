<?php

namespace App\Form;

use App\Entity\Enum\PartnerType;
use App\Entity\Partner;
use App\Entity\Territory;
use App\Entity\UserApiPermission;
use App\Form\Type\TerritoryChoiceType;
use Doctrine\ORM\EntityRepository;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<UserApiPermission>
 */
class UserApiPermissionType extends AbstractType
{
    /**
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('territoryFilter', TerritoryChoiceType::class, [
                'label' => 'Préfiltrer les partenaires par territoire',
                'mapped' => false,
            ])
            ->add('partner', null, [
                'label' => 'Partenaire',
                'choice_label' => static function (Partner $partner): string {
                    /** @var Territory $territory */
                    $territory = $partner->getTerritory();

                    return $territory->getZip().' - '.$partner->getNom();
                },
                'query_builder' => static function (EntityRepository $er) {
                    return $er->createQueryBuilder('p')
                        ->select('p, t')
                        ->innerJoin('p.territory', 't')
                        ->where('p.isArchive = false')
                        ->orderBy('t.zip', \SortDirection::Ascending)
                        ->addOrderBy('p.nom', \SortDirection::Ascending);
                },
                'choice_attr' => static function (Partner $partner) {
                    /** @var Territory $territory */
                    $territory = $partner->getTerritory();

                    return ['data-territoryid' => $territory->getId()];
                },
            ])
            ->add('territory', TerritoryChoiceType::class)
            ->add('partnerType', EnumType::class, [
                'class' => PartnerType::class,
                'label' => 'Type de partenaire',
                'required' => false,
                'placeholder' => 'Tous les types',
                'choice_label' => static function ($choice) {
                    return $choice->label();
                },
            ])
            ->add('save', SubmitType::class, [
                'label' => 'Enregistrer',
                'attr' => ['class' => 'fr-btn fr-icon-check-line fr-btn--icon-left'],
                'row_attr' => ['class' => 'fr-text--right'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => UserApiPermission::class,
        ]);
    }
}
