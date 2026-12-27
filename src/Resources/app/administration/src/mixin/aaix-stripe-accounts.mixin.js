export default Shopware.Mixin.register('aaix-stripe-accounts', {
    computed: {
        accountOptions() {
            return this.accounts.map(({ id, name, livemode }) => ({
                value: id,
                label: livemode ? name : `${name} (${this.$t('aaix-stripe.account.test')})`,
            }));
        },
    },

    methods: {
        money(amount, currency) {
            return Shopware.Filter.getByName('currency')(amount, currency, 2);
        },
    },
});
