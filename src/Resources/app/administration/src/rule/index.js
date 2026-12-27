const { Component } = Shopware;

const FLOW = ['flow'];
const CHECKOUT_AND_FLOW = ['checkout'];

const CONDITIONS = {
    aaixStripeUsed: FLOW,
    aaixStripeRiskLevel: FLOW,
    aaixStripeDisputeStatus: FLOW,
    aaixStripeDeclineReason: FLOW,
    aaixStripeRefundedAmount: FLOW,
    aaixStripeRefundedShare: FLOW,
    aaixStripeFee: FLOW,
    aaixStripeFeeShare: FLOW,
    aaixStripeCardBrand: FLOW,
    aaixStripeCardFunding: FLOW,
    aaixStripeWallet: FLOW,
    aaixStripeSourceCountry: FLOW,
    aaixStripeForeignSource: FLOW,
    aaixStripeAuthenticated: FLOW,
    aaixStripeAccount: CHECKOUT_AND_FLOW,
    aaixStripeTestMode: CHECKOUT_AND_FLOW,
    aaixStripePaymentKind: CHECKOUT_AND_FLOW,
    aaixStripeCustomerDisputes: CHECKOUT_AND_FLOW,
    aaixStripeCustomerDeclines: CHECKOUT_AND_FLOW,
    aaixStripeCustomerPayments: CHECKOUT_AND_FLOW,
};

Component.extend('sw-condition-aaix-stripe-account', 'sw-condition-generic', () => import('./sw-condition-aaix-stripe-account'));

Shopware.Application.addServiceProviderDecorator('ruleConditionDataProviderService', (service) => {
    service.upsertGroup('aaixStripe', { id: 'aaixStripe', name: 'aaix-stripe.rule.group' });
    Object.entries(CONDITIONS).forEach(([type, scopes]) => {
        service.addCondition(type, {
            component: type === 'aaixStripeAccount' ? 'sw-condition-aaix-stripe-account' : 'sw-condition-generic',
            label: `aaix-stripe.rule.${type}`,
            scopes,
            group: 'aaixStripe',
        });
    });

    return service;
});
