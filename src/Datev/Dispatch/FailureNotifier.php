<?php declare(strict_types=1);

namespace Aaix\StripePayments\Datev\Dispatch;

use Aaix\StripePayments\Account\AccountRepository;
use Aaix\StripePayments\Administration\SettingsController;
use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;

final readonly class FailureNotifier
{
    // The administration shows a stored notification as it is, so it cannot be translated there.
    private const MESSAGES = [
        'de' => 'DATEV-Versand fehlgeschlagen: %s (%s). Mehr dazu unter Bestellungen > Stripe > DATEV-Versand.',
        'en' => 'DATEV dispatch failed: %s (%s). Find out more under Orders > Stripe > DATEV dispatch.',
        'es' => 'El envío DATEV ha fallado: %s (%s). Más información en Pedidos > Stripe > Envío DATEV.',
        'fr' => 'L’envoi DATEV a échoué : %s (%s). Plus d’informations sous Commandes > Stripe > Envoi DATEV.',
        'it' => 'Invio DATEV non riuscito: %s (%s). Maggiori informazioni in Ordini > Stripe > Invio DATEV.',
        'nl' => 'DATEV-verzending mislukt: %s (%s). Meer informatie onder Bestellingen > Stripe > DATEV-verzending.',
        'pl' => 'Wysyłka DATEV nie powiodła się: %s (%s). Więcej informacji: Zamówienia > Stripe > Wysyłka DATEV.',
    ];

    /**
     * @param EntityRepository<covariant EntityCollection<covariant Entity>> $notificationRepository
     */
    public function __construct(private EntityRepository $notificationRepository, private AccountRepository $accounts, private Connection $connection)
    {
    }

    public function notify(Dispatch $dispatch): void
    {
        $locale = (string) $this->connection->fetchOne(
            'SELECT locale.code FROM language INNER JOIN locale ON locale.id = language.locale_id WHERE language.id = ?',
            [Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM)],
        );
        $day = static fn (\DateTimeImmutable $day) => (string) \IntlDateFormatter::formatObject($day, [\IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE], $locale);

        $this->notificationRepository->create([[
            'status' => 'error',
            'message' => \sprintf(
                self::MESSAGES[substr($locale, 0, 2)] ?? self::MESSAGES['en'],
                implode(' – ', array_unique([$day($dispatch->period->days->firstDay), $day($dispatch->period->days->lastDay)])),
                $this->accounts->get($dispatch->accountId)->name,
            ),
            'adminOnly' => false,
            'requiredPrivileges' => [SettingsController::VIEWER],
        ]], Context::createCLIContext());
    }
}
