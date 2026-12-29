<?php

namespace App\Entity;

use App\Entity\Traits\EntityTrait;
use App\Repository\PaiementPersonnelRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: PaiementPersonnelRepository::class)]
#[ORM\Index(name: 'IDX_PAIEMENT_PERSONNEL_MOIS', columns: ['ecole_id', 'mois_paie'])]
#[ORM\HasLifecycleCallbacks]
class PaiementPersonnel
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

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $agent = null;

    #[ORM\Column(length: 150)]
    private string $libelle = '';

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2)]
    private string $montant = '0.00';

    #[ORM\Column(length: 3)]
    private string $devise = 'USD';

    #[ORM\Column(type: 'decimal', precision: 16, scale: 4, nullable: true)]
    private ?string $tauxChange = null;

    #[ORM\Column(length: 30)]
    private string $modePaiement = 'especes';

    #[ORM\Column(type: 'datetime_immutable')]
    private ?\DateTimeImmutable $payeLe = null;

    #[ORM\Column(length: 7, nullable: true)]
    private ?string $moisPaie = null;

    #[ORM\Column(length: 80, unique: true)]
    private string $reference = '';

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $observation = null;

    public function __construct()
    {
        $this->payeLe = new \DateTimeImmutable();
        $this->reference = 'PER-'.strtoupper(bin2hex(random_bytes(4)));
    }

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

    public function getAgent(): ?User
    {
        return $this->agent;
    }

    public function setAgent(?User $agent): static
    {
        $this->agent = $agent;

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

    public function getTauxChange(): ?string
    {
        return $this->tauxChange;
    }

    public function setTauxChange(?string $tauxChange): static
    {
        $this->tauxChange = $tauxChange;

        return $this;
    }

    public function getModePaiement(): string
    {
        return $this->modePaiement;
    }

    public function setModePaiement(string $modePaiement): static
    {
        $this->modePaiement = $modePaiement;

        return $this;
    }

    public function getPayeLe(): ?\DateTimeImmutable
    {
        return $this->payeLe;
    }

    public function setPayeLe(\DateTimeImmutable $payeLe): static
    {
        $this->payeLe = $payeLe;

        return $this;
    }

    public function getMoisPaie(): ?string
    {
        return $this->moisPaie;
    }

    public function setMoisPaie(?string $moisPaie): static
    {
        $this->moisPaie = $moisPaie;

        return $this;
    }

    public function getReference(): string
    {
        return $this->reference;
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
