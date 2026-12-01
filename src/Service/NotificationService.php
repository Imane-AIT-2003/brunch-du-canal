<?php

namespace App\Service;

use App\Entity\Reservation;
use App\Twig\AppExtension;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Envoie les e-mails au client. Un échec d'envoi n'interrompt jamais le parcours.
 */
class NotificationService
{
    public function __construct(
        private MailerInterface $mailer,
        private UrlGeneratorInterface $urls,
        private LoggerInterface $logger,
        #[Autowire('%app.email_expediteur%')] private string $expediteur,
        #[Autowire('%app.url_site%')] private string $urlSite,
    ) {
    }

    private function resume(Reservation $r): string
    {
        return sprintf('%s à %s · %d personne%s', AppExtension::jour($r->getDateHeureResa()), $r->getDateHeureResa()->format('H\hi'), $r->getNbPlace(), $r->getNbPlace() > 1 ? 's' : '');
    }

    private function lien(string $route): string
    {
        return rtrim($this->urlSite, '/').$this->urls->generate($route);
    }

    private function envoyer(Reservation $r, string $sujet, string $titre, string $message, ?string $route = null, ?string $libelleLien = null): void
    {
        $client = $r->getClient();
        try {
            $email = (new TemplatedEmail())
                ->from(new Address($this->expediteur, 'Brunch du canal'))
                ->to(new Address($client->getEmail(), $client->getPseudo()))
                ->subject($sujet)
                ->htmlTemplate('emails/notification.html.twig')
                ->context([
                    'titre' => $titre,
                    'message' => $message,
                    'pseudo' => $client->getPseudo(),
                    'resume' => $this->resume($r),
                    'table' => $r->getTableResto()?->getLibelle(),
                    'lien' => $route ? $this->lien($route) : null,
                    'libelle_lien' => $libelleLien,
                ]);
            $this->mailer->send($email);
        } catch (\Throwable $e) {
            $this->logger->error('Envoi d’e-mail impossible : '.$e->getMessage());
        }
    }

    public function reservationEnregistree(Reservation $r): void
    {
        $this->envoyer($r, 'Votre réservation est enregistrée', 'Votre table vous attend.',
            'Votre réservation est enregistrée. Pensez à la confirmer, sans quoi elle sera annulée 5 minutes avant votre heure d’arrivée.',
            'app_confirmer', 'Je confirme ma réservation');
    }

    public function inscritListeAttente(Reservation $r): void
    {
        $this->envoyer($r, 'Vous êtes sur la liste d’attente', 'Vous êtes sur la liste d’attente.',
            'Le créneau demandé est complet. Dès qu’une table se libère, notre équipe vous la propose et vous recevez un e-mail pour valider votre réservation.',
            'app_suivi', 'Suivre ma réservation');
    }

    public function tableAttribuee(Reservation $r): void
    {
        $this->envoyer($r, 'Bonne nouvelle : votre réservation est validée', 'Une table vous est attribuée.',
            'Votre réservation est validée. Il ne vous reste qu’à la confirmer sur le site.',
            'app_confirmer', 'Je confirme ma réservation');
    }

    public function reservationConfirmee(Reservation $r): void
    {
        $this->envoyer($r, 'Réservation confirmée', 'À très bientôt au canal.', 'Votre réservation est confirmée. Nous avons hâte de vous recevoir.');
    }

    public function tablePrete(Reservation $r): void
    {
        $this->envoyer($r, 'Votre table est prête', 'Votre table est prête.', 'Vous pouvez venir vous installer, nous vous attendons.');
    }

    public function annulee(Reservation $r, string $motif): void
    {
        $this->envoyer($r, 'Votre réservation est annulée', 'Réservation annulée.', $motif, 'app_reserver', 'Réserver à nouveau');
    }
}
