Shopware.Service('privileges').addPrivilegeMappingEntry({
    category: 'permissions',
    parent: 'orders',
    key: 'aaix_stripe',
    roles: {
        viewer: {
            privileges: ['sales_channel:read'],
            dependencies: [],
        },
        editor: {
            privileges: [],
            dependencies: ['aaix_stripe.viewer'],
        },
    },
});
