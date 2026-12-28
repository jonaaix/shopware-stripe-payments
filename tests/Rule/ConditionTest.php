<?php declare(strict_types=1);

namespace Aaix\StripePayments\Tests\Rule;

use Aaix\StripePayments\Account\Account;
use Aaix\StripePayments\Payment\Payment;
use Aaix\StripePayments\Payment\PaymentSource;
use Aaix\StripePayments\Payment\PaymentStatus;
use Aaix\StripePayments\Rule\Condition\AccountRule;
use Aaix\StripePayments\Rule\Condition\AuthenticatedRule;
use Aaix\StripePayments\Rule\Condition\CardBrandRule;
use Aaix\StripePayments\Rule\Condition\CardFundingRule;
use Aaix\StripePayments\Rule\Condition\CustomerDeclinesRule;
use Aaix\StripePayments\Rule\Condition\CustomerDisputesRule;
use Aaix\StripePayments\Rule\Condition\CustomerPaymentsRule;
use Aaix\StripePayments\Rule\Condition\DeclineReasonRule;
use Aaix\StripePayments\Rule\Condition\DisputeStatusRule;
use Aaix\StripePayments\Rule\Condition\FeeRule;
use Aaix\StripePayments\Rule\Condition\FeeShareRule;
use Aaix\StripePayments\Rule\Condition\ForeignSourceRule;
use Aaix\StripePayments\Rule\Condition\PaymentKindRule;
use Aaix\StripePayments\Rule\Condition\RefundedAmountRule;
use Aaix\StripePayments\Rule\Condition\RefundedShareRule;
use Aaix\StripePayments\Rule\Condition\RiskLevelRule;
use Aaix\StripePayments\Rule\Condition\SourceCountryRule;
use Aaix\StripePayments\Rule\Condition\TestModeRule;
use Aaix\StripePayments\Rule\Condition\UsedRule;
use Aaix\StripePayments\Rule\Condition\WalletRule;
use Aaix\StripePayments\Rule\CustomerHistory;
use Aaix\StripePayments\Rule\StripeFacts;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\Rule\CartRuleScope;
use Shopware\Core\Checkout\Payment\PaymentMethodEntity;
use Shopware\Core\Framework\Rule\Rule;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

final class ConditionTest extends TestCase
{
    #[DataProvider('conditions')]
    public function testMatches(bool $expected, Rule $rule, StripeFacts $facts, string $paymentMethod = 'aaix_stripe_card'): void
    {
        $restored = unserialize(serialize($rule));

        self::assertInstanceOf(Rule::class, $restored);
        self::assertSame($expected, $restored->match($this->scope($facts, $paymentMethod)));
    }

