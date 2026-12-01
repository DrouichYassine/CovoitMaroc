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
            ])
            ->add('arrivalCity', EntityType::class, [
                'class' => City::class,
                'choice_label' => 'name',
                'label' => 'Ville d\'arrivée souhaitée',
                'placeholder' => 'Choisir une destination...',
            ])
            ->add('departureMeetingPoint', TextType::class, [
                'label' => 'Point de prise en charge souhaité (optionnel)',
                'required' => false,
                'attr' => ['placeholder' => 'Ex: Gare routière, Université, Centre-ville...'],
            ])
            ->add('arrivalMeetingPoint', TextType::class, [
                'label' => 'Point de dépose souhaité (optionnel)',
                'required' => false,
                'attr' => ['placeholder' => 'Ex: Gare Casa-Voyageurs...'],
            ])
            ->add('desiredDepartureAt', DateTimeType::class, [
                'label' => 'Date et heure de départ souhaitées',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('seatsRequested', IntegerType::class, [
                'label' => 'Nombre de places',
                'attr' => ['min' => 1, 'max' => 7],
            ])
            ->add('maxPriceMad', IntegerType::class, [
                'label' => 'Budget indicatif par place (MAD, optionnel)',
                'required' => false,
                'attr' => ['min' => 10, 'placeholder' => 'Laissez vide pour tarif OSRM conseillé'],
            ])
            ->add('notes', TextareaType::class, [
                'label' => 'Précisions pour le conducteur',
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
