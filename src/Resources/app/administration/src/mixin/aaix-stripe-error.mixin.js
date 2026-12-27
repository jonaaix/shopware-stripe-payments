export default Shopware.Mixin.register('aaix-stripe-error', {
    mixins: [Shopware.Mixin.getByName('notification')],

    methods: {
        errorMessage(error) {
            const { code, detail, meta } = error.response?.data?.errors?.[0] ?? {};
            const key = `aaix-stripe.error.${code}`;

            return code && this.$te(key) ? this.$t(key, meta?.parameters ?? {}) : detail ?? this.$t('aaix-stripe.error.unknown');
        },

        notifyError(error) {
            this.createNotificationError({ message: this.errorMessage(error) });
        },
    },
});
