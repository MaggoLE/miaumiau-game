<?php

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * An admin creates an account. The player sets the password through the invitation mail.
 *
 * @extends AbstractType<User>
 */
final class AdminUserType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('email', EmailType::class, ['label' => 'E-Mail-Adresse'])
            ->add('playerName', TextType::class, [
                'label' => 'Spielername',
                'help' => '3 bis 20 Zeichen. Der Spieler kann ihn später im Profil ändern.',
                'attr' => ['maxlength' => 20],
            ])
            ->add('admin', CheckboxType::class, ['label' => 'Admin', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => User::class]);
    }
}
