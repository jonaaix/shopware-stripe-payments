export default Shopware.Mixin.register('aaix-stripe-error', {
    mixins: [Shopware.Mixin.getByName('notification')],

    methods: {
        errorMessage(error) {
            const { code, detail, meta } = error.response?.data?.errors?.[0] ?? {};

            return this.errorText(code, meta?.parameters) ?? detail ?? this.$t('aaix-stripe.error.unknown');
        },

        errorText(code, values) {
            const key = `aaix-stripe.error.${code}`;

            return code && this.$te(key) ? this.$t(key, values ?? {}) : null;
        },

        notifyError(error) {
            this.createNotificationError({ message: this.errorMessage(error) });
        },
    },
});
