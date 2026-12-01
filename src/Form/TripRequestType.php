<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\City;
use App\Entity\TripRequest;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class TripRequestType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('departureCity', EntityType::class, [
                'class' => City::class,
                'choice_label' => 'name',
                'label' => 'Ville de départ souhaitée',
                'placeholder' => 'Choisir une ville...',
                'required' => true,
                'constraints' => [new NotBlank(message: 'Veuillez choisir une ville de départ.')],
            ])
            ->add('arrivalCity', EntityType::class, [
                'class' => City::class,
                'choice_label' => 'name',
                'label' => 'Ville d\'arrivée souhaitée',
                'placeholder' => 'Choisir une destination...',
                'required' => true,
                'constraints' => [new NotBlank(message: 'Veuillez choisir une ville d\'arrivée.')],
            ])
            ->add('departureMeetingPoint', TextType::class, [
                'label' => 'Point de prise en charge',
                'required' => true,
                'constraints' => [new NotBlank(message: 'Veuillez indiquer le point de prise en charge.')],
                'attr' => ['placeholder' => 'Ex: Gare routière, Université, Centre-ville...'],
            ])
            ->add('arrivalMeetingPoint', TextType::class, [
                'label' => 'Point de dépose souhaité',
                'required' => true,
                'constraints' => [new NotBlank(message: 'Veuillez indiquer le point de dépose.')],
                'attr' => ['placeholder' => 'Ex: Gare Casa-Voyageurs...'],
            ])
            ->add('desiredDepartureAt', DateTimeType::class, [
                'label' => 'Date et heure de départ',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => true,
                'constraints' => [new NotBlank(message: 'Veuillez indiquer la date et l\'heure.')],
            ])
            ->add('seatsRequested', IntegerType::class, [
                'label' => 'Nombre de places',
                'required' => true,
                'constraints' => [new NotBlank(message: 'Veuillez indiquer le nombre de places.')],
                'attr' => ['min' => 1, 'max' => 7],
            ])
            ->add('maxPriceMad', IntegerType::class, [
                'label' => 'Budget (MAD, optionnel)',
                'required' => false,
                'attr' => ['min' => 10, 'placeholder' => 'Auto OSRM si vide'],
            ])
            ->add('notes', TextareaType::class, [
                'label' => 'Précisions pour le conducteur (optionnel)',
                'required' => false,
                'attr' => ['rows' => 2, 'placeholder' => 'Bagages, flexibilité horaire...'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => TripRequest::class,
            'constraints' => [
                new Callback(function (TripRequest $req, ExecutionContextInterface $context): void {
                    if ($req->getDepartureCity() !== null && $req->getArrivalCity() !== null
                        && $req->getDepartureCity()->getId() === $req->getArrivalCity()->getId()) {
                        $context->buildViolation('La ville d\'arrivée doit être différente de la ville de départ.')
                            ->atPath('arrivalCity')
                            ->addViolation();
                    }
                }),
            ],
        ]);
    }
}
