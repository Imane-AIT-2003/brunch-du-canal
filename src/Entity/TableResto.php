<?php

namespace App\Entity;

use App\Repository\TableRestoRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: TableRestoRepository::class)]
#[ORM\Table(name: 'table_resto')]
class TableResto
{
    public const EMPLACEMENTS = ['Verrière', 'Canal'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 50, unique: true)]
    private string $numero = '';

    #[ORM\Column(length: 50)]
    private string $emplacement = 'Verrière';

    #[ORM\Column]
    private int $nbPlace = 2;

    /** Serveur responsable de la table (relation « Organiser »). */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Utilisateur $serveur = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumero(): string
    {
        return $this->numero;
    }

    public function setNumero(string $numero): static
    {
        $this->numero = $numero;

        return $this;
    }

    public function getEmplacement(): string
    {
        return $this->emplacement;
    }

    public function setEmplacement(string $emplacement): static
    {
        $this->emplacement = $emplacement;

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

    public function getServeur(): ?Utilisateur
    {
        return $this->serveur;
    }

    public function setServeur(?Utilisateur $serveur): static
    {
        $this->serveur = $serveur;

        return $this;
    }

    public function getLibelle(): string
    {
        return sprintf('Table n° %s · %s · %d place%s', $this->numero, $this->emplacement, $this->nbPlace, $this->nbPlace > 1 ? 's' : '');
    }
}
