<?php declare(strict_types=1);

namespace Aaix\StripePayments\Datev\Dispatch;

use Aaix\StripePayments\Account\Account;
use Aaix\StripePayments\Datev\DatevExport;
use Aaix\StripePayments\Payout\BookingPeriod;
use Doctrine\DBAL\Connection;
use Shopware\Core\Content\Mail\MailException;
use Shopware\Core\Content\Mail\Service\AbstractMailService;
use Shopware\Core\Content\Mail\Service\MailSender;
use Shopware\Core\Content\MailTemplate\MailTemplateCollection;
use Shopware\Core\Content\MailTemplate\MailTemplateEntity;
use Shopware\Core\Content\MailTemplate\Service\Event\MailBeforeSentEvent;
use Shopware\Core\Content\MailTemplate\Service\Event\MailErrorEvent;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Api\Context\SystemSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\Maintenance\Staging\Event\SetupStagingEvent;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

final readonly class DispatchMailer
{
    public const TEMPLATE_TYPE = 'aaix_stripe.datev_dispatch';
    public const DISPATCH_HEADER = 'X-Aaix-Stripe-Dispatch';

    private const DAY_FORMAT = 'd.m.Y';

    /**
     * @param EntityRepository<MailTemplateCollection> $mailTemplateRepository
     */
    public function __construct(
        private AbstractMailService $mails,
        private EntityRepository $mailTemplateRepository,
        private SystemConfigService $config,
        private EventDispatcherInterface $events,
        private Connection $connection,
    ) {
    }

    /**
     * @param list<string> $recipients
     */
    public function send(Account $account, BookingPeriod $period, DatevExport $export, array $recipients, string $dispatchId): void
    {
        $this->deliver($account, $period, $export, $recipients, '', $dispatchId);
    }

    public function sendTest(Account $account, BookingPeriod $period, DatevExport $export, string $recipient): void
    {
        $this->deliver($account, $period, $export, [$recipient], 'Test: ', null);
    }

    public function findTemplate(Context $context): ?MailTemplateEntity
    {
        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('mailTemplateType.technicalName', self::TEMPLATE_TYPE))
            ->addSorting(new FieldSorting('createdAt'))
            ->setLimit(1);

        return $this->mailTemplateRepository->search($criteria, $context)->getEntities()->first();
    }

    /**
     * @param list<string> $recipients
     */
    private function deliver(Account $account, BookingPeriod $period, DatevExport $export, array $recipients, string $subjectPrefix, ?string $dispatchId): void
    {
        // Shopware drops the e-mail without an error in these cases, and a copy of the shop must not reach the tax advisor.
        if ($this->config->getBool(MailSender::DISABLE_MAIL_DELIVERY) || $this->config->getBool(SetupStagingEvent::CONFIG_FLAG)) {
            throw DispatchException::deliveryDisabled();
        }
        $context = $this->germanContext();
        $template = $this->findTemplate($context) ?? throw DispatchException::missingTemplate();

        $this->sendOrFail([
            'recipients' => array_fill_keys($recipients, null),
            'senderName' => $template->getTranslation('senderName'),
            'subject' => $subjectPrefix . $template->getTranslation('subject'),
            'contentHtml' => $template->getTranslation('contentHtml'),
            'contentPlain' => $template->getTranslation('contentPlain'),
            'templateId' => $template->getId(),
            'binAttachments' => array_map(
                static fn (array $file) => ['content' => (string) base64_decode($file['content'], true), 'fileName' => $file['name'], 'mimeType' => 'text/csv'],
                $export->files,
            ),
        ], [
            'shopName' => $this->config->getString('core.basicInformation.shopName'),
            'accountName' => $account->name,
            'firstDay' => $period->days->firstDay->format(self::DAY_FORMAT),
            'lastDay' => $period->days->lastDay->format(self::DAY_FORMAT),
            'bookingCount' => $export->bookingCount,
            'fileNames' => array_column($export->files, 'name'),
        ], $context, $dispatchId);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $templateData
     */
    private function sendOrFail(array $data, array $templateData, Context $context, ?string $dispatchId): void
    {
        $failure = null;
        $rememberFailure = static function (MailErrorEvent $event) use (&$failure): void {
            $failure = $event;
        };
        $markMail = static function (MailBeforeSentEvent $event) use ($dispatchId): void {
            if ($dispatchId !== null) {
                $event->getMessage()->getHeaders()->addTextHeader(self::DISPATCH_HEADER, $dispatchId);
            }
        };
        $this->events->addListener(MailErrorEvent::class, $rememberFailure);
        $this->events->addListener(MailBeforeSentEvent::class, $markMail);
        try {
            $mail = $this->mails->send($data, $context, $templateData);
        } catch (\Throwable $e) {
            throw DispatchException::notSent($e->getMessage(), $e);
        } finally {
            $this->events->removeListener(MailErrorEvent::class, $rememberFailure);
            $this->events->removeListener(MailBeforeSentEvent::class, $markMail);
        }

        if ($mail === null) {
            $cause = $failure?->getThrowable();
            $reason = $cause instanceof MailException ? $cause->getParameter('errorMessage') : null;
            throw DispatchException::notSent($reason ?? $cause?->getMessage() ?? $failure?->getMessage() ?? 'Shopware gave no reason.', $cause);
        }
    }

    private function germanContext(): Context
    {
        // The e-mail goes to a German tax advisor, whatever language the shop uses.
        $languageId = $this->connection->fetchOne(
            'SELECT LOWER(HEX(language.id)) FROM language INNER JOIN locale ON locale.id = language.locale_id WHERE locale.code = ? LIMIT 1',
            ['de-DE'],
        );

        return new Context(new SystemSource(), languageIdChain: array_values(array_unique(array_filter([$languageId, Defaults::LANGUAGE_SYSTEM]))));
    }
}
