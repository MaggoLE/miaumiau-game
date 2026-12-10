<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A form with only an email address, to ask for a mail with a link.
 *
 * @extends AbstractType<array{email: string}>
 */
final class EmailRequestType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('email', EmailType::class, [
            'label' => 'E-Mail-Adresse',
            'constraints' => [new Assert\NotBlank(), new Assert\Email()],
        ]);
    }
}
