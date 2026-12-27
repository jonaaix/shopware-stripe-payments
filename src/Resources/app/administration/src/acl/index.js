Shopware.Service('privileges').addPrivilegeMappingEntry({
    category: 'permissions',
    parent: 'settings',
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
