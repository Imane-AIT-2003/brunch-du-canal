<?php

namespace App\Entity;

use App\Repository\ReservationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Cycle de vie : en attente → enregistrée → confirmée → prête → terminée
 * (ou annulée à tout moment). Les booléens suivent le MCD ; « isEnAttente » et
 * « isAnnulee » ont été ajoutés pour gérer la liste d'attente et les annulations.
 */
#[ORM\Entity(repositoryClass: ReservationRepository::class)]
#[ORM\Table(name: 'reservation')]
#[ORM\Index(columns: ['date_heure_resa'], name: 'idx_reservation_date')]
class Reservation
{
    public const STATUT_ATTENTE = 'attente';
    public const STATUT_ENREGISTREE = 'enregistree';
    public const STATUT_CONFIRMEE = 'confirmee';
    public const STATUT_PRETE = 'prete';
    public const STATUT_TERMINEE = 'terminee';
    public const STATUT_ANNULEE = 'annulee';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $dateHeureResa;

    #[ORM\Column]
    private int $nbPlace = 1;

    #[ORM\Column]
    private bool $isEnregistree = false;

    #[ORM\Column]
    private bool $isConfirmee = false;

    #[ORM\Column]
    private bool $isPrete = false;

    #[ORM\Column]
    private bool $isTerminee = false;

    #[ORM\Column]
    private bool $isEnAttente = false;

    #[ORM\Column]
    private bool $isAnnulee = false;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\ManyToOne(inversedBy: 'reservations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Client $client = null;

    /** Relation « Concerner ». */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?TableResto $tableResto = null;

    /** Relation « Gérer » : dernier membre de l'équipe ayant traité la réservation. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Utilisateur $utilisateur = null;

    public function __construct()
    {
        $this->dateHeureResa = new \DateTimeImmutable();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDateHeureResa(): \DateTimeImmutable
    {
        return $this->dateHeureResa;
    }

    public function setDateHeureResa(\DateTimeImmutable $dateHeureResa): static
    {
        $this->dateHeureResa = $dateHeureResa;

        return $this;
    }

    public function getNbPlace(): int
    {
        return $this->nbPlace;
    }

    public function setNbPlace(int $nbPlace): static
    {
        $this->nbPlace = $nbPlace;

        return $this;
    }

    public function isEnregistree(): bool
    {
        return $this->isEnregistree;
    }

    public function setIsEnregistree(bool $v): static
    {
        $this->isEnregistree = $v;

        return $this;
    }

    public function isConfirmee(): bool
    {
        return $this->isConfirmee;
    }

    public function setIsConfirmee(bool $v): static
    {
        $this->isConfirmee = $v;

        return $this;
    }

    public function isPrete(): bool
    {
        return $this->isPrete;
    }

    public function setIsPrete(bool $v): static
    {
        $this->isPrete = $v;

        return $this;
    }

    public function isTerminee(): bool
    {
        return $this->isTerminee;
    }

    public function setIsTerminee(bool $v): static
    {
        $this->isTerminee = $v;

        return $this;
    }

    public function isEnAttente(): bool
    {
        return $this->isEnAttente;
    }

    public function setIsEnAttente(bool $v): static
    {
        $this->isEnAttente = $v;

        return $this;
    }

    public function isAnnulee(): bool
    {
        return $this->isAnnulee;
    }

    public function setIsAnnulee(bool $v): static
    {
        $this->isAnnulee = $v;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getClient(): ?Client
    {
        return $this->client;
    }

    public function setClient(?Client $client): static
    {
        $this->client = $client;

        return $this;
    }

    public function getTableResto(): ?TableResto
    {
        return $this->tableResto;
    }

    public function setTableResto(?TableResto $tableResto): static
    {
        $this->tableResto = $tableResto;

        return $this;
    }

    public function getUtilisateur(): ?Utilisateur
    {
        return $this->utilisateur;
    }

    public function setUtilisateur(?Utilisateur $utilisateur): static
    {
        $this->utilisateur = $utilisateur;

        return $this;
    }

    /** Réservation encore « vivante » (ni annulée ni terminée). */
    public function isActive(): bool
    {
        return !$this->isAnnulee && !$this->isTerminee;
    }

    /** Statuts qui consomment des places (et une table) sur le créneau. */
    public const STATUTS_OCCUPANTS = [self::STATUT_ENREGISTREE, self::STATUT_CONFIRMEE, self::STATUT_PRETE];

    public const LIBELLES = [
        self::STATUT_ATTENTE => 'En attente',
        self::STATUT_ENREGISTREE => 'Enregistrée',
        self::STATUT_CONFIRMEE => 'Confirmée',
        self::STATUT_PRETE => 'Table prête',
        self::STATUT_TERMINEE => 'Terminée',
        self::STATUT_ANNULEE => 'Annulée',
    ];

    /**
     * Change le statut en gardant les indicateurs du MCD cohérents :
     * un seul indicateur est vrai à la fois (statut courant).
     */
    public function setStatut(string $statut): static
    {
        $this->isEnAttente = self::STATUT_ATTENTE === $statut;
        $this->isEnregistree = self::STATUT_ENREGISTREE === $statut;
        $this->isConfirmee = self::STATUT_CONFIRMEE === $statut;
        $this->isPrete = self::STATUT_PRETE === $statut;
        $this->isTerminee = self::STATUT_TERMINEE === $statut;
        $this->isAnnulee = self::STATUT_ANNULEE === $statut;

        return $this;
    }

    public function getStatutLibelle(): string
    {
        return self::LIBELLES[$this->getStatut()];
    }

    public function occupeDesPlaces(): bool
    {
        return \in_array($this->getStatut(), self::STATUTS_OCCUPANTS, true);
    }

    public function getStatut(): string
    {
        return match (true) {
            $this->isAnnulee => self::STATUT_ANNULEE,
            $this->isTerminee => self::STATUT_TERMINEE,
            $this->isPrete => self::STATUT_PRETE,
            $this->isConfirmee => self::STATUT_CONFIRMEE,
            $this->isEnregistree => self::STATUT_ENREGISTREE,
            default => self::STATUT_ATTENTE,
        };
    }
}
