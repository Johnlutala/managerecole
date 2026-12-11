<?php

namespace App\Service;

use App\Entity\Ecole;
use App\Entity\MessageProfesseur;
use App\Entity\User;
use App\Repository\ProfesseurMessageRepository;

final class LegacyProfessorMessages
{
    public function __construct(private readonly ProfesseurMessageRepository $messages)
    {
    }

    /** @return MessageProfesseur[] */
    public function forConversation(User $person, Ecole $school): array
    {
        $professor = $person->getProfesseur();
        if (!$professor || $professor->getEcole()?->getId() !== $school->getId()) {
            return [];
        }
        return array_values(array_filter(
            $this->messages->findBy(['professeur' => $professor], ['envoyeLe' => 'ASC', 'id' => 'ASC']),
            static fn (MessageProfesseur $message): bool =>
                ($message->getCours()?->getClasse()?->getEcole()?->getId() ?? $professor->getEcole()?->getId()) === $school->getId()
        ));
    }
}
