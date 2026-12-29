<?php declare(strict_types=1);

use Aaix\StripePayments\Api\StripeClientFactory;
use Aaix\StripePayments\Datev\Dispatch\DispatchMailer;
use Aaix\StripePayments\Datev\Dispatch\SendDatevFilesTask;
use Aaix\StripePayments\Payment\ReconcilePaymentsTask;
use GuzzleHttp\Client;
use Shopware\Core\Content\Mail\Service\MailService;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()->defaults()->autowire()->autoconfigure();

    $services->load('Aaix\\StripePayments\\', '../../')
        ->exclude([
            '../../Resources',
            '../../Migration',
            '../../AaixStripePayments.php',
            '../../**/*Exception.php',
            '../../Account/{Account,ApiKeyPair}.php',
            '../../Api/StripeClient.php',
            '../../Checkout/MandateAcceptance.php',
            '../../Payment/{IntentSnapshot,MethodLabel,MinorUnits,NextStep,Payment,PaymentClaim,PaymentSource,PaymentStatus,TransactionStateMapper}.php',
            '../../PaymentMethod/StripeMethod.php',
            '../../Datev/{Booking,BookingBatchFile,CustomerAccountSource,DatevExport,DatevProfile,OpenItemNumber}.php',
            '../../Datev/Dispatch/{Dispatch,DispatchInterval,DispatchSchedule,DispatchStatus,RecipientList}.php',
            '../../Payout/{BookingPeriod,OrderReference,Payout,PayoutState,PayoutStatement,PeriodPayouts}.php',
            '../../Refund/{Refund,RefundReason,RefundStatus}.php',
            '../../Rule/{Condition,CustomerHistory.php,DeclineReason.php,DisputeProgress.php,PaymentKind.php,StripeFacts.php}',
            '../../Subscription/{SavedMethod,SubscriptionContext}.php',
            '../../Transaction/{Period,Transaction,TransactionKind,TransactionPage}.php',
        ]);

    $services->load('Aaix\\StripePayments\\Administration\\', '../../Administration/*Controller.php')
        ->tag('controller.service_arguments')
        ->public();
    $services->load('Aaix\\StripePayments\\Webhook\\', '../../Webhook/*Controller.php')
        ->tag('controller.service_arguments')
        ->public();

    $services->load('Aaix\\StripePayments\\Rule\\Condition\\', '../../Rule/Condition/*Rule.php')
        ->autowire(false)
        ->tag('shopware.rule.definition');

    $services->set(StripeClientFactory::class)->arg('$http', inline_service(Client::class));
    $services->set(ReconcilePaymentsTask::class)->tag('shopware.scheduled.task');
    $services->set(SendDatevFilesTask::class)->tag('shopware.scheduled.task');
    $services->set(DispatchMailer::class)->arg('$mails', service(MailService::class));
};
