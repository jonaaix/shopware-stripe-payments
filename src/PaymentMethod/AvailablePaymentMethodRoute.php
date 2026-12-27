<?php declare(strict_types=1);

namespace Aaix\StripePayments\PaymentMethod;

use Shopware\Core\Checkout\Payment\SalesChannel\AbstractPaymentMethodRoute;
use Shopware\Core\Checkout\Payment\SalesChannel\PaymentMethodRoute;
use Shopware\Core\Checkout\Payment\SalesChannel\PaymentMethodRouteResponse;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\HttpFoundation\Request;

#[AsDecorator(PaymentMethodRoute::class)]
final class AvailablePaymentMethodRoute extends AbstractPaymentMethodRoute
{
    public function __construct(
        #[AutowireDecorated]
        private readonly AbstractPaymentMethodRoute $decorated,
        private readonly StripeMethodAvailability $availability,
    ) {
    }

    public function getDecorated(): AbstractPaymentMethodRoute
    {
        return $this->decorated;
    }

    public function load(Request $request, SalesChannelContext $context, Criteria $criteria): PaymentMethodRouteResponse
    {
        $response = $this->decorated->load($request, $context, $criteria);
        $paymentMethods = $response->getPaymentMethods();
        $unavailable = $this->availability->unavailableIds($paymentMethods, $context);
        if ($unavailable === []) {
            return $response;
        }

        foreach ($unavailable as $id) {
            $paymentMethods->remove($id);
        }
        $response->getObject()->assign(['elements' => $paymentMethods->getElements(), 'total' => $paymentMethods->count()]);

        return $response;
    }
}
