<?php declare(strict_types=1);

namespace Aaix\StripePayments\Tests\Datev\Dispatch;

use Aaix\StripePayments\Account\AccountRepository;
use Aaix\StripePayments\Account\SecretCipher;
use Aaix\StripePayments\Api\StripeClientFactory;
use Aaix\StripePayments\Datev\BookingFactory;
use Aaix\StripePayments\Datev\DatevExporter;
use Aaix\StripePayments\Datev\DatevProfileRepository;
use Aaix\StripePayments\Datev\Dispatch\DeliveryResultSubscriber;
use Aaix\StripePayments\Datev\Dispatch\Dispatch;
use Aaix\StripePayments\Datev\Dispatch\Dispatcher;
use Aaix\StripePayments\Datev\Dispatch\DispatchException;
use Aaix\StripePayments\Datev\Dispatch\DispatchInterval;
use Aaix\StripePayments\Datev\Dispatch\DispatchMailer;
use Aaix\StripePayments\Datev\Dispatch\DispatchRepository;
use Aaix\StripePayments\Datev\Dispatch\DispatchSchedule;
use Aaix\StripePayments\Datev\Dispatch\DispatchScheduleRepository;
use Aaix\StripePayments\Datev\Dispatch\DispatchStatus;
use Aaix\StripePayments\Datev\Dispatch\FailureNotifier;
use Aaix\StripePayments\Payout\OrderReferenceReader;
use Aaix\StripePayments\Payout\PayoutReader;
use Aaix\StripePayments\Tests\StripeSamples as Sample;
use Aaix\StripePayments\Transaction\OrderMatcher;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use GuzzleHttp\Client;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Log\NullLogger;
use Shopware\Core\Content\Mail\MailException;
use Shopware\Core\Content\Mail\Service\AbstractMailService;
use Shopware\Core\Content\MailTemplate\MailTemplateCollection;
use Shopware\Core\Content\MailTemplate\MailTemplateEntity;
use Shopware\Core\Content\MailTemplate\Service\Event\MailBeforeSentEvent;
use Shopware\Core\Content\MailTemplate\Service\Event\MailErrorEvent;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenContainerEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\Framework\Event\NestedEventCollection;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Mailer\Event\FailedMessageEvent;
use Symfony\Component\Mime\Email;

#[RequiresPhpExtension('pdo_sqlite')]
final class DispatcherTest extends TestCase
{
    private const ACCOUNT = '11111111111111111111111111111111';
    private const DUE = '2027-01-05T08:00:00+01:00';

    private Connection $connection;
    private DispatchRepository $dispatches;
    private DispatchScheduleRepository $schedules;
    private Dispatcher $dispatcher;
    private DeliveryResultSubscriber $results;

    /**
     * @var list<array{subject: string, recipients: list<string>, files: list<string>, bookings: int}>
     */
    private array $sent = [];
    private ?Email $lastMail = null;
    private int $notifications = 0;
    private bool $isMailServerDown = false;
    private bool $isStripeDown = false;
    private bool $isDeliveryDisabled = false;

    /**
     * @var list<array<string, mixed>>
     */
    private array $transactions = [];

    protected function setUp(): void
    {
        $this->transactions = [Sample::transaction('a', '2026-12-22T10:00:00Z', 'charge', 14890, 248)];
        $this->connection = $this->database();
        $this->dispatches = new DispatchRepository($this->connection);
        $this->schedules = new DispatchScheduleRepository($this->connection);
        $accounts = new AccountRepository($this->connection);

        $notifications = $this->createStub(EntityRepository::class);
        $notifications->method('create')->willReturnCallback(function (array $data, Context $context): EntityWrittenContainerEvent {
            ++$this->notifications;

            return new EntityWrittenContainerEvent($context, new NestedEventCollection(), []);
        });
        $notifier = new FailureNotifier($notifications, $accounts, $this->connection);
        $this->results = new DeliveryResultSubscriber($this->dispatches, $notifier);
        $this->dispatcher = new Dispatcher($accounts, $this->schedules, $this->dispatches, $this->exporter(), $this->mailer(), $notifier, $this->connection, new NullLogger());
    }

