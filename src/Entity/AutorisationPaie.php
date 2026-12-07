<?php

namespace App\Entity;

use App\Repository\AutorisationPaieRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: AutorisationPaieRepository::class)]
#[ORM\Index(name: 'idx_autorisation_lookup', columns: ['ecole_id', 'type', 'mois', 'statut'])]
class AutorisationPaie
{
    public const TYPE_SALAIRE = 'salaire';
    public const TYPE_DEPENSE = 'depense';
    public const TYPE_AVANCE = 'avance';
    public const TYPES = [self::TYPE_SALAIRE, self::TYPE_DEPENSE, self::TYPE_AVANCE];

    public const STATUT_ATTENTE = 'en_attente';
    public const STATUT_VALIDEE = 'validee';
    public const STATUT_REFUSEE = 'refusee';
    public const STATUT_EXECUTEE = 'executee';
    public const STATUTS = [self::STATUT_ATTENTE, self::STATUT_VALIDEE, self::STATUT_REFUSEE, self::STATUT_EXECUTEE];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Ecole $ecole = null;

    #[ORM\Column(length: 20)]
    private string $type = self::TYPE_SALAIRE;

    #[ORM\Column(length: 7, nullable: true)]
    private ?string $mois = null;

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2, nullable: true)]
    private ?string $montant = null;

    #[ORM\Column(length: 3, nullable: true)]
    private ?string $devise = null;

    /** @var array<string, mixed>|null */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $payload = null;

    #[ORM\Column(length: 20)]
    private string $statut = self::STATUT_ATTENTE;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $demandeur = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $validateur = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $motif = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Depense $depense = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $decideLe = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getEcole(): ?Ecole { return $this->ecole; }
    public function setEcole(Ecole $ecole): static { $this->ecole = $ecole; return $this; }
    public function getType(): string { return $this->type; }
    public function setType(string $type): static { $this->type = $type; return $this; }
    public function getMois(): ?string { return $this->mois; }
    public function setMois(?string $mois): static { $this->mois = $mois; return $this; }
    public function getMontant(): ?string { return $this->montant; }
    public function setMontant(?string $montant): static { $this->montant = $montant; return $this; }
    public function getDevise(): ?string { return $this->devise; }
    public function setDevise(?string $devise): static { $this->devise = $devise; return $this; }
    /** @return array<string, mixed> */
    public function getPayload(): array { return $this->payload ?? []; }
    /** @param array<string, mixed>|null $payload */
    public function setPayload(?array $payload): static { $this->payload = $payload; return $this; }
    public function getStatut(): string { return $this->statut; }
    public function setStatut(string $statut): static { $this->statut = $statut; return $this; }
    public function getDemandeur(): ?User { return $this->demandeur; }
    public function setDemandeur(User $demandeur): static { $this->demandeur = $demandeur; return $this; }
    public function getValidateur(): ?User { return $this->validateur; }
    public function setValidateur(?User $validateur): static { $this->validateur = $validateur; return $this; }
    public function getMotif(): ?string { return $this->motif; }
    public function setMotif(?string $motif): static { $this->motif = $motif; return $this; }
    public function getDepense(): ?Depense { return $this->depense; }
    public function setDepense(?Depense $depense): static { $this->depense = $depense; return $this; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getDecideLe(): ?\DateTimeImmutable { return $this->decideLe; }
    public function setDecideLe(?\DateTimeImmutable $decideLe): static { $this->decideLe = $decideLe; return $this; }

    public function isEnAttente(): bool { return $this->statut === self::STATUT_ATTENTE; }

    public function getLibelle(): string
    {
        return match ($this->type) {
            self::TYPE_SALAIRE => 'Paie du personnel '.$this->mois,
            self::TYPE_AVANCE => 'Avance sur salaire '.$this->mois.' — '.($this->payload['agent'] ?? ''),
            default => (string) ($this->payload['libelle'] ?? 'Décaissement'),
        };
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'libelle' => $this->getLibelle(),
            'ecole' => ['id' => $this->ecole?->getId(), 'nom' => $this->ecole?->getNom()],
            'mois' => $this->mois,
            'montant' => $this->montant,
            'devise' => $this->devise,
            'statut' => $this->statut,
            'demandeur' => trim(($this->demandeur?->getFirstname() ?? '').' '.($this->demandeur?->getLastname() ?? '')) ?: $this->demandeur?->getUsername(),
            'validateur' => $this->validateur ? (trim($this->validateur->getFirstname().' '.$this->validateur->getLastname()) ?: $this->validateur->getUsername()) : null,
            'motif' => $this->motif,
            'demandeLe' => $this->createdAt->format(DATE_ATOM),
            'decideLe' => $this->decideLe?->format(DATE_ATOM),
        ];
    }
}
