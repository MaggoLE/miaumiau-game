<?php

namespace App\Form;

use App\Account\Avatar;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * The options of the avatar builder, as radio buttons.
 *
 * @extends AbstractType<array{fur: string, pattern: string, eyes: string, accessory: string}>
 */
final class AvatarType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('fur', ChoiceType::class, ['label' => 'Fell', 'expanded' => true, 'choices' => array_flip(array_map(static fn (array $fur): string => $fur[0], Avatar::FURS))])
            ->add('pattern', ChoiceType::class, ['label' => 'Muster', 'expanded' => true, 'choices' => array_flip(Avatar::PATTERNS)])
            ->add('eyes', ChoiceType::class, ['label' => 'Augen', 'expanded' => true, 'choices' => array_flip(array_map(static fn (array $eyes): string => $eyes[0], Avatar::EYES))])
            ->add('accessory', ChoiceType::class, ['label' => 'Accessoire', 'expanded' => true, 'choices' => array_flip(Avatar::ACCESSORIES)]);
    }
}