    public function testSendsAPeriodExactlyOnce(): void
    {
        $this->schedule();
        $this->runAt('2027-01-05T07:59:00+01:00');
        self::assertSame([], $this->sent);

        $this->runAt(self::DUE);
        $this->runAt('2027-01-05T08:05:00+01:00');

        self::assertSame([['subject' => 'DATEV', 'recipients' => ['advisor@example.com'], 'files' => ['EXTF_Stripe_2026-12.csv'], 'bookings' => 2]], $this->sent);
        self::assertSame([DispatchStatus::Sent], $this->statuses());
        self::assertSame('2027-01-01', $this->schedules->find(self::ACCOUNT)?->nextDay);
    }

    public function testCatchesUpOnMissedPeriods(): void
    {
        $this->schedule(['nextDay' => '2026-11-01']);
        $this->transactions[] = Sample::transaction('b', '2026-11-10T10:00:00Z', 'charge', 1000);
        $this->runAt(self::DUE);

        self::assertSame([['EXTF_Stripe_2026-11.csv'], ['EXTF_Stripe_2026-12.csv']], array_column($this->sent, 'files'));
    }

    public function testAttachesAFileForEveryMonth(): void
    {
        $this->schedule(['interval' => DispatchInterval::Weekly, 'nextDay' => '2026-12-28']);
        $this->transactions = [Sample::transaction('a', '2026-12-30T10:00:00Z', 'charge', 1000), Sample::transaction('b', '2027-01-02T10:00:00Z', 'charge', 2000)];
        $this->runAt('2027-01-08T08:00:00+01:00');

        self::assertSame([['EXTF_Stripe_2026-12-28_2026-12-31.csv', 'EXTF_Stripe_2027-01-01_2027-01-03.csv']], array_column($this->sent, 'files'));
    }

    public function testLogsAPeriodWithoutBookingsButSendsNothing(): void
    {
        $this->schedule();
        $this->transactions = [];
        $this->runAt(self::DUE);

        self::assertSame([], $this->sent);
        self::assertSame([DispatchStatus::Empty], $this->statuses());
    }

    public function testTriesThreeTimesAndThenReports(): void
    {
        $this->schedule();
        $this->isMailServerDown = true;
        $this->runAt(self::DUE);
        $this->runAt('2027-01-05T08:05:00+01:00');
        self::assertSame([[DispatchStatus::Waiting], 1, 0], [$this->statuses(), $this->latest()->attempts, $this->notifications]);

        $this->runAt('2027-01-05T08:15:00+01:00');
        $this->runAt('2027-01-05T08:30:00+01:00');
        $this->runAt('2027-01-05T09:00:00+01:00');

        $dispatch = $this->latest();
        self::assertSame([DispatchStatus::Failed, 3, 1], [$dispatch->status, $dispatch->attempts, $this->notifications]);
        self::assertSame(['AAIX_STRIPE__MAIL_NOT_SENT', ['reason' => 'Connection refused']], [$dispatch->failureCode, $dispatch->failureValues]);
        self::assertSame([$dispatch->id], array_column($this->dispatches->unresolved(self::ACCOUNT), 'id'));
    }

    public function testRecoversWhenStripeAnswersAgain(): void
    {
        $this->schedule();
        $this->isStripeDown = true;
        $this->runAt(self::DUE);
        self::assertSame('AAIX_STRIPE__TRANSACTIONS_UNREADABLE', $this->latest()->failureCode);

        $this->isStripeDown = false;
        $this->runAt('2027-01-05T08:15:00+01:00');

        self::assertCount(1, $this->sent);
        self::assertSame([DispatchStatus::Sent], $this->statuses());
        self::assertNull($this->latest()->failureCode);
    }

    public function testDoesNotSendWhatMayHaveBeenSentAlready(): void
    {
        $this->schedule();
        $dispatch = $this->dispatches->create(self::ACCOUNT, $this->schedules->find(self::ACCOUNT)->nextPeriod(), ['advisor@example.com'], null, new \DateTimeImmutable(self::DUE));
        $this->schedules->advance(self::ACCOUNT, $this->schedules->find(self::ACCOUNT));
        self::assertTrue($this->dispatches->claim($dispatch->id, new \DateTimeImmutable(self::DUE)));
        self::assertFalse($this->dispatches->claim($dispatch->id, new \DateTimeImmutable(self::DUE)));

        $this->runAt('2027-01-05T08:30:00+01:00');
        self::assertSame([DispatchStatus::Sending], $this->statuses());
        $this->runAt('2027-01-05T09:05:00+01:00');

        self::assertSame([[], [DispatchStatus::Failed], 1], [$this->sent, $this->statuses(), $this->notifications]);
        self::assertSame('AAIX_STRIPE__DATEV_DISPATCH_INTERRUPTED', $this->latest()->failureCode);
    }

