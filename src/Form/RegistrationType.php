<?php

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<User>
 */
final class RegistrationType extends AbstractType
{
    public const int MIN_PASSWORD_LENGTH = 8;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('email', EmailType::class, ['label' => 'E-Mail-Adresse'])
            ->add('playerName', TextType::class, [
                'label' => 'Spielername',
                'help' => '3 bis 20 Zeichen. So heißt du am Spieltisch.',
                'attr' => ['maxlength' => 20],
            ])
            ->add('plainPassword', PasswordType::class, [
                'label' => 'Passwort',
                'help' => 'Mindestens '.self::MIN_PASSWORD_LENGTH.' Zeichen.',
                'mapped' => false,
                'attr' => ['autocomplete' => 'new-password'],
                'constraints' => self::passwordConstraints(),
            ]);
    }

    /**
     * @return list<\Symfony\Component\Validator\Constraint>
     */
    public static function passwordConstraints(): array
    {
        return [
            new Assert\NotBlank(),
            // The upper limit protects the password hasher from very long input.
            new Assert\Length(min: self::MIN_PASSWORD_LENGTH, max: 4096),
            new Assert\PasswordStrength(),
        ];
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => User::class]);
    }
}
