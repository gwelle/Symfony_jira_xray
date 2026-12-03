<?php

namespace App\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use App\Interfaces\ExpiredTokenRefreshInterface;

#[AsCommand(
    name: 'app:refresh-expired-tokens',
    description: 'Refreshes expired activation tokens for users.',
)]
class RefreshExpiredTokensCommand extends Command
{
    private ExpiredTokenRefreshInterface $expiredTokenRefresh;

    /**
     * Constructor for RefreshExpiredTokensCommand.
     * @param ExpiredTokenRefreshInterface $expiredTokenRefresh The service responsible for activation refresh token management.
     */
    public function __construct(ExpiredTokenRefreshInterface $expiredTokenRefresh)
    {
        parent::__construct();
        $this->expiredTokenRefresh = $expiredTokenRefresh;
    }

    /**
     * Configure the command.
     */
    protected function configure(): void
    {
        $this->setHelp('This command allows you to refresh expired activation tokens for users.');
    }

    /**
     * Execute the command.
     * This command refreshes expired activation tokens.
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            // Lancer le traitement de renouvellement des tokens.
            $this->expiredTokenRefresh->refreshExpiredTokens();

            // Afficher un message de confirmation si le traitement réussit.
            $output->writeln('Expired tokens have been refreshed.');

            return Command::SUCCESS;

        }
        catch (\Throwable $e) {

            // Afficher un message d'erreur si le traitement échoue.
            $output->writeln('<error>Une erreur est survenue lors du renouvellement des tokens.</error>');
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::FAILURE;
        }
    }
}
