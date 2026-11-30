<?php
namespace App\Entity;
use App\Entity\Traits\EntityTrait;
use App\Repository\DepenseRepository;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity(repositoryClass: DepenseRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Depense {
 use EntityTrait;
 #[ORM\Id] #[ORM\GeneratedValue] #[ORM\Column] private ?int $id=null;
 #[ORM\ManyToOne] #[ORM\JoinColumn(nullable:false)] private ?Ecole $ecole=null;
 #[ORM\Column(length:150)] private string $libelle='';
 #[ORM\Column(type:'decimal',precision:12,scale:2)] private string $montant='0.00';
 #[ORM\Column(length:3)] private string $devise='USD';
 #[ORM\Column(type:'datetime_immutable')] private ?\DateTimeImmutable $depenseLe=null;
 #[ORM\Column(length:100,nullable:true)] private ?string $beneficiaire=null;
 #[ORM\Column(type:'text',nullable:true)] private ?string $observation=null;
 public function __construct(){ $this->depenseLe=new \DateTimeImmutable(); }
 public function getId():?int{return $this->id;} public function getEcole():?Ecole{return $this->ecole;} public function setEcole(?Ecole $v):static{$this->ecole=$v;return $this;}
 public function getLibelle():string{return $this->libelle;} public function setLibelle(string $v):static{$this->libelle=$v;return $this;}
 public function getMontant():string{return $this->montant;} public function setMontant(string $v):static{$this->montant=$v;return $this;}
 public function getDevise():string{return $this->devise;} public function setDevise(string $v):static{$this->devise=$v;return $this;}
 public function getDepenseLe():?\DateTimeImmutable{return $this->depenseLe;} public function getBeneficiaire():?string{return $this->beneficiaire;} public function setBeneficiaire(?string $v):static{$this->beneficiaire=$v;return $this;}
 public function getObservation():?string{return $this->observation;} public function setObservation(?string $v):static{$this->observation=$v;return $this;}
}
