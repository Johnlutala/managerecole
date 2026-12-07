<?php

namespace App\Entity;

use App\Entity\Traits\EntityTrait;
use App\Repository\RemunerationPersonnelRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: RemunerationPersonnelRepository::class)]
#[ORM\HasLifecycleCallbacks]
class RemunerationPersonnel
{
    use EntityTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Ecole $ecole = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Professeur $professeur = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $personnel = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Personnel $fiche = null;

    #[ORM\Column(length: 150)]
    private string $libelle = '';

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2)]
    private string $montant = '0.00';

    #[ORM\Column(length: 3)]
    private string $devise = 'USD';

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEcole(): ?Ecole
    {
        return $this->ecole;
    }

    public function setEcole(?Ecole $ecole): static
    {
        $this->ecole = $ecole;

        return $this;
    }

    public function getProfesseur(): ?Professeur
    {
        return $this->professeur;
    }

    public function setProfesseur(?Professeur $professeur): static
    {
        $this->professeur = $professeur;

        return $this;
    }

    public function getPersonnel(): ?User
    {
        return $this->personnel;
    }

    public function setPersonnel(?User $personnel): static
    {
        $this->personnel = $personnel;

        return $this;
    }

    public function getFiche(): ?Personnel
    {
        return $this->fiche;
    }

    public function setFiche(?Personnel $fiche): static
    {
        $this->fiche = $fiche;

        return $this;
    }

    public function getLibelle(): string
    {
        return $this->libelle;
    }

    public function setLibelle(string $libelle): static
    {
        $this->libelle = $libelle;

        return $this;
    }

    public function getMontant(): string
    {
        return $this->montant;
    }

    public function setMontant(string $montant): static
    {
        $this->montant = $montant;

        return $this;
    }

    public function getDevise(): string
    {
        return $this->devise;
    }

    public function setDevise(string $devise): static
    {
        $this->devise = $devise;

        return $this;
    }

    public function getBeneficiaireLabel(): string
    {
        if ($this->professeur) {
            return trim($this->professeur->getNom().' '.$this->professeur->getPostnom().' '.$this->professeur->getPrenom());
        }
        if ($this->fiche) {
            return $this->fiche->getNomComplet();
        }
        if ($this->personnel) {
            $name = trim(($this->personnel->getLastname() ?? '').' '.($this->personnel->getFirstname() ?? ''));

            return $name !== '' ? $name : (string) $this->personnel->getUsername();
        }

        return '—';
    }
}
