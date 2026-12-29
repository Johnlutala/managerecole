<?php

namespace App\Entity;

use App\Entity\Traits\EntityTrait;
use App\Repository\ControleCoursRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ControleCoursRepository::class)]
#[ORM\Table(name: 'controle_cours', uniqueConstraints: [
    new ORM\UniqueConstraint(name: 'uniq_controle_cours_creneau_date', columns: ['creneau_id', 'date']),
])]
#[ORM\HasLifecycleCallbacks]
class ControleCours
{
    use EntityTrait;

    public const ENSEIGNE = 'enseigne';
    public const NON_TENU = 'non_tenu';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?CreneauHoraire $creneau = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private ?\DateTimeImmutable $date = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $statut = null;

    #[ORM\Column(type: Types::TIME_MUTABLE, nullable: true)]
    private ?\DateTime $heureDebutReelle = null;

    #[ORM\Column(type: Types::TIME_MUTABLE, nullable: true)]
    private ?\DateTime $heureFinReelle = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $observation = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCreneau(): ?CreneauHoraire
    {
        return $this->creneau;
    }

    public function setCreneau(CreneauHoraire $creneau): static
    {
        $this->creneau = $creneau;

        return $this;
    }

    public function getDate(): ?\DateTimeImmutable
    {
        return $this->date;
    }

    public function setDate(\DateTimeImmutable $date): static
    {
        $this->date = $date;

        return $this;
    }

    public function getStatut(): ?string
    {
        return $this->statut;
    }

    public function setStatut(?string $statut): static
    {
        $this->statut = $statut;

        return $this;
    }

    public function getHeureDebutReelle(): ?\DateTime
    {
        return $this->heureDebutReelle;
    }

    public function setHeureDebutReelle(?\DateTime $heure): static
    {
        $this->heureDebutReelle = $heure;

        return $this;
    }

    public function getHeureFinReelle(): ?\DateTime
    {
        return $this->heureFinReelle;
    }

    public function setHeureFinReelle(?\DateTime $heure): static
    {
        $this->heureFinReelle = $heure;

        return $this;
    }

    public function getObservation(): ?string
    {
        return $this->observation;
    }

    public function setObservation(?string $observation): static
    {
        $this->observation = $observation;

        return $this;
    }
}
