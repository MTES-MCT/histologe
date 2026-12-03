<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<mixed>
 */
class TesseractType extends AbstractType
{
    /**
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('file', FileType::class, [
                'label' => 'Fichier à analyser',
                'required' => true,
                'help' => 'Extensions acceptées : PDF, JPG ou PNG (max 25 Mo)',
                'constraints' => [
                    new Assert\File(
                        maxSize : '25M',
                        mimeTypes : [
                            'application/pdf',
                            'image/jpeg',
                            'image/png',
                        ],
                        mimeTypesMessage : 'Veuillez télécharger un fichier PDF, JPG ou PNG valide',
                    ),
                ],
            ])
            ->add('outputType', ChoiceType::class, [
                'label' => 'Type de sortie',
                'choices' => [
                    'Texte brut' => 'txt',
                    'TSV' => 'tsv',
                    'HOCR' => 'hocr',
                ],
                'required' => true,
            ])
            ->add('submit', SubmitType::class, [
                'label' => 'Analyser',
            ]);
    }
}
