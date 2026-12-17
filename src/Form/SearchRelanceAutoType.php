<?php

namespace App\Form;

use App\Entity\Enum\RelanceType;
use App\Form\Type\TerritoryChoiceType;
use App\Service\ListFilters\SearchRelanceAuto;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<SearchRelanceAuto>
 */
class SearchRelanceAutoType extends AbstractType
{
    /**
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('territory', TerritoryChoiceType::class)
            ->add('nextRelanceType', EnumType::class, [
                'class' => RelanceType::class,
                'choice_label' => RelanceType::relanceTypeLabel(...),
                'label' => 'Prochaine relance',
                'placeholder' => 'Tous les types',
                'required' => false,
            ])
            ->add('lastRelanceType', ChoiceType::class, [
                'choices' => RelanceType::lastRelanceTypeChoices(),
                'label' => 'Dernière relance',
                'placeholder' => 'Tous les types',
                'required' => false,
            ])
            ->add('deadlineStatus', ChoiceType::class, [
                'choices' => [
                    'Toutes les échéances' => 'all',
                    'Dépassées' => 'overdue',
                    'À venir' => 'upcoming',
                ],
                'label' => 'Échéance',
                'placeholder' => false,
                'empty_data' => 'all',
            ])
            ->add('eligibility', ChoiceType::class, [
                'choices' => [
                    'Tous les signalements' => 'all',
                    'Autorisé à recevoir des relances' => 'eligible',
                    'Non autorisé à recevoir des relances' => 'ineligible',
                ],
                'label' => 'Autorisé à recevoir des relances',
                'placeholder' => false,
                'empty_data' => 'all',
            ])
            ->add('orderType', ChoiceType::class, [
                'choices' => [
                    'Prochaine relance décroissante' => SearchRelanceAuto::ORDER_NEXT_RELANCE_DESC,
                    'Prochaine relance croissante' => SearchRelanceAuto::ORDER_NEXT_RELANCE_ASC,
                    'Nombre de relances décroissant' => SearchRelanceAuto::ORDER_NB_RELANCES_DESC,
                    'Nombre de relances croissant' => SearchRelanceAuto::ORDER_NB_RELANCES_ASC,
                    'Dernière relance croissante' => SearchRelanceAuto::ORDER_LAST_RELANCE_ASC,
                    'Dernière relance décroissante' => SearchRelanceAuto::ORDER_LAST_RELANCE_DESC,
                ],
                'required' => false,
                'placeholder' => false,
                'label' => 'Trier par',
            ])
            ->add('page', HiddenType::class)
        ;

        $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
            $data = $event->getData();
            if (!\is_array($data)) {
                return;
            }

            $orderType = $data['orderType'] ?? null;
            if (!\is_string($orderType) || !\in_array($orderType, SearchRelanceAuto::ORDER_TYPES, true)) {
                $data['orderType'] = SearchRelanceAuto::DEFAULT_ORDER_TYPE;
                $event->setData($data);
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SearchRelanceAuto::class,
            'csrf_protection' => false,
            'allow_extra_fields' => true,
            'method' => 'GET',
            'attr' => ['id' => 'relance-auto-list-filter', 'class' => 'bo-filter-form'],
        ]);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
