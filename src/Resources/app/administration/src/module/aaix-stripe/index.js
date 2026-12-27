import '../../mixin/aaix-stripe-error.mixin';

Shopware.Component.register('aaix-stripe-settings', () => import('./page/aaix-stripe-settings'));
Shopware.Component.register('aaix-stripe-account-modal', () => import('./component/aaix-stripe-account-modal'));
Shopware.Component.register('aaix-stripe-order-payment', () => import('./component/aaix-stripe-order-payment'));

Shopware.Module.register('aaix-stripe', {
    type: 'plugin',
    name: 'aaix-stripe',
    title: 'aaix-stripe.title',
    description: 'aaix-stripe.description',
    color: '#635bff',
    icon: 'regular-credit-card',

    routes: {
        settings: {
            component: 'aaix-stripe-settings',
            path: 'settings',
            meta: { parentPath: 'sw.settings.index.plugins', privilege: 'aaix_stripe.viewer' },
        },
    },

    settingsItem: {
        group: 'plugins',
        to: 'aaix.stripe.settings',
        icon: 'regular-credit-card',
        privilege: 'aaix_stripe.viewer',
    },
});
