<?php
namespace App\Repository;
use App\Entity\Depense; use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository; use Doctrine\Persistence\ManagerRegistry;
class DepenseRepository extends ServiceEntityRepository { public function __construct(ManagerRegistry $r){parent::__construct($r,Depense::class);} }
