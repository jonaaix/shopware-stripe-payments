<?php declare(strict_types=1);

namespace Aaix\StripePayments\Datev\Dispatch;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Mailer\Event\FailedMessageEvent;
use Symfony\Component\Mailer\Event\SentMessageEvent;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\RawMessage;

// Shops may hand their e-mails to a queue. Then a dispatch looks sent at first, and only the queue learns that the mail server refused it.
final readonly class DeliveryResultSubscriber implements EventSubscriberInterface
{
    public function __construct(private DispatchRepository $dispatches, private FailureNotifier $notifier)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            FailedMessageEvent::class => 'onFailed',
            SentMessageEvent::class => 'onSent',
        ];
    }

    public function onFailed(FailedMessageEvent $event): void
    {
        $dispatch = $this->dispatchIn($event->getMessage(), DispatchStatus::Sent);
        if ($dispatch !== null) {
            $reason = DispatchException::notSent($event->getError()->getMessage());
            $this->dispatches->fail($dispatch->id, $reason->getErrorCode(), $reason->getParameters(), null);
            $this->notifier->notify($dispatch);
        }
    }

    public function onSent(SentMessageEvent $event): void
    {
        $dispatch = $this->dispatchIn($event->getMessage()->getOriginalMessage(), DispatchStatus::Failed);
        if ($dispatch !== null) {
            $this->dispatches->finish($dispatch->id, DispatchStatus::Sent);
        }
    }

    private function dispatchIn(RawMessage $message, DispatchStatus $status): ?Dispatch
    {
        $id = $message instanceof Message ? $message->getHeaders()->get(DispatchMailer::DISPATCH_HEADER)?->getBodyAsString() : null;
        $dispatch = $id === null ? null : $this->dispatches->find($id);

        return $dispatch?->status === $status ? $dispatch : null;
    }
}
