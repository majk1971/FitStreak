<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Variable;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class VariableType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Nazwa zmiennej',
                'attr' => [
                    'placeholder' => 'np. Waga, Kalorie, Woda',
                    'maxlength' => 100,
                ],
            ])
            ->add('unit', TextType::class, [
                'label' => 'Jednostka (opcjonalnie)',
                'required' => false,
                'attr' => [
                    'placeholder' => 'np. kg, kcal, l',
                    'maxlength' => 30,
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Variable::class,
        ]);
    }
}