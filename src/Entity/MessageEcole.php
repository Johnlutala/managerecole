<?php

namespace App\Entity;

use App\Repository\MessageEcoleRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: MessageEcoleRepository::class)]
#[ORM\Table(name: 'message_ecole')]
#[ORM\Index(name: 'idx_message_ecole_conversation', columns: ['ecole_id', 'interlocuteur_id', 'id'])]
class MessageEcole
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Ecole $ecole;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $interlocuteur;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $expediteur;

    #[ORM\Column(type: Types::TEXT)]
    private string $contenu;

    #[ORM\Column]
    private bool $deDirection;

    #[ORM\Column(options: ['default' => false])]
    private bool $lu = false;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $envoyeLe;

    public function __construct(Ecole $ecole, User $interlocuteur, User $expediteur, string $contenu, bool $deDirection)
    {
        $this->ecole = $ecole;
        $this->interlocuteur = $interlocuteur;
        $this->expediteur = $expediteur;
        $this->contenu = $contenu;
        $this->deDirection = $deDirection;
        $this->envoyeLe = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getEcole(): Ecole { return $this->ecole; }
    public function getInterlocuteur(): User { return $this->interlocuteur; }
    public function getExpediteur(): ?User { return $this->expediteur; }
    public function getContenu(): string { return $this->contenu; }
    public function isDeDirection(): bool { return $this->deDirection; }
    public function isLu(): bool { return $this->lu; }
    public function setLu(bool $lu): void { $this->lu = $lu; }
    public function getEnvoyeLe(): \DateTimeImmutable { return $this->envoyeLe; }
}
