<?php

namespace App\Command;

use App\Service\JwtTokenService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:cleanup:tokens',
    description: 'Cleanup expired refresh tokens from database',
)]
class CleanupTokensCommand extends Command
{
    public function __construct(
        private JwtTokenService $jwtTokenService
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $io->info('Starting cleanup of expired refresh tokens...');

        try {
            $deletedCount = $this->jwtTokenService->cleanupExpiredTokens();

            $io->success(sprintf('Successfully deleted %d expired tokens', $deletedCount));

            return Command::SUCCESS;
        } catch (\Exception $e) {
            $io->error('Error during cleanup: ' . $e->getMessage());

            return Command::FAILURE;
        }
    }
}
