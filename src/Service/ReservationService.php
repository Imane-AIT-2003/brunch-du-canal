<?php

namespace App\Service;

use App\Entity\Client;
use App\Entity\Reservation;
use App\Entity\TableResto;
use App\Entity\Utilisateur;
use App\Repository\ClientRepository;
use App\Repository\ReservationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Cycle de vie d'une réservation :
 * en attente → enregistrée → confirmée → prête → terminée (ou annulée).
 * Les erreurs métier sont signalées par une \DomainException au message lisible.
 */
class ReservationService
{
    public function __construct(
        private EntityManagerInterface $em,
        private ReservationRepository $reservations,
        private ClientRepository $clients,
        private DisponibiliteService $disponibilite,
        private NotificationService $notifications,
        #[Autowire('%app.delai_confirmation_minutes%')] private int $delaiConfirmation,
    ) {
    }

    /**
     * Scénarios 1 et 2 du processus de réservation.
     *
     * @throws \DomainException
     */
    public function reserver(Client $saisie, \DateTimeImmutable $creneau, int $places, bool $listeAttente): Reservation
    {
        if ($places < 1 || $places > $this->disponibilite->getPlacesMax()) {
            throw new \DomainException(sprintf('Vous pouvez réserver de 1 à %d places.', $this->disponibilite->getPlacesMax()));
        }
        if (!$this->disponibilite->creneauReservable($creneau)) {
            throw new \DomainException('Ce créneau n’est plus réservable. Choisissez un autre horaire.');
        }
        if ($erreur = $this->disponibilite->erreurJour($creneau->setTime(0, 0))) {
            throw new \DomainException($erreur);
        }

        // Contrôle rapide hors transaction (une exception dans wrapInTransaction() fermerait l'EntityManager).
        if (!$listeAttente && $this->disponibilite->placesRestantes($creneau) < $places) {
            throw new \DomainException('Ce créneau n’a plus assez de places. Réduisez le nombre de places ou inscrivez-vous sur la liste d’attente.');
        }

        return $this->em->wrapInTransaction(function () use ($saisie, $creneau, $places, $listeAttente): Reservation {
            $restantes = $this->disponibilite->placesRestantes($creneau);
            $reservation = (new Reservation())->setDateHeureResa($creneau)->setNbPlace($places);

            if ($restantes >= $places) {
                // Scénario 1 : une table adaptée est attribuée automatiquement si possible,
                // sinon l'équipe l'attribuera depuis le back-office.
                $reservation->setStatut(Reservation::STATUT_ENREGISTREE);
                $reservation->setTableResto($this->disponibilite->tableAutomatique($creneau, $places));
            } elseif ($listeAttente) {
                // Scénario 2 : inscription sur la liste d'attente (aucune place consommée).
                $reservation->setStatut(Reservation::STATUT_ATTENTE);
            } else {
                throw new \DomainException('Ce créneau n’a plus assez de places. Réduisez le nombre de places ou inscrivez-vous sur la liste d’attente.');
            }

            // Un client est identifié par son adresse mail.
            $client = $this->clients->findOneByEmail($saisie->getEmail()) ?? $saisie;
            $client->setPseudo($saisie->getPseudo())->setTelephone($saisie->getTelephone());
            $this->em->persist($client);
            $reservation->setClient($client);
            $this->em->persist($reservation);
            $this->em->flush();

            if (Reservation::STATUT_ATTENTE === $reservation->getStatut()) {
                $this->notifications->inscritListeAttente($reservation);
            } else {
                $this->notifications->reservationEnregistree($reservation);
            }

            return $reservation;
        });
    }

    /**
     * Processus de confirmation : « enregistrée » → « confirmée » à partir de l'adresse mail.
     *
     * @return array{confirmees: Reservation[], attente: Reservation[]}
     */
    public function confirmerParEmail(string $email): array
    {
        $this->annulerNonConfirmees();
        $limite = (new \DateTimeImmutable())->modify('+'.$this->delaiConfirmation.' minutes');

        $confirmees = [];
        $attente = [];
        foreach ($this->reservations->parEmail($email) as $reservation) {
            if ($reservation->getDateHeureResa() <= $limite) {
                continue;
            }
            if (Reservation::STATUT_ENREGISTREE === $reservation->getStatut()) {
                $reservation->setStatut(Reservation::STATUT_CONFIRMEE);
                $confirmees[] = $reservation;
            } elseif (Reservation::STATUT_ATTENTE === $reservation->getStatut()) {
                $attente[] = $reservation;
            }
        }
        $this->em->flush();
        foreach ($confirmees as $reservation) {
            $this->notifications->reservationConfirmee($reservation);
        }

        return ['confirmees' => $confirmees, 'attente' => $attente];
    }

