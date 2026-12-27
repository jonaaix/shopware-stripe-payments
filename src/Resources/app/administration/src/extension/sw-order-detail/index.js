const { EventBus } = Shopware.Utils;

Shopware.Component.override('sw-order-detail', {
    created() {
        EventBus.on('aaix-stripe-payment-changed', this.showNewPaymentState);
    },

    beforeUnmount() {
        EventBus.off('aaix-stripe-payment-changed', this.showNewPaymentState);
    },

    methods: {
        showNewPaymentState() {
            if (this.isOrderEditing) {
                return;
            }
            this.beforeDestroyComponent();
            this.createdComponent();
        },
    },
});
