Shopware.Service('privileges')
    .addPrivilegeMappingEntry({
        category: 'additional_permissions',
        parent: null,
        key: 'orders',
        roles: {
            aaix_stripe_refund: {
                privileges: ['aaix_stripe_refund:create'],
                dependencies: [],
            },
        },
    })
    .addPrivilegeMappingEntry({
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
