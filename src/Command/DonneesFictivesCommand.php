<?php

namespace App\Command;

use App\Entity\Client;
use App\Entity\Reservation;
use App\Entity\TableResto;
use App\Entity\Utilisateur;
use App\Service\DisponibiliteService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(name: 'app:donnees-fictives', description: 'Crée des données fictives : équipe, tables (45 places), clients et réservations.')]
class DonneesFictivesCommand extends Command
{
    public function __construct(
        private EntityManagerInterface $em,
        private UserPasswordHasherInterface $hasher,
        private DisponibiliteService $disponibilite,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('vider', null, InputOption::VALUE_NONE, 'Supprime d’abord toutes les données existantes.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if ($input->getOption('vider')) {
            foreach ([Reservation::class, Client::class, TableResto::class, Utilisateur::class] as $classe) {
                $this->em->createQuery('DELETE FROM '.$classe)->execute();
            }
            $this->em->clear();
        } elseif ($this->em->getRepository(Utilisateur::class)->count([]) > 0) {
            $io->warning('Des données existent déjà. Relancez avec --vider pour repartir de zéro.');

            return Command::FAILURE;
        }

        // ---- Équipe -------------------------------------------------------------------
        $equipe = [];
        foreach ([
            ['gerante', 'Camille', 'Lefèvre', true, true, 'Gerante2026!', '06 11 22 33 44'],
            ['lucas', 'Lucas', 'Martin', false, false, 'Serveur2026!', '06 12 34 56 78'],
            ['ines', 'Inès', 'Bernard', false, false, 'Serveur2026!', '06 23 45 67 89'],
            ['hugo', 'Hugo', 'Petit', false, true, 'Serveur2026!', '06 34 56 78 90'],
        ] as [$login, $prenom, $nom, $gerant, $chef, $mdp, $tel]) {
            $u = (new Utilisateur())->setUsername($login)->setPrenom($prenom)->setNom($nom)->setIsGerant($gerant)->setIsChef($chef)
                ->setTelephone($tel)->setEmail($login.'@brunchducanal.fr');
            $u->setPassword($this->hasher->hashPassword($u, $mdp));
            $this->em->persist($u);
            $equipe[$login] = $u;
        }

        // ---- Tables : 7 × 4 + 1 × 3 + 7 × 2 = 45 places ------------------------------
        $plan = [
            // Verrière : 20 places
            ['Verrière', 2, 'lucas'], ['Verrière', 2, 'lucas'], ['Verrière', 2, 'lucas'], ['Verrière', 2, 'lucas'],
            ['Verrière', 4, 'lucas'], ['Verrière', 4, 'ines'], ['Verrière', 4, 'ines'],
            // Canal : 25 places
            ['Canal', 2, 'ines'], ['Canal', 2, 'hugo'], ['Canal', 2, 'hugo'], ['Canal', 3, 'hugo'],
            ['Canal', 4, 'hugo'], ['Canal', 4, 'ines'], ['Canal', 4, 'hugo'], ['Canal', 4, 'lucas'],
        ];
        foreach ($plan as $i => [$emplacement, $places, $serveur]) {
            $t = (new TableResto())->setNumero((string) ($i + 1))->setEmplacement($emplacement)->setNbPlace($places)->setServeur($equipe[$serveur]);
            $this->em->persist($t);
        }
        $this->em->flush();

        // ---- Clients fictifs ----------------------------------------------------------
        $noms = [
            ['Léa', 'Moreau'], ['Thomas', 'Girard'], ['Chloé', 'Roux'], ['Maxime', 'Fournier'], ['Sarah', 'Lambert'],
            ['Antoine', 'Faure'], ['Manon', 'Mercier'], ['Julien', 'Blanc'], ['Emma', 'Guerin'], ['Nathan', 'Muller'],
            ['Camille', 'Henry'], ['Louis', 'Rousseau'], ['Jade', 'Lopez'], ['Paul', 'Garnier'], ['Alice', 'Chevalier'],
            ['Arthur', 'Perrin'], ['Zoé', 'Morel'], ['Hugo', 'Clement'], ['Lina', 'Gautier'], ['Mathis', 'Andre'],
            ['Ambre', 'Lemaire'], ['Raphaël', 'Colin'], ['Océane', 'Vidal'], ['Tom', 'Dupuis'],
        ];
        $clients = [];
        foreach ($noms as $i => [$prenom, $nom]) {
            $slug = strtolower(preg_replace('/[^a-z]/i', '', iconv('UTF-8', 'ASCII//TRANSLIT', $prenom.$nom)));
            $c = (new Client())->setPseudo($prenom.' '.mb_substr($nom, 0, 1).'.')->setPrenom($prenom)
                ->setEmail($slug.'@example.fr')->setTelephone(sprintf('06 %02d %02d %02d %02d', 10 + $i, 20 + $i, 30 + $i, 40 + $i));
            $this->em->persist($c);
            $clients[] = $c;
        }
        $this->em->flush();

        $curseur = 0;
        $creer = function (\DateTimeImmutable $creneau, int $places, string $statut, bool $table = true) use (&$curseur, $clients, $equipe): Reservation {
            $r = (new Reservation())->setDateHeureResa($creneau)->setNbPlace($places)->setClient($clients[$curseur++ % \count($clients)]);
            $r->setStatut($statut);
            if ($table && !\in_array($statut, [Reservation::STATUT_ATTENTE, Reservation::STATUT_ANNULEE], true)) {
                $r->setTableResto($this->disponibilite->tableAutomatique($creneau, $places));
            }
            if (!\in_array($statut, [Reservation::STATUT_ATTENTE, Reservation::STATUT_ENREGISTREE], true)) {
                $r->setUtilisateur($equipe['lucas']);
            }
            $this->em->persist($r);
            $this->em->flush();

            return $r;
        };

        // ---- Jours d'ouverture : le dernier passé et les 3 prochains --------------------
        $jours = [];
        $d = new \DateTimeImmutable('tomorrow');
        while (\count($jours) < 3) {
            if ($this->disponibilite->estJourOuvert($d)) {
                $jours[] = $d;
            }
            $d = $d->modify('+1 day');
        }
        $passe = new \DateTimeImmutable('yesterday');
        while (!$this->disponibilite->estJourOuvert($passe)) {
            $passe = $passe->modify('-1 day');
        }
        $h = fn (\DateTimeImmutable $jour, string $heure) => $this->disponibilite->creneau($jour->format('Y-m-d'), $heure);

        // Historique
        foreach ([[2, '10:00', 'terminee'], [4, '10:00', 'terminee'], [3, '11:00', 'terminee'], [2, '12:00', 'annulee']] as [$p, $heure, $s]) {
            $creer($h($passe, $heure), $p, $s);
        }

        // Jour 1 à 11h00 : créneau COMPLET (45/45) pour montrer la liste d'attente.
        $statuts = ['confirmee', 'confirmee', 'prete', 'enregistree', 'confirmee', 'enregistree', 'confirmee', 'enregistree'];
        $tailles = [4, 4, 4, 4, 4, 4, 4, 3, 2, 2, 2, 2, 2, 2, 2];
        foreach ($tailles as $i => $p) {
            $creer($h($jours[0], '11:00'), $p, $statuts[$i % \count($statuts)]);
        }
        $creer($h($jours[0], '11:00'), 2, 'attente');
        $creer($h($jours[0], '11:00'), 3, 'attente');

        // Autres créneaux
        foreach ([
            [0, '09:00', 2, 'confirmee'], [0, '09:00', 4, 'enregistree'], [0, '10:00', 3, 'confirmee'], [0, '10:00', 2, 'enregistree'],
            [0, '12:00', 4, 'confirmee'], [0, '12:00', 2, 'enregistree'], [0, '13:00', 4, 'enregistree'], [0, '14:00', 2, 'confirmee'],
            [1, '10:00', 4, 'enregistree'], [1, '11:00', 2, 'enregistree'], [1, '11:00', 4, 'confirmee'], [1, '12:00', 4, 'enregistree'],
            [1, '12:00', 2, 'confirmee'], [1, '13:00', 3, 'enregistree'], [2, '09:00', 2, 'enregistree'], [2, '10:00', 4, 'enregistree'],
            [2, '12:00', 4, 'confirmee'], [2, '13:00', 2, 'enregistree'],
        ] as [$j, $heure, $p, $s]) {
            $creer($h($jours[$j], $heure), $p, $s);
        }

        $io->success('Données fictives créées.');
        $io->table(['Rôle', 'Identifiant', 'Mot de passe'], [
            ['Gérante (administratrice)', 'gerante', 'Gerante2026!'],
            ['Serveur', 'lucas', 'Serveur2026!'],
            ['Serveuse', 'ines', 'Serveur2026!'],
            ['Serveur (chef de salle)', 'hugo', 'Serveur2026!'],
        ]);
        $io->note(sprintf('Créneau complet (45/45) pour tester la liste d’attente : %s à 11h00.', $jours[0]->format('d/m/Y')));

        return Command::SUCCESS;
    }
}
