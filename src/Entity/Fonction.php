<?php

namespace App\Entity;

use App\Entity\Traits\EntityTrait;
use App\Repository\FonctionRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: FonctionRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity(fields: ['nom'], message: 'Cette fonction existe déjà.')]
class Fonction
{
    use EntityTrait;

    /** Rôles déjà utilisés par l'application : une fonction ne peut jamais les reprendre. */
    public const ROLES_RESERVES = ['ROLE_USER', 'ROLE_ADMIN', 'ROLE_SUPER_ADMIN', 'ROLE_ELEVE', 'ROLE_PARENT', 'ROLE_PROFESSEUR', 'ROLE_AGENT'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 80, unique: true)]
    #[Assert\NotBlank(message: 'Le nom de la fonction est obligatoire.')]
    #[Assert\Length(max: 80)]
    private string $nom = '';

    /** Rôle Symfony accordé au compte de l'agent ; généré une fois à la création, jamais modifiable. */
    #[ORM\Column(length: 60, unique: true)]
    private string $role = '';

    /** Accès global (toutes les écoles), comme un promoteur. */
    #[ORM\Column(name: 'acces_global', options: ['default' => false])]
    private bool $global = false;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = trim($nom);

        return $this;
    }

    public function getRole(): string
    {
        return $this->role;
    }

    public function setRole(string $role): static
    {
        $this->role = $role;

        return $this;
    }

    public function isGlobal(): bool
    {
        return $this->global;
    }

    public function setGlobal(bool $global): static
    {
        $this->global = $global;

        return $this;
    }

    public function __toString(): string
    {
        return $this->nom;
    }
}
