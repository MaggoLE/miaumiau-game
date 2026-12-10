<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<array{currentPassword: string, confirm: bool}>
 */
final class DeleteAccountType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('currentPassword', PasswordType::class, [
                'label' => 'Passwort',
                'attr' => ['autocomplete' => 'current-password'],
                'constraints' => [new Assert\NotBlank(), new UserPassword(message: 'Das Passwort ist falsch.')],
            ])
            ->add('confirm', CheckboxType::class, [
                'label' => 'Ich möchte mein Konto endgültig löschen.',
                'constraints' => [new Assert\IsTrue(message: 'Bitte bestätige, dass du dein Konto löschen möchtest.')],
            ]);
    }
}
