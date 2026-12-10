<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<array{image: \Symfony\Component\HttpFoundation\File\UploadedFile}>
 */
final class AvatarImageType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('image', FileType::class, [
            'label' => 'Bild',
            'help' => 'JPG, PNG oder WebP, höchstens 2 MB. Das Bild wird quadratisch zugeschnitten.',
            'attr' => ['accept' => 'image/jpeg,image/png,image/webp'],
            'constraints' => [
                new Assert\NotBlank(message: 'Bitte wähle ein Bild aus.'),
                new Assert\Image(
                    maxSize: '2M',
                    mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
                    mimeTypesMessage: 'Bitte lade ein Bild im Format JPG, PNG oder WebP hoch.',
                    minWidth: 64,
                    minHeight: 64,
                    // Limits the memory for decoding: 6000 × 6000 pixels need about 140 MB.
                    maxPixels: 36_000_000,
                ),
            ],
        ]);
    }
}
