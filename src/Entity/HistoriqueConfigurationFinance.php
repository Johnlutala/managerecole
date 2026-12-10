<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class HistoriqueConfigurationFinance
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Ecole $ecole;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $auteur;

    #[ORM\Column(length: 20)]
    private string $type;

    #[ORM\Column(length: 255)]
    private string $beneficiaire;

    #[ORM\Column(type: 'json')]
    private array $avant;

    #[ORM\Column(type: 'json')]
    private array $apres;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $modifieLe;

    public function __construct(Ecole $ecole, User $auteur, string $type, string $beneficiaire, array $avant, array $apres)
    {
        $this->ecole = $ecole;
        $this->auteur = $auteur;
        $this->type = $type;
        $this->beneficiaire = $beneficiaire;
        $this->avant = $avant;
        $this->apres = $apres;
        $this->modifieLe = new \DateTimeImmutable();
    }

    public function getEcole(): Ecole { return $this->ecole; }
    public function getAuteur(): User { return $this->auteur; }
    public function getBeneficiaire(): string { return $this->beneficiaire; }
    public function getAvant(): array { return $this->avant; }
    public function getApres(): array { return $this->apres; }
    public function getModifieLe(): \DateTimeImmutable { return $this->modifieLe; }
}
