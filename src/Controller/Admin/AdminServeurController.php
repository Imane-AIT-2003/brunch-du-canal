<?php

namespace App\Controller\Admin;

use App\Entity\Utilisateur;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Seule la gérante (administratrice) peut ajouter des serveurs. */
#[IsGranted('ROLE_GERANT')]
class AdminServeurController extends AbstractController
{
    #[Route('/admin/serveurs', name: 'admin_serveurs', methods: ['GET', 'POST'])]
    public function index(Request $request, UtilisateurRepository $repo, EntityManagerInterface $em, UserPasswordHasherInterface $hasher): Response
    {
        $saisie = ['prenom' => '', 'nom' => '', 'username' => '', 'email' => '', 'telephone' => ''];
        $erreurs = [];

        if ($request->isMethod('POST')) {
            foreach ($saisie as $cle => $_) {
                $saisie[$cle] = trim((string) $request->request->get($cle, ''));
            }
            $motDePasse = (string) $request->request->get('password', '');
            $chef = (bool) $request->request->get('chef');

            if (!$this->isCsrfTokenValid('serveur_creer', (string) $request->request->get('_token'))) {
                $erreurs['general'] = 'Session expirée, merci de réessayer.';
            }
            foreach (['prenom' => 'Le prénom', 'nom' => 'Le nom'] as $cle => $libelle) {
                if ('' === $saisie[$cle] || mb_strlen($saisie[$cle]) > 50) {
                    $erreurs[$cle] = $libelle.' est obligatoire (50 caractères maximum).';
                }
            }
            if (!preg_match('/^[a-z0-9._-]{3,50}$/i', $saisie['username'])) {
                $erreurs['username'] = 'Nom d’utilisateur : 3 à 50 caractères (lettres, chiffres, . _ -).';
            } elseif ($repo->findOneBy(['username' => $saisie['username']])) {
                $erreurs['username'] = 'Ce nom d’utilisateur est déjà pris.';
            }
            if ('' !== $saisie['email'] && !filter_var($saisie['email'], FILTER_VALIDATE_EMAIL)) {
                $erreurs['email'] = 'Adresse mail invalide.';
            }
            if (mb_strlen($motDePasse) < 8) {
                $erreurs['password'] = 'Le mot de passe doit contenir au moins 8 caractères.';
            }

            if (!$erreurs) {
                $serveur = (new Utilisateur())
                    ->setPrenom($saisie['prenom'])->setNom($saisie['nom'])->setUsername($saisie['username'])
                    ->setEmail($saisie['email'] ?: null)->setTelephone($saisie['telephone'] ?: null)
                    ->setIsGerant(false)->setIsChef($chef);
                $serveur->setPassword($hasher->hashPassword($serveur, $motDePasse));
                $em->persist($serveur);
                $em->flush();
                $this->addFlash('success', sprintf('Le serveur %s a été créé (identifiant « %s »).', $serveur->getNomComplet(), $serveur->getUsername()));

                return $this->redirectToRoute('admin_serveurs');
            }
        }

        return $this->render('admin/serveurs.html.twig', ['equipe' => $repo->equipe(), 'saisie' => $saisie, 'erreurs' => $erreurs]);
    }
}
