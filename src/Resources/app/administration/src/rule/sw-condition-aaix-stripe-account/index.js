const { getBind } = Shopware.Mixin.getByName('generic-condition').methods;

export default {
    inject: ['aaixStripeApiService'],

    data() {
        return { accounts: [] };
    },

    created() {
        this.loadAccounts();
    },

    methods: {
        async loadAccounts() {
            this.accounts = await this.aaixStripeApiService.accountNames().catch(() => []);
        },

        getBind(field) {
            const bind = getBind.call(this, field);
            bind.config.options = this.accounts.map(({ id, name }) => ({ value: id, label: name }));

            return bind;
        },
    },
};
