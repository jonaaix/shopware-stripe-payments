<?php declare(strict_types=1);

namespace Aaix\StripePayments\Administration;

use Aaix\StripePayments\Account\AccountRepository;
use Aaix\StripePayments\Datev\DatevExporter;
use Aaix\StripePayments\Datev\DatevProfileRepository;
use Aaix\StripePayments\Datev\Dispatch\Dispatch;
use Aaix\StripePayments\Datev\Dispatch\Dispatcher;
use Aaix\StripePayments\Datev\Dispatch\DispatchException;
use Aaix\StripePayments\Datev\Dispatch\DispatchInterval;
use Aaix\StripePayments\Datev\Dispatch\DispatchMailer;
use Aaix\StripePayments\Datev\Dispatch\DispatchRepository;
use Aaix\StripePayments\Datev\Dispatch\DispatchSchedule;
use Aaix\StripePayments\Datev\Dispatch\DispatchScheduleRepository;
use Aaix\StripePayments\Payout\BookingPeriod;
use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: ['_routeScope' => ['api']])]
final readonly class DatevDispatchController
{
    private const PAGE_SIZE = 50;

    public function __construct(
        private AccountRepository $accounts,
        private DatevProfileRepository $profiles,
        private DispatchScheduleRepository $schedules,
        private DispatchRepository $dispatches,
        private Dispatcher $dispatcher,
        private DispatchMailer $mailer,
        private DatevExporter $exporter,
        private Connection $connection,
    ) {
    }

    #[Route(
        path: '/api/_action/aaix-stripe/account/{accountId}/datev-schedule',
        name: 'api.action.aaix-stripe.account.datev-schedule',
        defaults: ['_acl' => [SettingsController::VIEWER]],
        methods: ['GET'],
    )]
    public function schedule(string $accountId, Context $context): JsonResponse
    {
        $account = $this->accounts->get($accountId);
        $today = self::today();
        $firstOpenDay = $this->dispatches->firstOpenDay($account->id);

        return new JsonResponse([
            'hasDatevProfile' => $this->profiles->find($account->id) !== null,
            'schedule' => $this->schedules->find($account->id),
            'hasDispatches' => $firstOpenDay !== null,
            'periods' => array_map(
                static fn (DispatchInterval $interval) => array_map(self::presentPeriod(...), $interval->selectablePeriods($today, $firstOpenDay)),
                array_column(DispatchInterval::cases(), null, 'value'),
            ),
            'mailTemplateId' => $this->mailer->findTemplate($context)?->getId(),
        ]);
    }

    #[Route(
        path: '/api/_action/aaix-stripe/account/{accountId}/datev-schedule',
        name: 'api.action.aaix-stripe.account.datev-schedule.save',
        defaults: ['_acl' => [SettingsController::EDITOR]],
        methods: ['PUT'],
    )]
    public function save(string $accountId, Request $request): Response
    {
        $account = $this->accounts->get($accountId);
        $this->profiles->get($account->id);
        $data = $request->request;
        $schedule = new DispatchSchedule(
            $data->getBoolean('isActive'),
            $data->all('recipients'),
            self::interval($request),
            $data->getInt('delayDays'),
            $data->getString('sendTime'),
            $data->getString('nextDay'),
        );
        if ($schedule->nextDay < $this->dispatches->firstOpenDay($account->id)) {
            throw DispatchException::invalidSchedule('nextDay');
        }
        $this->schedules->save($account->id, $schedule);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route(
        path: '/api/_action/aaix-stripe/account/{accountId}/datev-schedule/test',
        name: 'api.action.aaix-stripe.account.datev-schedule.test',
        defaults: ['_acl' => [SettingsController::EDITOR]],
        methods: ['POST'],
    )]
    public function test(string $accountId, Request $request, Context $context): JsonResponse
    {
        $account = $this->accounts->get($accountId);
        $interval = self::interval($request);
        $period = $interval->periodFrom($interval->startOf($interval->startOf(self::today())->modify('-1 day')));
        $recipient = $this->user($context)['email'];
        $this->mailer->sendTest($account, $period, $this->exporter->export($account, $period), $recipient);

        return new JsonResponse(['recipient' => $recipient]);
    }

    #[Route(
        path: '/api/_action/aaix-stripe/account/{accountId}/datev-dispatches',
        name: 'api.action.aaix-stripe.account.datev-dispatches',
        defaults: ['_acl' => [SettingsController::VIEWER]],
        methods: ['GET'],
    )]
    public function dispatches(string $accountId, Request $request): JsonResponse
    {
        $account = $this->accounts->get($accountId);
        $schedule = $this->schedules->find($account->id);
        $dispatches = $this->dispatches->page($account->id, self::PAGE_SIZE + 1, max(0, $request->query->getInt('offset')));

        return new JsonResponse([
            'dispatches' => array_map(self::present(...), \array_slice($dispatches, 0, self::PAGE_SIZE)),
            'hasMore' => \count($dispatches) > self::PAGE_SIZE,
            'unresolved' => array_map(self::present(...), $this->dispatches->unresolved($account->id)),
            'next' => $schedule?->isActive ? [
                ...self::presentPeriod($schedule->nextPeriod()),
                'dueAt' => $schedule->dueAt()->format(\DATE_ATOM),
            ] : null,
        ]);
    }

    #[Route(
        path: '/api/_action/aaix-stripe/datev-dispatch/{dispatchId}/files',
        name: 'api.action.aaix-stripe.datev-dispatch.files',
        defaults: ['_acl' => [SettingsController::VIEWER]],
        methods: ['GET'],
    )]
    public function files(string $dispatchId): JsonResponse
    {
        return new JsonResponse(['files' => $this->dispatches->export($this->dispatches->get($dispatchId)->id)?->files ?? []]);
    }

    #[Route(
        path: '/api/_action/aaix-stripe/datev-dispatch/{dispatchId}/send',
        name: 'api.action.aaix-stripe.datev-dispatch.send',
        defaults: ['_acl' => [SettingsController::EDITOR]],
        methods: ['POST'],
    )]
    public function sendAgain(string $dispatchId, Request $request, Context $context): JsonResponse
    {
        $dispatch = $this->dispatcher->sendAgain(
            $this->dispatches->get($dispatchId),
            $request->request->all('recipients'),
            $this->user($context)['name'],
            new \DateTimeImmutable(),
        );

        return new JsonResponse(['dispatch' => self::present($dispatch)]);
    }

    private static function today(): \DateTimeImmutable
    {
        return BookingPeriod::dayOf(new \DateTimeImmutable())->setTime(0, 0);
    }

    private static function interval(Request $request): DispatchInterval
    {
        return DispatchInterval::tryFrom($request->request->getString('interval')) ?? throw DispatchException::invalidSchedule('interval');
    }

    /**
     * @return array{name: string, email: string}
     */
    private function user(Context $context): array
    {
        $source = $context->getSource();
        $userId = $source instanceof AdminApiSource ? $source->getUserId() : null;
        $user = $userId === null ? false : $this->connection->fetchAssociative(
            'SELECT COALESCE(NULLIF(TRIM(CONCAT(first_name, \' \', last_name)), \'\'), username) AS name, email FROM `user` WHERE id = ?',
            [Uuid::fromHexToBytes($userId)],
        );

        return $user ?: throw new AccessDeniedHttpException('This action needs a user who is logged in.');
    }

    /**
     * @return array{firstDay: string, lastDay: string}
     */
    private static function presentPeriod(BookingPeriod $period): array
    {
        return ['firstDay' => $period->firstDay(), 'lastDay' => $period->lastDay()];
    }

    /**
     * @return array<string, mixed>
     */
    private static function present(Dispatch $dispatch): array
    {
        return [
            'id' => $dispatch->id,
            ...self::presentPeriod($dispatch->period),
            'recipients' => $dispatch->recipients,
            'sentBy' => $dispatch->sentBy,
            'status' => $dispatch->status->value,
            'attempts' => $dispatch->attempts,
            'nextAttemptAt' => $dispatch->nextAttemptAt?->format(\DATE_ATOM),
            'bookingCount' => $dispatch->bookingCount,
            'failure' => $dispatch->failureCode === null ? null : ['code' => $dispatch->failureCode, 'values' => (object) $dispatch->failureValues],
            'startedAt' => $dispatch->startedAt->format(\DATE_ATOM),
        ];
    }
}
