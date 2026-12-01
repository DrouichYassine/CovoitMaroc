<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\TripRequest;
use App\Entity\User;
use App\Exception\CovoiturageDomainException;
use App\Form\TripRequestType;
use App\Repository\TripRequestRepository;
use App\Service\TripRequestService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_PASSENGER')]
#[Route('/requests')]
final class TripRequestController extends AbstractController
{
    #[Route('', name: 'app_trip_requests', methods: ['GET'])]
    public function index(TripRequestRepository $tripRequestRepository): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        return $this->render('request/index.html.twig', [
            'requests' => $tripRequestRepository->findByPassenger($user),
        ]);
    }

    #[Route('/new', name: 'app_trip_request_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $tripRequest = (new TripRequest())->setPassenger($user);
        $form = $this->createForm(TripRequestType::class, $tripRequest);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($tripRequest);
            $entityManager->flush();

            $this->addFlash('success', 'Votre demande de trajet a été publiée ! Un conducteur pourra bientôt la prendre en charge.');

            return $this->redirectToRoute('app_trip_requests');
        }

        return $this->render('request/new.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}/cancel', name: 'app_trip_request_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cancel(
        TripRequest $tripRequest,
        Request $request,
        TripRequestService $tripRequestService,
    ): Response {
        if (!$this->isCsrfTokenValid('cancel_request_' . $tripRequest->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_trip_requests');
        }

        /** @var User $user */
        $user = $this->getUser();

        try {
            $tripRequestService->cancelRequest($tripRequest, $user);
            $this->addFlash('info', 'Demande de trajet annulée.');
        } catch (CovoiturageDomainException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('app_trip_requests');
    }
}
