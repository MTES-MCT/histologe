<?php

namespace App\Form;

use App\Entity\Bailleur;
use App\Entity\BailleurTerritory;
use App\Entity\Territory;
use App\Repository\BailleurRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Transfert des signalements d'un bailleur vers un autre bailleur.
 *
 * Option `territories` : territoires des signalements du bailleur d'origine.
 * S'il y en a plusieurs, un champ `territory` permet de choisir le territoire dont les signalements sont transférés,
 * et la liste des bailleurs est filtrée côté client sur ce territoire (attribut `data-territory-ids`).
 *
 * @extends AbstractType<mixed>
 */
class TransferSignalementsToBailleurType extends AbstractType
{
    /**
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var array<int, Territory> $territories */
        $territories = $options['territories'];
        /** @var Bailleur $currentBailleur */
        $currentBailleur = $options['current_bailleur'];

        if (\count($territories) > 1) {
            $builder->add('territory', EntityType::class, [
                'class' => Territory::class,
                'choices' => $territories,
                'choice_label' => 'zipAndName',
                'label' => 'Territoire',
                'help' => 'Seuls les signalements de ce territoire seront transférés.',
                'placeholder' => 'Sélectionnez un territoire',
                'required' => false,
                'attr' => ['data-transfer-territory-select' => ''],
                'constraints' => [
                    new Assert\NotBlank(message: 'Veuillez sélectionner le territoire.'),
                ],
            ]);
        }

        $builder->add('newBailleur', EntityType::class, [
            'label' => 'Nouveau bailleur',
            'help' => 'Sélectionnez le bailleur vers lequel vous souhaitez transférer les signalements.',
            'class' => Bailleur::class,
            'query_builder' => static fn (BailleurRepository $bailleurRepository) => $bailleurRepository->getTransferTargetsQueryBuilder($territories, $currentBailleur),
            'choice_label' => 'name',
            'choice_attr' => static fn (Bailleur $bailleur) => [
                'data-territory-ids' => implode(',', $bailleur->getBailleurTerritories()
                    ->map(static fn (BailleurTerritory $bailleurTerritory) => $bailleurTerritory->getTerritory()->getId())
                    ->toArray()),
            ],
            'placeholder' => 'Sélectionnez un bailleur',
            'required' => false,
            'attr' => ['data-transfer-bailleur-select' => ''],
            'constraints' => [
                new Assert\NotBlank(message: 'Veuillez sélectionner le nouveau bailleur.'),
            ],
        ]);

        $builder->addEventListener(FormEvents::POST_SUBMIT, static function (FormEvent $event) use ($territories): void {
            $form = $event->getForm();
            $newBailleur = $form->get('newBailleur')->getData();
            $territory = self::getSelectedTerritory($form, $territories);
            if (!$newBailleur instanceof Bailleur || null === $territory) {
                return;
            }
            $isOnTerritory = $newBailleur->getBailleurTerritories()->exists(
                static fn (int $key, BailleurTerritory $bailleurTerritory) => $bailleurTerritory->getTerritory() === $territory
            );
            if (!$isOnTerritory) {
                $form->get('newBailleur')->addError(new FormError('Le bailleur sélectionné n\'est pas présent sur le territoire '.$territory->getZipAndName().'.'));
            }
        });
    }

    /**
     * @param FormInterface<mixed>  $form
     * @param array<int, Territory> $territories
     */
    public static function getSelectedTerritory(FormInterface $form, array $territories): ?Territory
    {
        if ($form->has('territory')) {
            return $form->get('territory')->getData();
        }

        return $territories[0] ?? null;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'csrf_token_id' => 'transfer_signalements_to_bailleur_type',
        ]);
        $resolver->setRequired(['territories', 'current_bailleur']);
        $resolver->setAllowedTypes('territories', Territory::class.'[]');
        $resolver->setAllowedTypes('current_bailleur', Bailleur::class);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
