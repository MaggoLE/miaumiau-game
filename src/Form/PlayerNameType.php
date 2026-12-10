<?php

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<array{playerName: string}>
 */
final class PlayerNameType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('playerName', TextType::class, [
            'label' => 'Spielername',
            'help' => '3 bis 20 Zeichen. Laufende Spiele zeigen den neuen Namen.',
            'attr' => ['maxlength' => 20],
            'constraints' => [
                new Assert\NotBlank(),
                new Assert\Length(min: 3, max: 20),
                new Assert\Regex(User::PLAYER_NAME_PATTERN, message: User::PLAYER_NAME_MESSAGE),
            ],
        ]);
    }
}
