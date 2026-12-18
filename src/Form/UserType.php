<?php

namespace App\Form;

use App\Entity\Partner;
use App\Entity\Territory;
use App\Entity\User;
use App\Form\Type\TerritoryChoiceType;
use App\Repository\PartnerRepository;
use App\Repository\TerritoryRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * @extends AbstractType<User>
 */
class UserType extends AbstractType
{
    public function __construct(
        private PartnerRepository $partnerRepository,
        private TerritoryRepository $territoryRepository,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var User $user */
        $user = $options['data'];
        $territory = $user->getFirstTerritoryOrNull();

        $builder
            ->add('email', EmailType::class, [
                'disabled' => !$options['can_edit_email'],
                'label' => 'Adresse e-mail',
                'required' => true,
                'help' => 'L\'adresse e-mail ne peut pas être modifiée',
            ])
            ->add('nom', TextType::class, [
                'label' => 'Nom',
                'required' => true,
            ])
            ->add('prenom', TextType::class, [
                'label' => 'Prénom',
                'required' => true,
            ]);

        $builder->add('territory', TerritoryChoiceType::class, [
            'mapped' => false,
            'data' => $territory,
            'label' => 'Territoire',
            'help' => 'Sélectionnez un territoire pour afficher les partenaires.',
        ]);
        /** @param FormInterface<User> $form */
        $formModifier = function (FormInterface $form, ?Territory $territory = null) use ($user) {
            $partners = null === $territory ?
            $this->partnerRepository->findAllWithoutTerritory()
            : $this->partnerRepository->findAllList($territory);
            $form->add('tempPartner', EntityType::class, [
                'class' => Partner::class,
                'choices' => $partners,
                'data' => $user->getPartners()->count() ? $user->getPartners()->first() : null,
                'mapped' => false,
                'choice_label' => 'nom',
                'placeholder' => 'Aucun partenaire',
                'label' => 'Partenaire',
                'required' => false,
            ]);
        };

        $builder->addEventListener(FormEvents::PRE_SET_DATA, static function (FormEvent $event) use ($formModifier) {
            $data = $event->getData();
            $territory = $data->getFirstTerritoryOrNull();
            $formModifier($event->getForm(), $territory);
        });
        $builder->addEventListener(FormEvents::PRE_SUBMIT, function (FormEvent $event) use ($formModifier) {
            $formModifier($event->getForm(), $this->territoryRepository->find($event->getData()['territory']));
        });
        $builder->get('territory')->addEventListener(
            FormEvents::POST_SUBMIT,
            static function (FormEvent $event) use ($formModifier) {
                $territory = $event->getForm()->getData();
                /** @var FormInterface<User> $formParent */
                $formParent = $event->getForm()->getParent();
                $formModifier($formParent, $territory);
            }
        );
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            'can_edit_email' => false,
            'attr' => [
                'id' => 'account_user',
                'class' => 'needs-validation',
                'novalidate' => 'true',
            ],
            'constraints' => [
                new Assert\Callback(callback: [$this, 'validateTerritory'], groups: ['Default', 'user_partner']),
                new Assert\Callback(callback: [$this, 'validatePartner'], groups: ['Default', 'user_partner']),
            ],
            'validation_groups' => static function (Options $options): array {
                return $options['can_edit_email'] ? ['Default'] : ['user_partner'];
            },
        ]);
    }

    public function validateTerritory(mixed $value, ExecutionContextInterface $context): void
    {
        if ($value instanceof User) {
            $user = $value;
            $form = $context->getRoot();
            $territory = $form->get('territory')->getData();

            if ((null === $territory)
            && (\in_array('ROLE_USER_PARTNER', $user->getRoles())
            || \in_array('ROLE_ADMIN_PARTNER', $user->getRoles())
            || \in_array('ROLE_ADMIN_TERRITORY', $user->getRoles()))) {
                $context->buildViolation('Le territoire doit être renseigné')
                    ->atPath('territory')
                    ->addViolation();
            }
        }
    }

    public function validatePartner(mixed $value, ExecutionContextInterface $context): void
    {
        if ($value instanceof User) {
            $user = $value;
            $form = $context->getRoot();
            $tempPartner = $form->get('tempPartner')->getData();

            if ((null === $tempPartner)
            && (\in_array('ROLE_USER_PARTNER', $user->getRoles())
            || \in_array('ROLE_ADMIN_PARTNER', $user->getRoles())
            || \in_array('ROLE_ADMIN_TERRITORY', $user->getRoles()))) {
                $context->buildViolation('Le partenaire doit être renseigné')
                    ->atPath('tempPartner')
                    ->addViolation();
            }
        }
    }
}
