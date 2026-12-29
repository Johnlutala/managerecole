<?php
namespace App\Entity;
use App\Entity\Traits\EntityTrait;
use App\Repository\FraisScolaireRepository;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity(repositoryClass: FraisScolaireRepository::class)]
#[ORM\HasLifecycleCallbacks]
class FraisScolaire {
 use EntityTrait;
 #[ORM\Id] #[ORM\GeneratedValue] #[ORM\Column] private ?int $id=null;
 #[ORM\ManyToOne] #[ORM\JoinColumn(nullable:false)] private ?Ecole $ecole=null;
 #[ORM\ManyToOne] private ?AnneeScolaire $anneeScolaire=null;
 #[ORM\Column(length:30)] private string $categorie='inscription';
 #[ORM\Column(length:150)] private string $libelle='';
 #[ORM\Column(type:'decimal',precision:12,scale:2)] private string $montant='0.00';
 #[ORM\Column(length:3)] private string $devise='USD';
 #[ORM\Column(type:'json',nullable:true)] private ?array $tranches=null;
 public function getId():?int{return $this->id;} public function getEcole():?Ecole{return $this->ecole;} public function setEcole(?Ecole $v):static{$this->ecole=$v;return $this;}
 public function getAnneeScolaire():?AnneeScolaire{return $this->anneeScolaire;} public function setAnneeScolaire(?AnneeScolaire $v):static{$this->anneeScolaire=$v;return $this;}
 public function getCategorie():string{return $this->categorie;} public function setCategorie(string $v):static{$this->categorie=$v;return $this;}
 public function getLibelle():string{return $this->libelle;} public function setLibelle(string $v):static{$this->libelle=$v;return $this;}
 public function getMontant():string{return $this->montant;} public function setMontant(string $v):static{$this->montant=$v;return $this;}
 public function getDevise():string{return $this->devise;} public function setDevise(string $v):static{$this->devise=$v;return $this;}
 /** @return list<string>|null */
 public function getTranches():?array{return $this->tranches;}
 /** @param list<string>|null $tranches */
 public function setTranches(?array $tranches):static{$this->tranches=$tranches;return $this;}
}
