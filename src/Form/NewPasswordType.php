<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * @extends AbstractType<array{plainPassword: string}>
 */
final class NewPasswordType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('plainPassword', RepeatedType::class, [
            'type' => PasswordType::class,
            'invalid_message' => 'Die beiden Passwörter stimmen nicht überein.',
            'first_options' => [
                'label' => 'Neues Passwort',
                'help' => 'Mindestens '.RegistrationType::MIN_PASSWORD_LENGTH.' Zeichen.',
                'attr' => ['autocomplete' => 'new-password'],
            ],
            'second_options' => [
                'label' => 'Neues Passwort wiederholen',
                'attr' => ['autocomplete' => 'new-password'],
            ],
            'constraints' => RegistrationType::passwordConstraints(),
        ]);
    }
}