    /**
     * Liste d'attente (ou changement de table) : attribue une table.
     * Une réservation en attente devient « enregistrée » et le client est prévenu.
     *
     * @throws \DomainException
     */
    public function attribuerTable(Reservation $reservation, TableResto $table, Utilisateur $auteur): void
    {
        $statut = $reservation->getStatut();
        if (!\in_array($statut, [Reservation::STATUT_ATTENTE, Reservation::STATUT_ENREGISTREE, Reservation::STATUT_CONFIRMEE], true)) {
            throw new \DomainException('Une table ne peut plus être attribuée à cette réservation.');
        }
        $creneau = $reservation->getDateHeureResa();
        if ($table->getNbPlace() < $reservation->getNbPlace()) {
            throw new \DomainException(sprintf('La table n° %s est trop petite pour %d personnes.', $table->getNumero(), $reservation->getNbPlace()));
        }
        if (\in_array($table->getId(), $this->reservations->tablesOccupees($creneau, $reservation), true)) {
            throw new \DomainException(sprintf('La table n° %s est déjà prise sur ce créneau.', $table->getNumero()));
        }
        if (Reservation::STATUT_ATTENTE === $statut && $this->disponibilite->placesRestantes($creneau) < $reservation->getNbPlace()) {
            throw new \DomainException('Il n’y a pas assez de places restantes sur ce créneau pour valider cette réservation.');
        }

        $reservation->setTableResto($table)->setUtilisateur($auteur);
        if (Reservation::STATUT_ATTENTE === $statut) {
            $reservation->setStatut(Reservation::STATUT_ENREGISTREE);
        }
        $this->em->flush();

        if (Reservation::STATUT_ATTENTE === $statut) {
            $this->notifications->tableAttribuee($reservation);
        }
    }

    /** @throws \DomainException */
    public function marquerPrete(Reservation $reservation, Utilisateur $auteur): void
    {
        if (Reservation::STATUT_CONFIRMEE !== $reservation->getStatut()) {
            throw new \DomainException('Seule une réservation confirmée peut passer en « table prête ».');
        }
        if (!$reservation->getTableResto()) {
            throw new \DomainException('Attribuez d’abord une table à cette réservation.');
        }
        $reservation->setStatut(Reservation::STATUT_PRETE)->setUtilisateur($auteur);
        $this->em->flush();
        $this->notifications->tablePrete($reservation);
    }

    /** Libère la table. @throws \DomainException */
    public function terminer(Reservation $reservation, Utilisateur $auteur): void
    {
        if (!\in_array($reservation->getStatut(), [Reservation::STATUT_CONFIRMEE, Reservation::STATUT_PRETE], true)) {
            throw new \DomainException('Seule une réservation confirmée ou prête peut être terminée.');
        }
        $reservation->setStatut(Reservation::STATUT_TERMINEE)->setUtilisateur($auteur);
        $this->em->flush();
    }

    /** @throws \DomainException */
    public function annuler(Reservation $reservation, Utilisateur $auteur): void
    {
        if (!$reservation->isActive()) {
            throw new \DomainException('Cette réservation est déjà clôturée.');
        }
        $reservation->setStatut(Reservation::STATUT_ANNULEE)->setUtilisateur($auteur);
        $this->em->flush();
        $this->notifications->annulee($reservation, 'Votre réservation a été annulée par notre équipe. N’hésitez pas à nous contacter ou à réserver un autre créneau.');
    }

    /**
     * Annule les réservations non confirmées 5 minutes avant l'heure d'arrivée
     * (les inscrits en liste d'attente sans table à ce moment-là sont aussi clôturés).
     *
     * @return int nombre de réservations annulées
     */
    public function annulerNonConfirmees(): int
    {
        $limite = (new \DateTimeImmutable())->modify('+'.$this->delaiConfirmation.' minutes');
        $aAnnuler = $this->reservations->aAnnuler($limite);
        foreach ($aAnnuler as $reservation) {
            $reservation->setStatut(Reservation::STATUT_ANNULEE);
        }
        if ($aAnnuler) {
            $this->em->flush();
        }
        foreach ($aAnnuler as $reservation) {
            $this->notifications->annulee($reservation, 'Votre réservation n’a pas été confirmée au plus tard 5 minutes avant votre heure d’arrivée : elle a donc été annulée.');
        }

        return \count($aAnnuler);
    }
}
