<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Booking;
use App\Entity\Review;
use App\Entity\User;
use App\Enum\BookingStatus;
use App\Enum\TripStatus;
use App\Exception\CovoiturageDomainException;
use App\Form\ReviewType;
use App\Repository\BookingRepository;
use App\Service\CancellationService;
use App\Service\ReviewService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class BookingController extends AbstractController
{
    #[Route('/bookings', name: 'app_bookings', methods: ['GET'])]
    #[IsGranted('ROLE_PASSENGER')]
    public function index(
        BookingRepository $bookingRepository,
        CancellationService $cancellationService,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();
        $bookings = $bookingRepository->findByPassenger($user);

        $items = [];
        foreach ($bookings as $booking) {
            $refundPreview = $cancellationService->previewPassengerRefund($booking);
            $canReview = $booking->getTrip()?->getStatus() === TripStatus::COMPLETED
                && in_array($booking->getStatus(), [BookingStatus::COMPLETED, BookingStatus::CONFIRMED], true)
                && !$booking->hasReviewBy($user);

            $items[] = [
                'booking' => $booking,
                'refundPreview' => $refundPreview,
                'canReview' => $canReview,
            ];
        }

        return $this->render('booking/index.html.twig', [
            'items' => $items,
        ]);
    }

    #[Route('/bookings/{id}/cancel', name: 'app_booking_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_PASSENGER')]
    public function cancel(
        Booking $booking,
        Request $request,
        CancellationService $cancellationService,
    ): Response {
        if (!$this->isCsrfTokenValid('cancel_booking_' . $booking->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_bookings');
        }

        /** @var User $user */
        $user = $this->getUser();
        $reason = (string) $request->request->get('reason', '');

        try {
            $updated = $cancellationService->cancelByPassenger((int) $booking->getId(), $user, $reason);
            $this->addFlash(
                'info',
                sprintf(
                    'Réservation %s annulée. Remboursement : %d MAD (%s).',
                    $updated->getReference(),
                    $updated->getRefundAmountMad(),
                    $updated->getPaymentStatus()->label()
                )
            );
        } catch (CovoiturageDomainException|\InvalidArgumentException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('app_bookings');
    }

    #[Route('/bookings/{id}/review', name: 'app_booking_review', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function review(
        Booking $booking,
        Request $request,
        ReviewService $reviewService,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();
        $isPassenger = $booking->getPassenger()?->getId() === $user->getId();
        $isDriver = $booking->getTrip()?->getDriver()?->getId() === $user->getId();

        if (!$isPassenger && !$isDriver) {
            throw $this->createAccessDeniedException('Vous ne participez pas à cette réservation.');
        }

        $targetUser = $isPassenger ? $booking->getTrip()?->getDriver() : $booking->getPassenger();
        $review = new Review();
        $form = $this->createForm(ReviewType::class, $review);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $reviewService->submitReview(
                    $booking,
                    $user,
                    $review->getRating(),
                    $review->getComment()
                );
                $this->addFlash('success', 'Merci ! Votre avis a été publié.');

                return $this->redirectToRoute($isDriver ? 'app_driver_trips' : 'app_bookings');
            } catch (CovoiturageDomainException|\InvalidArgumentException $e) {
                $this->addFlash('danger', $e->getMessage());
            }
        }

        return $this->render('booking/review.html.twig', [
            'booking' => $booking,
            'targetUser' => $targetUser,
            'isDriverReviewing' => $isDriver,
            'form' => $form->createView(),
        ]);
    }
}