    /**
     * @return iterable<string, array{0: bool, 1: Rule, 2: StripeFacts, 3?: string}>
     */
    public static function conditions(): iterable
    {
        $paid = new StripeFacts(self::account(false), self::payment(), ['country-de'], 'DE');
        $foreign = new StripeFacts(self::account(true), self::payment(), ['country-de'], 'AT');
        $none = new StripeFacts();

        yield 'used' => [true, new UsedRule(true), $paid];
        yield 'not used' => [true, new UsedRule(false), $none];
        yield 'used, but expected otherwise' => [false, new UsedRule(false), $paid];

        yield 'risk among others' => [true, new RiskLevelRule('=', ['elevated', 'highest']), new StripeFacts(payment: self::payment(['riskLevel' => 'elevated']))];
        yield 'risk is another' => [false, new RiskLevelRule('=', ['elevated']), $paid];
        yield 'risk excluded' => [true, new RiskLevelRule('!=', ['elevated']), $paid];
        yield 'risk without payment' => [false, new RiskLevelRule('=', ['normal']), $none];
        yield 'risk excluded without payment' => [true, new RiskLevelRule('!=', ['highest']), $none];

        yield 'dispute needs a response' => [true, new DisputeStatusRule('=', ['needs_response']), new StripeFacts(payment: self::payment(['disputeStatus' => 'needs_response']))];
        yield 'inquiry is no dispute yet' => [false, new DisputeStatusRule('=', ['needs_response']), new StripeFacts(payment: self::payment(['disputeStatus' => 'warning_needs_response']))];
        yield 'dispute lost' => [false, new DisputeStatusRule('=', ['needs_response']), new StripeFacts(payment: self::payment(['disputeStatus' => 'lost']))];
        yield 'decline reason' => [true, new DeclineReasonRule('=', ['insufficient_funds']), new StripeFacts(payment: self::payment(['failureReason' => 'insufficient_funds']))];
        yield 'unknown decline reason' => [true, new DeclineReasonRule('=', ['other']), new StripeFacts(payment: self::payment(['failureReason' => 'do_not_honor']))];

        yield 'refunded amount' => [true, new RefundedAmountRule('>=', 25.0), new StripeFacts(payment: self::payment(['amountRefunded' => 2500]))];
        yield 'refunded amount too low' => [false, new RefundedAmountRule('>', 25.0), new StripeFacts(payment: self::payment(['amountRefunded' => 2500]))];
        yield 'refunded share' => [true, new RefundedShareRule('=', 25.0), new StripeFacts(payment: self::payment(['amountRefunded' => 2500]))];
        yield 'fee' => [true, new FeeRule('=', 1.75), $paid];
        yield 'fee share' => [true, new FeeShareRule('=', 1.75), $paid];
        yield 'unknown fee' => [false, new FeeRule('>=', 0.0), $none];

        yield 'card brand' => [true, new CardBrandRule('=', ['visa']), $paid];
        yield 'card funding' => [false, new CardFundingRule('=', ['prepaid']), $paid];
        yield 'wallet' => [true, new WalletRule('=', ['apple_pay']), $paid];
        yield 'country' => [true, new SourceCountryRule('=', ['country-de', 'country-fr']), $paid];
        yield 'same country' => [true, new ForeignSourceRule(false), $paid];
        yield 'other country' => [true, new ForeignSourceRule(true), $foreign];
        yield 'unknown country' => [false, new ForeignSourceRule(true), $none];
        yield 'authenticated' => [true, new AuthenticatedRule(true), $paid];

        yield 'account' => [true, new AccountRule('=', ['account']), $paid];
        yield 'other account' => [true, new AccountRule('!=', ['other']), $paid];
        yield 'test mode' => [true, new TestModeRule(true), $paid];
        yield 'live mode' => [false, new TestModeRule(true), $foreign];
        yield 'no account is not a test' => [false, new TestModeRule(true), $none];

        yield 'direct debit arrives later' => [true, new PaymentKindRule('=', ['confirmed_later']), $none, 'aaix_stripe_sepa_debit'];
        yield 'wallet is also instant' => [true, new PaymentKindRule('=', ['instant']), $none, 'aaix_stripe_apple_pay'];
        yield 'foreign method has no kind' => [false, new PaymentKindRule('=', ['instant']), $none, 'payment_invoicepayment'];

        $history = new CustomerHistory([
            self::payment(['disputeStatus' => 'needs_response']),
            self::payment(['disputeStatus' => 'won', 'orderId' => 'current']),
            self::payment(['amountRefunded' => 10000]),
            self::payment(['status' => PaymentStatus::RequiresPaymentMethod, 'failureReason' => 'expired_card']),
            self::payment(['status' => PaymentStatus::RequiresPaymentMethod, 'failureReason' => 'payment_method_customer_decline']),
            self::payment(['status' => PaymentStatus::Canceled, 'failureReason' => 'expired_card', 'createdAt' => new \DateTimeImmutable('-20 days')]),
        ]);
        $customer = new StripeFacts(history: $history, earlierHistory: $history->withoutOrder('current'));
        yield 'one open dispute' => [true, new CustomerDisputesRule('=', 1), $customer];
        yield 'success of the current order does not count' => [true, new CustomerPaymentsRule('=', 0), $customer];
        yield 'success counts' => [true, new CustomerPaymentsRule('=', 1), new StripeFacts(earlierHistory: $history)];
        yield 'declines in a week' => [true, new CustomerDeclinesRule('=', 1, '7'), $customer];
        yield 'declines in a month' => [true, new CustomerDeclinesRule('=', 2, '30'), $customer];
        $inquiry = new StripeFacts(earlierHistory: new CustomerHistory([self::payment(['disputeStatus' => 'warning_needs_response'])]));
        yield 'inquiry is no earlier dispute' => [true, new CustomerDisputesRule('=', 0), $inquiry];
        yield 'payment with an inquiry counts as successful' => [true, new CustomerPaymentsRule('=', 1), $inquiry];
        yield 'no history' => [false, new CustomerDisputesRule('>=', 1), $none];
    }

    private function scope(StripeFacts $facts, string $paymentMethod): CartRuleScope
    {
        $method = new PaymentMethodEntity();
        $method->setTechnicalName($paymentMethod);
        $context = $this->createStub(SalesChannelContext::class);
        $context->method('getPaymentMethod')->willReturn($method);
        $cart = new Cart('cart');
        $cart->getData()->set(StripeFacts::KEY, $facts);

        return new CartRuleScope($cart, $context);
    }

    private static function account(bool $livemode): Account
    {
        return new Account('account', 'Shop', null, $livemode, 'pk', 'encrypted', '1234', null, null, [], null);
    }

    /**
     * @param array<string, mixed> $changes
     */
    private static function payment(array $changes = []): Payment
    {
        return new Payment(...[
            'id' => 'payment',
            'accountId' => 'account',
            'orderId' => 'order',
            'orderTransactionId' => 'transaction',
            'intentRef' => 'pi_1',
            'methodType' => 'card',
            'methodLabel' => null,
            'status' => PaymentStatus::Succeeded,
            'currency' => 'EUR',
            'amount' => 10000,
            'amountReceived' => 10000,
            'amountRefunded' => 0,
            'fee' => 175,
            'net' => 9825,
            'settlementCurrency' => 'EUR',
            'riskLevel' => 'normal',
            'disputeStatus' => null,
            'failureReason' => null,
            'nextStep' => null,
            'createdAt' => new \DateTimeImmutable(),
            'source' => new PaymentSource('visa', 'credit', 'DE', 'apple_pay', true),
            ...$changes,
        ]);
    }
}
