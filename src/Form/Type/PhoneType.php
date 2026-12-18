<?php

namespace App\Form\Type;

use libphonenumber\PhoneNumberUtil;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<mixed>
 */
class PhoneType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $phoneNumberUtil = PhoneNumberUtil::getInstance();
        $supportedRegions = $phoneNumberUtil->getSupportedRegions();
        $countryCodes = [];
        // Indexé par région et non par indicatif, car plusieurs pays partagent le même indicatif (ex : +262 pour La Réunion et Mayotte)
        foreach ($supportedRegions as $region) {
            $country = \Locale::getDisplayRegion('-'.$region, 'en');
            $callingCode = '+'.$phoneNumberUtil->getCountryCodeForRegion($region);
            $countryCodes[$region] = ['code' => $callingCode, 'label' => $country.' ('.$callingCode.')'];
        }
        uasort($countryCodes, static fn (array $a, array $b): int => $a['label'] <=> $b['label']);

        $resolver->setDefaults([
            'expanded' => true,
            'multiple' => true,
            'attr' => ['class' => 'phone-input'],
            'label' => 'Téléphone',
            'help' => 'Format attendu : Veuillez sélectionner le pays pour obtenir l\'indicatif téléphonique, puis saisir le numéro de téléphone au format national (sans l\'indicatif). Exemple pour la France : 0702030405.',
            'countryCodes' => $countryCodes,
        ]);
    }

    public function getParent(): string
    {
        return TelType::class;
    }

    /**
     * @param array<string, mixed> $options
     */
    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['countryCodes'] = $options['countryCodes'];
        $view->vars['selectedRegion'] = 'FR';
        $view->vars['inputNumber'] = '';

        $phoneNumberStr = $form->getNormData();
        if (!empty($phoneNumberStr)) {
            $phoneNumberUtil = PhoneNumberUtil::getInstance();
            try {
                $phoneNumber = $phoneNumberUtil->parse($phoneNumberStr);
                if ($phoneNumberUtil->isPossibleNumber($phoneNumber)) {
                    // Si le numéro ne permet pas de déterminer la région, on prend la région principale de l'indicatif
                    $selectedRegion = $phoneNumberUtil->getRegionCodeForNumber($phoneNumber);
                    if (null === $selectedRegion) {
                        $countryCode = $phoneNumber->getCountryCode();
                        if (null !== $countryCode) {
                            $selectedRegion = $phoneNumberUtil->getRegionCodeForCountryCode($countryCode);
                        }
                    }
                    $view->vars['selectedRegion'] = $selectedRegion ?? 'FR';
                    $view->vars['inputNumber'] = str_pad('', $phoneNumber->getNumberOfLeadingZeros(), '0');
                    $view->vars['inputNumber'] .= $phoneNumber->getNationalNumber();
                } else {
                    $view->vars['inputNumber'] = substr($phoneNumberStr, 3); // Bad numbers re-parsed with french format
                }
            } catch (\Exception $e) {
                $view->vars['inputNumber'] = substr($phoneNumberStr, 3); // Bad numbers re-parsed with french format
            }
        }
    }
}
