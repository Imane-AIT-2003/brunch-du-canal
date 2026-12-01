<?php

namespace App\Service;

use App\Entity\Reservation;
use App\Entity\TableResto;
use App\Repository\ReservationRepository;
use App\Repository\TableRestoRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Règles de disponibilité : 45 couverts par heure, créneaux d'une heure,
 * ouverture du mercredi au dimanche de 9h à 16h.
 */
class DisponibiliteService
{
    /** Dernier créneau à 15h00 (fermeture à 16h00). */
    public const CRENEAUX = ['09:00', '10:00', '11:00', '12:00', '13:00', '14:00', '15:00'];

    public function __construct(
        private ReservationRepository $reservations,
        private TableRestoRepository $tables,
        #[Autowire('%app.capacite_par_heure%')] private int $capacite,
        #[Autowire('%app.places_max_par_reservation%')] private int $placesMax,
        #[Autowire('%app.jours_reservation_max%')] private int $joursMax,
        #[Autowire('%app.delai_reservation_minimum_minutes%')] private int $delaiMinimum,
    ) {
    }

    public function getCapacite(): int
    {
        return $this->capacite;
    }

    public function getPlacesMax(): int
    {
        return $this->placesMax;
    }

    public function getJoursMax(): int
    {
        return $this->joursMax;
    }

    /** Ouvert du mercredi (3) au dimanche (7). */
    public function estJourOuvert(\DateTimeImmutable $jour): bool
    {
        return (int) $jour->format('N') >= 3;
    }

    /** Message d'erreur si la date n'est pas réservable, sinon null. */
    public function erreurJour(\DateTimeImmutable $jour): ?string
    {
        $aujourdhui = new \DateTimeImmutable('today');
        if ($jour < $aujourdhui) {
            return 'Cette date est déjà passée.';
        }
        if ($jour > $aujourdhui->modify('+'.$this->joursMax.' days')) {
            return sprintf('Les réservations sont ouvertes jusqu’à %d jours à l’avance.', $this->joursMax);
        }
        if (!$this->estJourOuvert($jour)) {
            return 'Nous sommes ouverts du mercredi au dimanche. Choisissez un autre jour.';
        }

        return null;
    }

    /** Construit un créneau à partir de « Y-m-d » et « H:i », ou null si invalide. */
    public function creneau(string $date, string $heure): ?\DateTimeImmutable
    {
        if (!\in_array($heure, self::CRENEAUX, true)) {
            return null;
        }
        $dt = \DateTimeImmutable::createFromFormat('!Y-m-d H:i', $date.' '.$heure);

        return $dt && $dt->format('Y-m-d H:i') === $date.' '.$heure ? $dt : null;
    }

    public function jour(string $date): ?\DateTimeImmutable
    {
        $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $dt && $dt->format('Y-m-d') === $date ? $dt : null;
    }

    /** Le créneau est-il encore réservable (pas trop proche / pas passé) ? */
    public function creneauReservable(\DateTimeImmutable $creneau): bool
    {
        return $creneau > (new \DateTimeImmutable())->modify('+'.$this->delaiMinimum.' minutes');
    }

    public function placesRestantes(\DateTimeImmutable $creneau, ?Reservation $exclure = null): int
    {
        return max(0, $this->capacite - $this->reservations->placesOccupees($creneau, $exclure));
    }

    /**
     * Tous les créneaux réservables d'une journée avec leur solde de places.
     *
     * @return list<array{heure:string,occupees:int,restantes:int,suffisant:bool}>
     */
    public function creneauxDuJour(\DateTimeImmutable $jour, int $places): array
    {
        $occupees = $this->reservations->placesOccupeesDuJour($jour);
        $liste = [];
        foreach (self::CRENEAUX as $heure) {
            $creneau = $this->creneau($jour->format('Y-m-d'), $heure);
            if (!$creneau || !$this->creneauReservable($creneau)) {
                continue;
            }
            $prises = $occupees[$heure] ?? 0;
            $restantes = max(0, $this->capacite - $prises);
            $liste[] = ['heure' => $heure, 'occupees' => $prises, 'restantes' => $restantes, 'suffisant' => $restantes >= $places];
        }

        return $liste;
    }

    /**
     * Occupation de toute la journée (back-office), sans filtre sur l'heure.
     *
     * @return list<array{heure:string,occupees:int,capacite:int}>
     */
    public function occupationDuJour(\DateTimeImmutable $jour): array
    {
        $occupees = $this->reservations->placesOccupeesDuJour($jour);

        return array_map(fn (string $h) => ['heure' => $h, 'occupees' => $occupees[$h] ?? 0, 'capacite' => $this->capacite], self::CRENEAUX);
    }

    /**
     * Tables libres sur un créneau, assez grandes pour le groupe.
     *
     * @return TableResto[]
     */
    public function tablesLibres(\DateTimeImmutable $creneau, int $places, ?Reservation $exclure = null): array
    {
        $prises = $this->reservations->tablesOccupees($creneau, $exclure);
        $libres = array_filter(
            $this->tables->toutes(),
            fn (TableResto $t) => $t->getNbPlace() >= $places && !\in_array($t->getId(), $prises, true)
        );
        // La plus petite table qui convient d'abord, pour ne pas gaspiller les grandes.
        usort($libres, fn (TableResto $a, TableResto $b) => ($a->getNbPlace() <=> $b->getNbPlace()) ?: strnatcmp($a->getNumero(), $b->getNumero()));

        return array_values($libres);
    }

    public function tableAutomatique(\DateTimeImmutable $creneau, int $places, ?Reservation $exclure = null): ?TableResto
    {
        return $this->tablesLibres($creneau, $places, $exclure)[0] ?? null;
    }
}
