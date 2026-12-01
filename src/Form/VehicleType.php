<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Vehicle;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class VehicleType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('brand', TextType::class, ['label' => 'Marque', 'attr' => ['placeholder' => 'Dacia, Renault, Peugeot...']])
            ->add('model', TextType::class, ['label' => 'Modèle', 'attr' => ['placeholder' => 'Sandero, Clio 5...']])
            ->add('color', TextType::class, ['label' => 'Couleur', 'attr' => ['placeholder' => 'Gris, Blanc...']])
            ->add('plateNumber', TextType::class, ['label' => 'Immatriculation', 'attr' => ['placeholder' => '12345-A-33']])
            ->add('totalSeats', IntegerType::class, [
                'label' => 'Places passagers proposées',
                'attr' => ['min' => 1, 'max' => 7],
            ])
            ->add('comfortOptions', ChoiceType::class, [
                'label' => 'Équipements et confort',
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'choices' => [
                    'Climatisation' => 'Climatisation',
                    'Non-fumeur' => 'Non-fumeur',
                    'Bagages moyens' => 'Bagages moyens',
                    'Grand coffre' => 'Grand coffre',
                    'Prise USB' => 'USB',
                    'Musique' => 'Musique',
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Vehicle::class,
        ]);
    }
}
