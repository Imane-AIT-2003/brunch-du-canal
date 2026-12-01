<?php

namespace App\Controller;

use App\Repository\ReservationRepository;
use App\Service\ReservationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Interface client (sans connexion) : accueil, confirmation et suivi par adresse mail. */
class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home')]
    public function home(): Response
    {
        return $this->render('client/home.html.twig');
    }

    #[Route('/confirmer', name: 'app_confirmer', methods: ['GET', 'POST'])]
    public function confirmer(Request $request, ReservationService $service): Response
    {
        $erreur = null;
        $email = '';
        $resultat = null;

        if ($request->isMethod('POST')) {
            $email = mb_strtolower(trim((string) $request->request->get('email')));
            if (!$this->isCsrfTokenValid('confirmer', (string) $request->request->get('_token'))) {
                $erreur = 'Votre session a expiré, merci de réessayer.';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $erreur = 'Saisissez une adresse mail valide.';
            } else {
                $resultat = $service->confirmerParEmail($email);
                if ($resultat['confirmees']) {
                    return $this->render('client/confirmation.html.twig', ['email' => $email, 'confirmees' => $resultat['confirmees'], 'erreur' => null]);
                }
                $erreur = $resultat['attente']
                    ? 'Votre réservation est toujours sur la liste d’attente : nous vous écrirons dès qu’une table est attribuée.'
                    : 'Aucune réservation ne correspond à cette adresse mail';
            }
        }

        return $this->render('client/confirmation.html.twig', ['email' => $email, 'confirmees' => null, 'erreur' => $erreur]);
    }

    #[Route('/suivi', name: 'app_suivi', methods: ['GET', 'POST'])]
    public function suivi(Request $request, ReservationRepository $reservations, ReservationService $service): Response
    {
        $erreur = null;
        $email = '';
        $liste = null;

        if ($request->isMethod('POST')) {
            $email = mb_strtolower(trim((string) $request->request->get('email')));
            if (!$this->isCsrfTokenValid('suivi', (string) $request->request->get('_token'))) {
                $erreur = 'Votre session a expiré, merci de réessayer.';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $erreur = 'Saisissez une adresse mail valide.';
            } else {
                $service->annulerNonConfirmees();
                $liste = $reservations->parEmail($email);
                if (!$liste) {
                    $erreur = 'Aucune réservation ne correspond à cette adresse mail';
                    $liste = null;
                }
            }
        }

        return $this->render('client/suivi.html.twig', ['email' => $email, 'reservations' => $liste, 'erreur' => $erreur]);
    }
}
