<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'message_parent')]
#[ORM\Index(name: 'idx_message_parent_conversation', columns: ['parent_id', 'ecole_id', 'id'])]
class MessageParent
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Parents $parent;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Ecole $ecole;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $expediteur;

    #[ORM\Column(type: Types::TEXT)]
    private string $contenu;

    #[ORM\Column]
    private bool $deParent;

    // Indique si le parent a lu le message reçu de l'école.
    #[ORM\Column(options: ['default' => false])]
    private bool $luParParent = false;

    #[ORM\Column(options: ['default' => false])]
    private bool $luParEcole = false;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $envoyeLe;

    public function __construct(
        Parents $parent,
        Ecole $ecole,
        User $expediteur,
        string $contenu,
        bool $deParent
    ) {
        $this->parent = $parent;
        $this->ecole = $ecole;
        $this->expediteur = $expediteur;
        $this->contenu = $contenu;
        $this->deParent = $deParent;
        $this->luParParent = false;
        $this->envoyeLe = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }
    public function getParent(): Parents
    {
        return $this->parent;
    }
    public function getEcole(): Ecole
    {
        return $this->ecole;
    }
    public function getExpediteur(): User
    {
        return $this->expediteur;
    }
    public function getContenu(): string
    {
        return $this->contenu;
    }
    public function isDeParent(): bool
    {
        return $this->deParent;
    }
    public function getEnvoyeLe(): \DateTimeImmutable
    {
        return $this->envoyeLe;
    }

    public function isLuParParent(): bool
    {
        return $this->luParParent;
    }

    public function setLuParParent(bool $lu): self
    {
        $this->luParParent = $lu;
        return $this;
    }

    public function isLuParEcole(): bool
    {
        return $this->luParEcole;
    }

    public function setLuParEcole(bool $lu): self
    {
        $this->luParEcole = $lu;
        return $this;
    }
}
