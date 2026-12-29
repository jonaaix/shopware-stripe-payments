import '../../mixin/aaix-stripe-error.mixin';
import '../../mixin/aaix-stripe-accounts.mixin';

Shopware.Component.register('aaix-stripe-index', () => import('./page/aaix-stripe-index'));
Shopware.Component.register('aaix-stripe-transactions', () => import('./view/aaix-stripe-transactions'));
Shopware.Component.register('aaix-stripe-payouts', () => import('./view/aaix-stripe-payouts'));
Shopware.Component.register('aaix-stripe-dispatches', () => import('./view/aaix-stripe-dispatches'));
Shopware.Component.register('aaix-stripe-settings', () => import('./view/aaix-stripe-settings'));
Shopware.Component.register('aaix-stripe-account-modal', () => import('./component/aaix-stripe-account-modal'));
Shopware.Component.register('aaix-stripe-datev-card', () => import('./component/aaix-stripe-datev-card'));
Shopware.Component.register('aaix-stripe-dispatch-card', () => import('./component/aaix-stripe-dispatch-card'));
Shopware.Component.register('aaix-stripe-dispatch-modal', () => import('./component/aaix-stripe-dispatch-modal'));
Shopware.Component.register('aaix-stripe-recipient-field', () => import('./component/aaix-stripe-recipient-field'));
Shopware.Component.register('aaix-stripe-refund-modal', () => import('./component/aaix-stripe-refund-modal'));
Shopware.Component.register('aaix-stripe-order-payment', () => import('./component/aaix-stripe-order-payment'));

const meta = { privilege: 'aaix_stripe.viewer' };

Shopware.Module.register('aaix-stripe', {
    type: 'plugin',
    name: 'aaix-stripe',
    title: 'aaix-stripe.title',
    description: 'aaix-stripe.description',
    color: '#635bff',
    icon: 'regular-credit-card',

    routes: {
        index: {
            component: 'aaix-stripe-index',
            path: 'index',
            meta,
            redirect: { name: 'aaix.stripe.index.transactions' },
            children: {
                transactions: { component: 'aaix-stripe-transactions', path: 'transactions', meta },
                payouts: { component: 'aaix-stripe-payouts', path: 'payouts', meta },
                dispatches: { component: 'aaix-stripe-dispatches', path: 'dispatches', meta },
                settings: { component: 'aaix-stripe-settings', path: 'settings', meta },
            },
        },
    },

    navigation: [
        {
            id: 'aaix-stripe',
            path: 'aaix.stripe.index',
            label: 'aaix-stripe.title',
            parent: 'sw-order',
            position: 100,
            privilege: 'aaix_stripe.viewer',
        },
    ],
});
