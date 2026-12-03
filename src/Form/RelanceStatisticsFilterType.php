<?php

namespace App\Form;

use App\Dto\RelanceStatisticsFilters;
use App\Entity\Enum\RelanceType;
use App\Form\Type\TerritoryChoiceType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<RelanceStatisticsFilters>
 */
class RelanceStatisticsFilterType extends AbstractType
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
                'choice_label' => self::relanceTypeLabel(...),
                'label' => 'Prochaine relance',
                'placeholder' => 'Tous les types',
                'required' => false,
            ])
            ->add('lastRelanceType', ChoiceType::class, [
                'choices' => self::lastRelanceTypeChoices(),
                'label' => 'Dernière relance',
                'placeholder' => 'Tous les types',
                'required' => false,
            ])
            ->add('deadlineStatus', ChoiceType::class, [
                'choices' => [
                    'Toutes les échéances' => 'all',
                    'Dépassées' => 'overdue',
                    'À venir' => 'upcoming',
                    'Non définies' => 'undefined',
                ],
                'label' => 'Échéance',
                'placeholder' => false,
            ])
            ->add('eligibility', ChoiceType::class, [
                'choices' => [
                    'Tous les signalements' => 'all',
                    'Autorisé à recevoir des relances' => 'eligible',
                    'Non autorisé à recevoir des relances' => 'ineligible',
                ],
                'label' => 'Autorisé à recevoir des relances',
                'placeholder' => false,
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => RelanceStatisticsFilters::class,
            'csrf_protection' => false,
            'method' => 'GET',
        ]);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }

    /** @return array<string, string> */
    private static function lastRelanceTypeChoices(): array
    {
        $choices = ['Jamais relancés' => 'never'];
        foreach (RelanceType::cases() as $type) {
            $choices[self::relanceTypeLabel($type)] = $type->value;
        }

        return $choices;
    }

    private static function relanceTypeLabel(RelanceType $type): string
    {
        return match ($type) {
            RelanceType::RELANCE_1 => 'Première relance',
            RelanceType::RELANCE_2 => 'Deuxième relance',
            RelanceType::RELANCE_3 => 'Troisième relance',
            RelanceType::RELANCE_LOOP => 'Relance en boucle',
        };
    }
}
