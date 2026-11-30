<?php
namespace App\Repository;
use App\Entity\Ecole; use App\Entity\FraisScolaire; use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository; use Doctrine\Persistence\ManagerRegistry;
class FraisScolaireRepository extends ServiceEntityRepository { public function __construct(ManagerRegistry $r){parent::__construct($r,FraisScolaire::class);} public function inscriptionPour(Ecole $e):?FraisScolaire{return $this->findOneBy(['ecole'=>$e,'categorie'=>'inscription','deleted'=>false,'enabled'=>true],['id'=>'DESC']);} }
