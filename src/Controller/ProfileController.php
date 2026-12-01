<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Enum\TripStatus;
use App\Form\ProfileFormType;
use App\Repository\ReviewRepository;
use App\Repository\TripRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class ProfileController extends AbstractController
{
    #[Route('/profile', name: 'app_profile', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function edit(Request $request, EntityManagerInterface $entityManager): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        $form = $this->createForm(ProfileFormType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();
            $this->addFlash('success', 'Profil mis à jour.');

            return $this->redirectToRoute('app_profile');
        }

        return $this->render('profile/edit.html.twig', [
            'user' => $user,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/users/{id}', name: 'app_user_profile', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(
        User $user,
        ReviewRepository $reviewRepository,
        TripRepository $tripRepository,
    ): Response {
        $reviews = $reviewRepository->findReceivedByUser($user);
        $completedDriven = 0;
        foreach ($tripRepository->findByDriver($user) as $trip) {
            if ($trip->getStatus() === TripStatus::COMPLETED) {
                ++$completedDriven;
            }
        }

        return $this->render('profile/show.html.twig', [
            'profileUser' => $user,
            'reviews' => $reviews,
            'completedDrivenCount' => $completedDriven,
        ]);
    }
}
