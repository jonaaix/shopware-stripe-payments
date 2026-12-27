Shopware.Component.override('sw-order-details-state-card', {
    watch: {
        'entity.stateId'() {
            this.createdComponent();
        },
    },
});
