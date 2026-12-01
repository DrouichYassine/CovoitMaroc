<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Review;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ReviewType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('rating', ChoiceType::class, [
                'label' => 'Note (sur 5)',
                'choices' => [
                    '5 ★ — Excellent' => 5,
                    '4 ★ — Très bien' => 4,
                    '3 ★ — Correct' => 3,
                    '2 ★ — Moyen' => 2,
                    '1 ★ — Décevant' => 1,
                ],
            ])
            ->add('comment', TextareaType::class, [
                'label' => 'Votre commentaire',
                'required' => false,
                'attr' => ['rows' => 3, 'placeholder' => 'Ponctualité, confort, ambiance...'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Review::class,
        ]);
    }
}
