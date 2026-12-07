<?php

namespace App\Form;

use App\Entity\User;
use App\Entity\Ecole;
use App\Repository\FonctionRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class UserType extends AbstractType
{
    public function __construct(private readonly FonctionRepository $fonctions)
    {
    }

    /** @return array<string, string> */
    private function choixRoles(): array
    {
        $choix = [
            'Utilisateur' => 'ROLE_USER',
            'Administrateur' => 'ROLE_ADMIN',
            'Élève' => 'ROLE_ELEVE',
            'Parent' => 'ROLE_PARENT',
            'Professeur' => 'ROLE_PROFESSEUR',
            'Agent' => 'ROLE_AGENT',
        ];
        // Les fonctions du personnel donnent le même rôle à la connexion.
        foreach ($this->fonctions->toutes() as $fonction) {
            $choix[$fonction->getNom()] = $fonction->getRole();
        }

        return $choix;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder

            ->add('firstname', TextType::class, [
                'label' => 'Prénom',
                'row_attr' => [
                    'class' => 'mb-0'
                ],
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => '---'
                ]
            ])

            ->add('lastname', TextType::class, [
                'label' => 'Nom',
                'row_attr' => [
                    'class' => 'mb-0'
                ],
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => '---'
                ]
            ])

            ->add('email', EmailType::class, [
                'label' => 'Adresse e-mail',
                'row_attr' => [
                    'class' => 'mb-0'
                ],
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'exemple@email.com'
                ]
            ])

            ->add('roles', ChoiceType::class, [
                'label' => 'Rôle(s)',
                'choices' => $this->choixRoles(),
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'row_attr' => [
                    'class' => 'mb-0'
                ],
            ])
            ->add('ecole', EntityType::class, [
                'class' => Ecole::class, 'choice_label' => 'nom', 'required' => false,
                'label' => 'École rattachée',
            ])

            ->add('enabled', ChoiceType::class, [
                'label' => 'Statut',
                'placeholder' => '-- Sélectionner le statut --',
                'choices' => [
                    'Actif' => true,
                    'Inactif' => false,
                ],
                'row_attr' => [
                    'class' => 'mb-0'
                ],
                'attr' => [
                    'class' => 'form-select'
                ]
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
        ]);
    }
}
