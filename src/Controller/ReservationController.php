<?php

namespace App\Controller;

use App\Entity\Client;
use App\Repository\ReservationRepository;
use App\Service\DisponibiliteService;
use App\Service\ReservationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Processus de réservation côté client, en 3 étapes :
 * 1. date / heure / nombre de places  2. choix du créneau  3. coordonnées.
 */
#[Route('/reserver')]
class ReservationController extends AbstractController
{
    public function __construct(private DisponibiliteService $disponibilite)
    {
    }

    #[Route('', name: 'app_reserver', methods: ['GET'])]
    public function etape1(Request $request): Response
    {
        $aujourdhui = new \DateTimeImmutable('today');

        return $this->render('reservation/etape1.html.twig', [
            'min' => $aujourdhui->format('Y-m-d'),
            'max' => $aujourdhui->modify('+'.$this->disponibilite->getJoursMax().' days')->format('Y-m-d'),
            'creneaux' => DisponibiliteService::CRENEAUX,
            'places_max' => $this->disponibilite->getPlacesMax(),
            'date' => (string) $request->query->get('date', ''),
            'heure' => (string) $request->query->get('heure', ''),
            'places' => $request->query->getInt('places', 2),
        ]);
    }

    /** Affiche tous les créneaux de la journée avec les places restantes. */
    #[Route('/creneaux', name: 'app_reserver_creneaux', methods: ['GET'])]
    public function etape2(Request $request): Response
    {
        $params = $this->lire($request->query);
        if (\is_string($params)) {
            $this->addFlash('error', $params);

            return $this->redirectToRoute('app_reserver', $request->query->all());
        }
        ['jour' => $jour, 'heure' => $heure, 'places' => $places] = $params;

        $creneaux = $this->disponibilite->creneauxDuJour($jour, $places);
        $choix = null;
        foreach ($creneaux as $c) {
            if ($c['heure'] === $heure) {
                $choix = $c;
            }
        }

        return $this->render('reservation/etape2.html.twig', [
            'date' => $jour->format('Y-m-d'),
            'jour' => $jour,
            'heure' => $heure,
            'places' => $places,
            'creneaux' => $creneaux,
            'choix' => $choix,
            'capacite' => $this->disponibilite->getCapacite(),
        ]);
    }

    #[Route('/informations', name: 'app_reserver_informations', methods: ['GET', 'POST'])]
    public function etape3(Request $request, ReservationService $service): Response
    {
        $post = $request->isMethod('POST');
        $params = $this->lire($post ? $request->request : $request->query);
        if (\is_string($params)) {
            $this->addFlash('error', $params);

            return $this->redirectToRoute('app_reserver');
        }
        ['jour' => $jour, 'heure' => $heure, 'places' => $places] = $params;
        $bag = $post ? $request->request : $request->query;
        $listeAttente = '1' === (string) $bag->get('attente', '0');

        $creneau = $this->disponibilite->creneau($jour->format('Y-m-d'), $heure);
        if (!$creneau || !$this->disponibilite->creneauReservable($creneau)) {
            $this->addFlash('error', 'Ce créneau n’est plus réservable. Choisissez un autre horaire.');

            return $this->redirectToRoute('app_reserver');
        }
        $restantes = $this->disponibilite->placesRestantes($creneau);
        $complet = $restantes < $places;

        $retour = ['date' => $jour->format('Y-m-d'), 'heure' => $heure, 'places' => $places];
        if ($complet && !$listeAttente) {
            // Scénario 2 : on propose liste d'attente / moins de places / autre créneau.
            return $this->redirectToRoute('app_reserver_creneaux', $retour);
        }

        $erreurs = [];
        $saisie = ['pseudo' => '', 'email' => '', 'telephone' => ''];
        if ($post) {
            foreach ($saisie as $cle => $_) {
                $saisie[$cle] = trim((string) $request->request->get($cle, ''));
            }
            $saisie['email'] = mb_strtolower($saisie['email']);

            if (!$this->isCsrfTokenValid('reservation', (string) $request->request->get('_token'))) {
                $erreurs['general'] = 'Votre session a expiré, merci de réessayer.';
            }
            if ('' === $saisie['pseudo'] || mb_strlen($saisie['pseudo']) > 50) {
                $erreurs['pseudo'] = 'Indiquez un pseudonyme (50 caractères maximum).';
            }
            if (!filter_var($saisie['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($saisie['email']) > 100) {
                $erreurs['email'] = 'Saisissez une adresse mail valide.';
            }
            if (!preg_match('/^[0-9+().\s-]{8,20}$/', $saisie['telephone'])) {
                $erreurs['telephone'] = 'Saisissez un numéro de téléphone valide.';
            }

            if (!$erreurs) {
                $client = (new Client())->setPseudo($saisie['pseudo'])->setEmail($saisie['email'])->setTelephone($saisie['telephone']);
                try {
                    $reservation = $service->reserver($client, $creneau, $places, $listeAttente);
                } catch (\DomainException $e) {
                    $this->addFlash('error', $e->getMessage());

                    return $this->redirectToRoute('app_reserver_creneaux', $retour);
                }
                $request->getSession()->set('derniere_reservation', $reservation->getId());

                return $this->redirectToRoute('app_reserver_merci');
            }
        }

        return $this->render('reservation/etape3.html.twig', $retour + [
            'jour' => $jour,
            'attente' => $complet,
            'restantes' => $restantes,
            'saisie' => $saisie,
            'erreurs' => $erreurs,
        ]);
    }

    #[Route('/merci', name: 'app_reserver_merci', methods: ['GET'])]
    public function merci(Request $request, ReservationRepository $reservations): Response|RedirectResponse
    {
        $id = $request->getSession()->get('derniere_reservation');
        $reservation = $id ? $reservations->find($id) : null;
        if (!$reservation) {
            return $this->redirectToRoute('app_home');
        }

        return $this->render('reservation/merci.html.twig', ['reservation' => $reservation]);
    }

    /** @return array{jour:\DateTimeImmutable,heure:string,places:int}|string un message d'erreur si invalide */
    private function lire(InputBag $bag): array|string
    {
        $jour = $this->disponibilite->jour((string) $bag->get('date', ''));
        if (!$jour) {
            return 'Choisissez une date pour voir les créneaux disponibles.';
        }
        if ($erreur = $this->disponibilite->erreurJour($jour)) {
            return $erreur;
        }
        $heure = (string) $bag->get('heure', '');
        if (!\in_array($heure, DisponibiliteService::CRENEAUX, true)) {
            return 'Choisissez une heure pour voir les créneaux disponibles.';
        }
        $places = (int) $bag->get('places', 0);
        if ($places < 1 || $places > $this->disponibilite->getPlacesMax()) {
            return sprintf('Vous pouvez réserver de 1 à %d places.', $this->disponibilite->getPlacesMax());
        }

        return ['jour' => $jour, 'heure' => $heure, 'places' => $places];
    }
}
