<?php

namespace App\Controller\Admin;

use App\Entity\Reservation;
use App\Repository\ReservationRepository;
use App\Repository\TableRestoRepository;
use App\Service\DisponibiliteService;
use App\Service\ReservationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Gestion des réservations par la gérante et les serveurs. */
#[IsGranted('ROLE_SERVEUR')]
class AdminReservationController extends AbstractController
{
    private const ONGLETS = [
        'enregistrees' => ['Enregistrées', [Reservation::STATUT_ENREGISTREE]],
        'attente' => ['Liste d’attente', [Reservation::STATUT_ATTENTE]],
        'confirmees' => ['Confirmées', [Reservation::STATUT_CONFIRMEE, Reservation::STATUT_PRETE]],
        'historique' => ['Terminées & annulées', [Reservation::STATUT_TERMINEE, Reservation::STATUT_ANNULEE]],
    ];

    #[Route('/admin', name: 'admin_index')]
    public function index(): RedirectResponse
    {
        return $this->redirectToRoute('admin_reservations');
    }

    #[Route('/admin/reservations', name: 'admin_reservations', methods: ['GET'])]
    public function liste(Request $request, ReservationRepository $repo, ReservationService $service, DisponibiliteService $dispo): Response
    {
        $service->annulerNonConfirmees();

        $onglet = (string) $request->query->get('onglet', 'enregistrees');
        if (!isset(self::ONGLETS[$onglet])) {
            $onglet = 'enregistrees';
        }
        $jour = $dispo->jour((string) $request->query->get('date', ''));
        $aujourdhui = new \DateTimeImmutable('today');
        $historique = 'historique' === $onglet;

        $reservations = $repo->rechercher(self::ONGLETS[$onglet][1], $jour, $historique || $jour ? null : $aujourdhui, $historique);

        // Tables encore libres pour chaque réservation (attribution / changement de table).
        $tablesLibres = [];
        if (!$historique) {
            foreach ($reservations as $r) {
                if (Reservation::STATUT_ATTENTE === $r->getStatut() || null === $r->getTableResto()) {
                    $tablesLibres[$r->getId()] = $dispo->tablesLibres($r->getDateHeureResa(), $r->getNbPlace(), $r);
                }
            }
        }

        $onglets = [];
        foreach (self::ONGLETS as $cle => [$libelle, $statuts]) {
            $onglets[$cle] = ['libelle' => $libelle, 'nombre' => $repo->compter($statuts, 'historique' === $cle ? null : $aujourdhui)];
        }

        $jourOccupation = $jour ?? $aujourdhui;

        return $this->render('admin/reservations.html.twig', [
            'onglet' => $onglet,
            'onglets' => $onglets,
            'reservations' => $reservations,
            'tables_libres' => $tablesLibres,
            'jour' => $jour,
            'occupation' => $dispo->estJourOuvert($jourOccupation) ? $dispo->occupationDuJour($jourOccupation) : [],
            'jour_occupation' => $jourOccupation,
            'ouvert' => $dispo->estJourOuvert($jourOccupation),
        ]);
    }

    #[Route('/admin/reservations/{id}/attribuer', name: 'admin_reservation_attribuer', methods: ['POST'])]
    public function attribuer(Reservation $reservation, Request $request, ReservationService $service, TableRestoRepository $tables): RedirectResponse
    {
        return $this->action($request, $reservation, function () use ($request, $reservation, $service, $tables) {
            $table = $tables->find((int) $request->request->get('table'));
            if (!$table) {
                throw new \DomainException('Choisissez une table.');
            }
            $attente = Reservation::STATUT_ATTENTE === $reservation->getStatut();
            $service->attribuerTable($reservation, $table, $this->getUser());

            return $attente
                ? 'Table attribuée : la réservation est enregistrée et le client a été prévenu par mail.'
                : 'Table mise à jour.';
        });
    }

    #[Route('/admin/reservations/{id}/prete', name: 'admin_reservation_prete', methods: ['POST'])]
    public function prete(Reservation $reservation, Request $request, ReservationService $service): RedirectResponse
    {
        return $this->action($request, $reservation, function () use ($reservation, $service) {
            $service->marquerPrete($reservation, $this->getUser());

            return 'Table prête : le client a été notifié.';
        });
    }

    #[Route('/admin/reservations/{id}/terminer', name: 'admin_reservation_terminer', methods: ['POST'])]
    public function terminer(Reservation $reservation, Request $request, ReservationService $service): RedirectResponse
    {
        return $this->action($request, $reservation, function () use ($reservation, $service) {
            $service->terminer($reservation, $this->getUser());

            return 'Réservation terminée : la table est libérée.';
        });
    }

    #[Route('/admin/reservations/{id}/annuler', name: 'admin_reservation_annuler', methods: ['POST'])]
    public function annuler(Reservation $reservation, Request $request, ReservationService $service): RedirectResponse
    {
        return $this->action($request, $reservation, function () use ($reservation, $service) {
            $service->annuler($reservation, $this->getUser());

            return 'Réservation annulée : le client a été prévenu.';
        });
    }

    /** Vérifie le jeton CSRF, exécute l'action et revient sur l'onglet d'origine. */
    private function action(Request $request, Reservation $reservation, callable $traitement): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('resa'.$reservation->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Session expirée, merci de réessayer.');
        } else {
            try {
                $this->addFlash('success', $traitement());
            } catch (\DomainException $e) {
                $this->addFlash('error', $e->getMessage());
            }
        }

        $retour = array_filter([
            'onglet' => (string) $request->request->get('onglet', ''),
            'date' => (string) $request->request->get('date', ''),
        ]);

        return $this->redirectToRoute('admin_reservations', $retour);
    }
}
