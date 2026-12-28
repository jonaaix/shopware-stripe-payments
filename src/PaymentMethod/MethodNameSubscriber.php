<?php declare(strict_types=1);

namespace Aaix\StripePayments\PaymentMethod;

use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenEvent;
use Shopware\Core\Framework\Plugin\Event\PluginPostUpdateEvent;
use Shopware\Core\System\Language\LanguageEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

final readonly class MethodNameSubscriber implements EventSubscriberInterface
{
    public function __construct(private PaymentMethodInstaller $installer)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            LanguageEvents::LANGUAGE_WRITTEN_EVENT => 'onLanguageWritten',
            PluginPostUpdateEvent::class => 'onPluginUpdated',
        ];
    }

    public function onLanguageWritten(EntityWrittenEvent $event): void
    {
        $this->installer->addMissingNames($event->getContext());
    }

    public function onPluginUpdated(PluginPostUpdateEvent $event): void
    {
        $this->installer->addMissingNames($event->getContext()->getContext());
    }
}