    public function testSendsTheSameFileAgain(): void
    {
        $this->schedule();
        $this->runAt(self::DUE);
        $original = $this->latest();
        $this->transactions[] = Sample::transaction('late', '2026-12-23T10:00:00Z', 'charge', 500);

        $repeated = $this->dispatcher->sendAgain($original, ['office@example.com'], 'Lena Berg', new \DateTimeImmutable('2027-01-06T10:00:00Z'));

        self::assertSame([DispatchStatus::Sent, 'Lena Berg', 2], [$repeated->status, $repeated->sentBy, $repeated->bookingCount]);
        self::assertSame(['office@example.com'], $this->sent[1]['recipients']);
        self::assertEquals($this->dispatches->export($original->id), $this->dispatches->export($repeated->id));
    }

    public function testResendingSettlesAFailure(): void
    {
        $this->schedule();
        $this->isStripeDown = true;
        foreach (['08:00', '08:15', '08:30'] as $time) {
            $this->runAt("2027-01-05T{$time}:00+01:00");
        }
        $this->isStripeDown = false;
        $this->dispatcher->sendAgain($this->latest(), ['advisor@example.com'], 'Lena Berg', new \DateTimeImmutable('2027-01-05T10:00:00Z'));

        self::assertCount(1, $this->sent);
        self::assertSame([], $this->dispatches->unresolved(self::ACCOUNT));
    }

    public function testRefusesToRepeatARunningDispatch(): void
    {
        $this->schedule();
        $this->isMailServerDown = true;
        $this->runAt(self::DUE);

        $this->expectException(DispatchException::class);
        $this->dispatcher->sendAgain($this->latest(), ['advisor@example.com'], 'Lena Berg', new \DateTimeImmutable('2027-01-05T07:05:00Z'));
    }

    public function testDoesNotClaimSuccessWhenTheShopSendsNoMails(): void
    {
        $this->schedule();
        $this->isDeliveryDisabled = true;
        $this->runAt(self::DUE);

        self::assertSame([[], 'AAIX_STRIPE__MAIL_DISABLED'], [$this->sent, $this->latest()->failureCode]);
    }

    public function testDoesNothingWhileSwitchedOff(): void
    {
        $this->schedule(['isActive' => false]);
        $this->runAt(self::DUE);

        self::assertSame([[], []], [$this->sent, $this->statuses()]);
    }

    public function testNoticesAFailureInTheMailQueue(): void
    {
        $this->schedule();
        $this->runAt(self::DUE);
        self::assertSame([DispatchStatus::Sent], $this->statuses());

        $this->results->onFailed(new FailedMessageEvent($this->lastMail ?? new Email(), new \RuntimeException('Mailbox unavailable')));

        self::assertSame([DispatchStatus::Failed, ['reason' => 'Mailbox unavailable'], 1], [$this->latest()->status, $this->latest()->failureValues, $this->notifications]);
    }

    private function runAt(string $now): void
    {
        $this->dispatcher->run(new \DateTimeImmutable($now));
    }

    /**
     * @return list<DispatchStatus>
     */
    private function statuses(): array
    {
        return array_column($this->dispatches->page(self::ACCOUNT, 10, 0), 'status');
    }

    private function latest(): Dispatch
    {
        return $this->dispatches->page(self::ACCOUNT, 1, 0)[0];
    }

    /**
     * @param array<string, mixed> $changes
     */
    private function schedule(array $changes = []): void
    {
        $this->schedules->save(self::ACCOUNT, new DispatchSchedule(...[
            'isActive' => true,
            'recipients' => ['advisor@example.com'],
            'interval' => DispatchInterval::Monthly,
            'delayDays' => 5,
            'sendTime' => '08:00',
            'nextDay' => '2026-12-01',
            ...$changes,
        ]));
    }

