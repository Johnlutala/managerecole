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
 #[ORM\Column(type:'decimal',precision:16,scale:4,nullable:true)] private ?string $tauxChange=null;
 #[ORM\Column(type:'datetime_immutable')] private ?\DateTimeImmutable $depenseLe=null;
 #[ORM\Column(length:100,nullable:true)] private ?string $beneficiaire=null;
 #[ORM\Column(type:'text',nullable:true)] private ?string $observation=null;
 public const TYPE_DEPENSE='depense'; public const TYPE_AVANCE='avance';
 #[ORM\Column(length:20,options:['default'=>'depense'])] private string $type=self::TYPE_DEPENSE;
 #[ORM\ManyToOne] #[ORM\JoinColumn(nullable:true,onDelete:'SET NULL')] private ?Professeur $professeur=null;
 #[ORM\ManyToOne] #[ORM\JoinColumn(nullable:true,onDelete:'SET NULL')] private ?User $personnel=null;
 #[ORM\ManyToOne] #[ORM\JoinColumn(nullable:true,onDelete:'SET NULL')] private ?Personnel $fiche=null;
 #[ORM\Column(length:7,nullable:true)] private ?string $moisConcerne=null;
 #[ORM\Column(options:['default'=>false])] private bool $retenue=false;
 public function __construct(){ $this->depenseLe=new \DateTimeImmutable(); }
 public function getType():string{return $this->type;} public function setType(string $v):static{$this->type=$v;return $this;} public function isAvance():bool{return $this->type===self::TYPE_AVANCE;}
 public function getProfesseur():?Professeur{return $this->professeur;} public function setProfesseur(?Professeur $v):static{$this->professeur=$v;return $this;}
 public function getPersonnel():?User{return $this->personnel;} public function setPersonnel(?User $v):static{$this->personnel=$v;return $this;}
 public function getFiche():?Personnel{return $this->fiche;} public function setFiche(?Personnel $v):static{$this->fiche=$v;return $this;}
 public function getMoisConcerne():?string{return $this->moisConcerne;} public function setMoisConcerne(?string $v):static{$this->moisConcerne=$v;return $this;}
 public function isRetenue():bool{return $this->retenue;} public function setRetenue(bool $v):static{$this->retenue=$v;return $this;}
 public function getId():?int{return $this->id;} public function getEcole():?Ecole{return $this->ecole;} public function setEcole(?Ecole $v):static{$this->ecole=$v;return $this;}
 public function getLibelle():string{return $this->libelle;} public function setLibelle(string $v):static{$this->libelle=$v;return $this;}
 public function getMontant():string{return $this->montant;} public function setMontant(string $v):static{$this->montant=$v;return $this;}
 public function getDevise():string{return $this->devise;} public function setDevise(string $v):static{$this->devise=$v;return $this;}
 public function getTauxChange():?string{return $this->tauxChange;} public function setTauxChange(?string $v):static{$this->tauxChange=$v;return $this;}
 public function getDepenseLe():?\DateTimeImmutable{return $this->depenseLe;} public function getBeneficiaire():?string{return $this->beneficiaire;} public function setBeneficiaire(?string $v):static{$this->beneficiaire=$v;return $this;}
 public function getObservation():?string{return $this->observation;} public function setObservation(?string $v):static{$this->observation=$v;return $this;}
}
