<?php

namespace App\Command;

use App\Service\ReservationService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * À planifier toutes les minutes :
 * * * * * * cd /chemin/du/projet && php bin/console app:reservations:annuler-non-confirmees
 */
#[AsCommand(name: 'app:reservations:annuler-non-confirmees', description: 'Annule les réservations non confirmées 5 minutes avant l’heure d’arrivée.')]
class AnnulerNonConfirmeesCommand extends Command
{
    public function __construct(private ReservationService $service)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $nb = $this->service->annulerNonConfirmees();
        $io->success(sprintf('%d réservation(s) annulée(s).', $nb));

        return Command::SUCCESS;
    }
}
