<?php

namespace App\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * Filtres Twig de dates en français (sans dépendre de twig/intl-extra).
 */
class AppExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [
            new TwigFilter('jour_fr', [self::class, 'jour']),
            new TwigFilter('heure', [self::class, 'heure']),
        ];
    }

    /** « vendredi 27 novembre » (ou avec l'année). */
    public static function jour(\DateTimeInterface|string|null $date, bool $avecAnnee = false): string
    {
        if (null === $date || '' === $date) {
            return '';
        }
        $date = \is_string($date) ? new \DateTimeImmutable($date) : $date;
        $formatter = new \IntlDateFormatter('fr_FR', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, date_default_timezone_get(), \IntlDateFormatter::GREGORIAN, $avecAnnee ? 'EEEE d MMMM y' : 'EEEE d MMMM');

        return (string) $formatter->format($date);
    }

    /** « 11h00 » */
    public static function heure(\DateTimeInterface $date): string
    {
        return $date->format('H\hi');
    }
}
