<?php

namespace App\Controller\Admin;

use App\Entity\TableResto;
use App\Repository\ReservationRepository;
use App\Repository\TableRestoRepository;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** La gérante ou un serveur peuvent ajouter et supprimer des tables. */
#[IsGranted('ROLE_SERVEUR')]
class AdminTableController extends AbstractController
{
    #[Route('/admin/tables', name: 'admin_tables', methods: ['GET'])]
    public function liste(TableRestoRepository $tables, UtilisateurRepository $equipe): Response
    {
        $liste = $tables->toutes();

        return $this->render('admin/tables.html.twig', [
            'tables' => $liste,
            'total_places' => array_sum(array_map(fn (TableResto $t) => $t->getNbPlace(), $liste)),
            'emplacements' => TableResto::EMPLACEMENTS,
            'equipe' => $equipe->equipe(),
        ]);
    }

    #[Route('/admin/tables/ajouter', name: 'admin_table_ajouter', methods: ['POST'])]
    public function ajouter(Request $request, TableRestoRepository $tables, UtilisateurRepository $equipe, EntityManagerInterface $em): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('table_ajouter', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Session expirée, merci de réessayer.');

            return $this->redirectToRoute('admin_tables');
        }

        $numero = trim((string) $request->request->get('numero'));
        $emplacement = (string) $request->request->get('emplacement');
        $places = (int) $request->request->get('nb_place');
        $serveur = $request->request->get('serveur') ? $equipe->find((int) $request->request->get('serveur')) : null;

        if ('' === $numero || mb_strlen($numero) > 50) {
            $this->addFlash('error', 'Indiquez un numéro de table (50 caractères maximum).');
        } elseif (!\in_array($emplacement, TableResto::EMPLACEMENTS, true)) {
            $this->addFlash('error', 'Choisissez un emplacement : Verrière ou Canal.');
        } elseif ($places < 1 || $places > 12) {
            $this->addFlash('error', 'Le nombre de places doit être compris entre 1 et 12.');
        } elseif ($tables->findOneBy(['numero' => $numero])) {
            $this->addFlash('error', sprintf('La table n° %s existe déjà.', $numero));
        } else {
            $em->persist((new TableResto())->setNumero($numero)->setEmplacement($emplacement)->setNbPlace($places)->setServeur($serveur));
            $em->flush();
            $this->addFlash('success', sprintf('Table n° %s ajoutée (%s · %d places).', $numero, $emplacement, $places));
        }

        return $this->redirectToRoute('admin_tables');
    }

    #[Route('/admin/tables/{id}/serveur', name: 'admin_table_serveur', methods: ['POST'])]
    public function serveur(TableResto $table, Request $request, UtilisateurRepository $equipe, EntityManagerInterface $em): RedirectResponse
    {
        if ($this->isCsrfTokenValid('table'.$table->getId(), (string) $request->request->get('_token'))) {
            $id = (int) $request->request->get('serveur');
            $table->setServeur($id ? $equipe->find($id) : null);
            $em->flush();
            $this->addFlash('success', sprintf('Serveur de la table n° %s mis à jour.', $table->getNumero()));
        }

        return $this->redirectToRoute('admin_tables');
    }

    #[Route('/admin/tables/{id}/supprimer', name: 'admin_table_supprimer', methods: ['POST'])]
    public function supprimer(TableResto $table, Request $request, ReservationRepository $reservations, EntityManagerInterface $em): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('table'.$table->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Session expirée, merci de réessayer.');
        } elseif ($reservations->actifsAVenirPourTable($table->getId(), new \DateTimeImmutable('today')) > 0) {
            $this->addFlash('error', sprintf('La table n° %s a encore des réservations à venir : réattribuez-les avant de la supprimer.', $table->getNumero()));
        } else {
            $numero = $table->getNumero();
            $em->remove($table);
            $em->flush();
            $this->addFlash('success', sprintf('Table n° %s supprimée.', $numero));
        }

        return $this->redirectToRoute('admin_tables');
    }
}
