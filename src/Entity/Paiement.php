<?php
namespace App\Entity;
use App\Entity\Traits\EntityTrait;
use App\Repository\PaiementRepository;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity(repositoryClass: PaiementRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Paiement {
 use EntityTrait;
 #[ORM\Id] #[ORM\GeneratedValue] #[ORM\Column] private ?int $id=null;
 #[ORM\ManyToOne] #[ORM\JoinColumn(nullable:false)] private ?Ecole $ecole=null;
 #[ORM\ManyToOne] #[ORM\JoinColumn(nullable:false)] private ?FraisScolaire $frais=null;
 #[ORM\ManyToOne] private ?InscriptionEleve $inscription=null;
 #[ORM\ManyToOne] private ?Eleve $eleve=null;
 #[ORM\ManyToOne] #[ORM\JoinColumn(nullable:false)] private ?User $agent=null;
 #[ORM\Column(type:'decimal',precision:12,scale:2)] private string $montant='0.00';
 #[ORM\Column(length:3)] private string $devise='USD';
 #[ORM\Column(type:'decimal',precision:16,scale:4,nullable:true)] private ?string $tauxChange=null;
 #[ORM\Column(length:30)] private string $modePaiement='especes';
 #[ORM\Column(length:30)] private string $statut='valide';
 #[ORM\Column(type:'datetime_immutable')] private ?\DateTimeImmutable $payeLe=null;
 #[ORM\Column(length:80,unique:true)] private string $reference='';
 #[ORM\Column(type:'text',nullable:true)] private ?string $observation=null;
 public function __construct(){ $this->payeLe=new \DateTimeImmutable(); $this->reference='PAY-'.strtoupper(bin2hex(random_bytes(4))); }
 public function getId():?int{return $this->id;} public function getEcole():?Ecole{return $this->ecole;} public function setEcole(?Ecole $v):static{$this->ecole=$v;return $this;}
 public function getFrais():?FraisScolaire{return $this->frais;} public function setFrais(?FraisScolaire $v):static{$this->frais=$v;return $this;}
 public function getInscription():?InscriptionEleve{return $this->inscription;} public function setInscription(?InscriptionEleve $v):static{$this->inscription=$v;return $this;}
 public function getEleve():?Eleve{return $this->eleve;} public function setEleve(?Eleve $v):static{$this->eleve=$v;return $this;}
 public function getAgent():?User{return $this->agent;} public function setAgent(?User $v):static{$this->agent=$v;return $this;}
 public function getMontant():string{return $this->montant;} public function setMontant(string $v):static{$this->montant=$v;return $this;}
 public function getDevise():string{return $this->devise;} public function setDevise(string $v):static{$this->devise=$v;return $this;}
 public function getTauxChange():?string{return $this->tauxChange;} public function setTauxChange(?string $v):static{$this->tauxChange=$v;return $this;}
 public function getModePaiement():string{return $this->modePaiement;} public function setModePaiement(string $v):static{$this->modePaiement=$v;return $this;}
 public function getStatut():string{return $this->statut;} public function setStatut(string $v):static{$this->statut=$v;return $this;}
 public function getPayeLe():?\DateTimeImmutable{return $this->payeLe;} public function setPayeLe(\DateTimeImmutable $v):static{$this->payeLe=$v;return $this;}
 public function getReference():string{return $this->reference;} public function getObservation():?string{return $this->observation;} public function setObservation(?string $v):static{$this->observation=$v;return $this;}
}
