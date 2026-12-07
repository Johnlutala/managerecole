<?php

namespace App\Form;

use App\Entity\Ecole;
use App\Entity\Fonction;
use App\Entity\Personnel;
use App\Repository\FonctionRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class PersonnelType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom', TextType::class, ['label' => 'Nom'])
            ->add('postnom', TextType::class, ['label' => 'Post-nom', 'required' => false])
            ->add('prenom', TextType::class, ['label' => 'Prénom'])
            ->add('sexe', ChoiceType::class, [
                'label' => 'Sexe',
                'choices' => ['Masculin' => 'M', 'Féminin' => 'F'],
                'placeholder' => 'Sélectionner',
                'required' => false,
            ])
            ->add('telephone', TextType::class, ['label' => 'Téléphone', 'required' => false])
            ->add('email', EmailType::class, ['label' => 'E-mail', 'required' => false])
            ->add('fonction', EntityType::class, [
                'class' => Fonction::class,
                'choice_label' => 'nom',
                'label' => 'Fonction',
                'placeholder' => 'Sélectionner la fonction',
                'disabled' => !$options['fonction_modifiable'],
                'query_builder' => fn (FonctionRepository $r) => $r->queryAssignables($options['admin']),
            ])
            ->add('enabled', ChoiceType::class, [
                'label' => 'Statut',
                'choices' => ['Actif' => true, 'Inactif' => false],
            ]);

        // Seul l'admin choisit l'école ; pour les autres, elle est imposée côté serveur.
        if ($options['admin']) {
            $builder->add('ecole', EntityType::class, [
                'class' => Ecole::class,
                'choice_label' => 'nom',
                'required' => false,
                'placeholder' => 'Toutes les écoles (fonction globale)',
                'label' => 'École d’affectation',
                'query_builder' => fn ($r) => $r->createQueryBuilder('e')->andWhere('e.deleted = false OR e.deleted IS NULL')->orderBy('e.nom', 'ASC'),
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Personnel::class,
            'admin' => false,
            'fonction_modifiable' => true,
        ]);
        $resolver->setAllowedTypes('admin', 'bool');
        $resolver->setAllowedTypes('fonction_modifiable', 'bool');
    }
}