    private function exporter(): DatevExporter
    {
        $stripe = function (RequestInterface $request): PromiseInterface {
            if ($this->isStripeDown) {
                return Create::promiseFor(new Response(400, ['Stripe-Should-Retry' => 'false'], '{"error": {"message": "Down"}}'));
            }
            parse_str($request->getUri()->getQuery(), $query);
            $isPayout = str_ends_with($request->getUri()->getPath(), '/payouts');

            return Create::promiseFor(Sample::page(false, ...($isPayout ? [] : array_values(array_filter(
                $this->transactions,
                static fn (array $transaction) => $transaction['created'] >= $query['created']['gte'] && $transaction['created'] < $query['created']['lt'],
            )))));
        };
        $orders = $this->createStub(Connection::class);
        $orders->method('fetchAllAssociativeIndexed')->willReturn([]);

        return new DatevExporter(
            new PayoutReader(new StripeClientFactory(new SecretCipher('secret'), new Client(['handler' => $stripe])), new OrderMatcher($orders)),
            new DatevProfileRepository($this->connection),
            new BookingFactory(new OrderReferenceReader($orders)),
        );
    }

    private function mailer(): DispatchMailer
    {
        $events = new EventDispatcher();
        $mails = $this->createStub(AbstractMailService::class);
        $mails->method('send')->willReturnCallback(function (array $data, Context $context, array $values) use ($events): ?Email {
            $mail = (new Email())->subject($data['subject']);
            $events->dispatch(new MailBeforeSentEvent($data, $mail, $context));
            if ($this->isMailServerDown) {
                $events->dispatch(new MailErrorEvent($context, null, MailException::mailTransportFailedException(new \RuntimeException('Connection refused'))));

                return null;
            }
            $this->sent[] = [
                'subject' => $data['subject'],
                'recipients' => array_keys($data['recipients']),
                'files' => array_column($data['binAttachments'], 'fileName'),
                'bookings' => $values['bookingCount'],
            ];

            return $this->lastMail = $mail;
        });

        $template = new MailTemplateEntity();
        $template->setId(self::ACCOUNT);
        $template->setTranslated(['subject' => 'DATEV', 'senderName' => 'Shop', 'contentHtml' => 'Text', 'contentPlain' => 'Text']);
        $templates = $this->createStub(EntityRepository::class);
        $templates->method('search')->willReturnCallback(
            static fn (Criteria $criteria, Context $context) => new EntitySearchResult('mail_template', 1, new MailTemplateCollection([$template]), null, $criteria, $context),
        );
        $config = $this->createStub(SystemConfigService::class);
        $config->method('getBool')->willReturnCallback(fn () => $this->isDeliveryDisabled);

        return new DispatchMailer($mails, $templates, $config, $events, $this->connection);
    }

    private function database(): Connection
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        foreach ([
            'locale (id, code)',
            'language (id, locale_id)',
            'aaix_stripe_account (id, name, account_ref, livemode, publishable_key, secret_key, secret_key_hint, webhook_ref, webhook_secret, available_methods, synced_at)',
            'aaix_stripe_datev_profile (account_id, consultant_number, client_number, fiscal_year_start_month, account_number_length, chart_of_accounts,
                open_item_number, customer_account_source, customer_account, balance_account, fee_account, payout_account, other_account)',
            'aaix_stripe_datev_schedule (account_id, is_active INTEGER, recipients, send_interval, delay_days, send_time, next_day, created_at, updated_at)',
            'aaix_stripe_datev_dispatch (id, account_id, first_day, last_day, recipients, sent_by, status, attempts INTEGER DEFAULT 0, next_attempt_at, files,
                booking_count, failure_code, failure_values, started_at, created_at)',
        ] as $table) {
            $connection->executeStatement('CREATE TABLE ' . $table);
        }
        $id = hex2bin(self::ACCOUNT);
        $connection->insert('aaix_stripe_account', [
            'id' => $id, 'name' => 'Shop', 'livemode' => 0, 'publishable_key' => 'pk_test_1', 'secret_key' => (new SecretCipher('secret'))->encrypt('sk_test_1'),
            'secret_key_hint' => '', 'available_methods' => '[]',
        ]);
        $connection->insert('aaix_stripe_datev_profile', [
            'account_id' => $id, 'consultant_number' => 29098, 'client_number' => 55003, 'fiscal_year_start_month' => 1, 'account_number_length' => 4,
            'chart_of_accounts' => '03', 'open_item_number' => 'invoice', 'customer_account_source' => 'collective', 'customer_account' => 10000,
            'balance_account' => 1365, 'fee_account' => 4970, 'payout_account' => 1360, 'other_account' => 1590,
        ]);

        return $connection;
    }
}
