<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\City;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class TripSearchType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->setMethod('GET')
            ->add('from', EntityType::class, [
                'class' => City::class,
                'choice_label' => 'name',
                'label' => 'Ville de départ',
                'placeholder' => 'Toutes les villes',
                'required' => false,
                'attr' => [
                    'data-city-pair-target' => 'from',
                    'data-action' => 'change->city-pair#sync',
                ],
            ])
            ->add('to', EntityType::class, [
                'class' => City::class,
                'choice_label' => 'name',
                'label' => 'Ville d\'arrivée',
                'placeholder' => 'Toutes les destinations',
                'required' => false,
                'attr' => [
                    'data-city-pair-target' => 'to',
                    'data-action' => 'change->city-pair#sync',
                ],
            ])
            ->add('date', DateType::class, [
                'label' => 'Date',
                'widget' => 'single_text',
                'required' => false,
            ])
            ->add('seats', IntegerType::class, [
                'label' => 'Places',
                'required' => false,
                'empty_data' => '1',
                'data' => 1,
                'attr' => ['min' => 1, 'max' => 7],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'csrf_protection' => false,
        ]);
    }
}
