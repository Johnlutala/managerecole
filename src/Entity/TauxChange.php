<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class TauxChange
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: 'decimal', precision: 16, scale: 4)]
    private string $cdfParUsd;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $debut;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $auteur;

    public function __construct(string $cdfParUsd, User $auteur)
    {
        $this->cdfParUsd = $cdfParUsd;
        $this->auteur = $auteur;
        $this->debut = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getCdfParUsd(): string { return $this->cdfParUsd; }
    public function getDebut(): \DateTimeImmutable { return $this->debut; }
    public function getAuteur(): User { return $this->auteur; }
}
