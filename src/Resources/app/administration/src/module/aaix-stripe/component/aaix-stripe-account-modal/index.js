import template from './aaix-stripe-account-modal.html.twig';

export default {
    template,

    inject: ['aaixStripeApiService'],

    mixins: [Shopware.Mixin.getByName('aaix-stripe-error')],

    props: {
        account: {
            type: Object,
            required: false,
            default: null,
        },
    },

    emits: ['close', 'saved'],

    data() {
        return {
            name: this.account?.name ?? '',
            publishableKey: this.account?.publishableKey ?? '',
            secretKey: '',
            error: null,
            isSaving: false,
        };
    },

    computed: {
        canSave() {
            return this.name.trim() !== '' && (this.account !== null || (this.publishableKey !== '' && this.secretKey !== ''));
        },
    },

    methods: {
        async save() {
            this.isSaving = true;
            this.error = null;
            const { name, publishableKey, secretKey } = this;
            try {
                await (this.account
                    ? this.aaixStripeApiService.updateAccount(this.account.id, { name, publishableKey, secretKey })
                    : this.aaixStripeApiService.connectAccount({ name, publishableKey, secretKey }));
                this.$emit('saved');
            } catch (error) {
                this.error = this.errorMessage(error);
            } finally {
                this.isSaving = false;
            }
        },
    },
};
