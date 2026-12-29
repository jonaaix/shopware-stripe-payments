import template from './aaix-stripe-datev-card.html.twig';
import './aaix-stripe-datev-card.scss';

const NEW_PROFILE = {
    consultantNumber: '',
    clientNumber: '',
    fiscalYearStartMonth: 1,
    accountNumberLength: 4,
    chartOfAccounts: '',
    openItemNumber: 'invoice',
    customerAccountSource: 'collective',
    customerAccount: '',
    balanceAccount: '',
    feeAccount: '',
    payoutAccount: '',
    otherAccount: '',
};

export default {
    template,

    inject: ['aaixStripeApiService'],

    mixins: [Shopware.Mixin.getByName('aaix-stripe-error'), Shopware.Mixin.getByName('aaix-stripe-accounts')],

    emits: ['saved'],

    props: {
        accounts: {
            type: Array,
            required: true,
        },
        canEdit: {
            type: Boolean,
            required: true,
        },
    },

    data() {
        const { datev } = this.$route.query;

        return {
            accountId: this.accounts.some(({ id }) => id === datev) ? datev : this.accounts[0].id,
            profile: { ...NEW_PROFILE },
            invalidField: null,
            isLoading: true,
            isSaving: false,
            loadErrorMessage: null,
        };
    },

    computed: {
        isComplete() {
            return Object.entries(this.profile).every(([name, value]) => name === 'chartOfAccounts' || String(value ?? '').trim() !== '');
        },

        monthOptions() {
            const format = new Intl.DateTimeFormat(Shopware.Store.get('session').currentLocale, { month: 'long', timeZone: 'UTC' });

            return Array.from({ length: 12 }, (_, month) => ({ value: month + 1, label: format.format(Date.UTC(2026, month, 1)) }));
        },

        lengthOptions() {
            return [4, 5, 6, 7, 8].map((length) => ({ value: length, label: String(length) }));
        },

        chartOptions() {
            return ['03', '04'].map((chart) => ({ value: chart, label: `SKR ${chart}` }));
        },
    },

    watch: {
        accountId() {
            this.load();
        },
    },

    created() {
        this.load();
    },

    mounted() {
        if (this.$route.query.datev) {
            this.$el.scrollIntoView({ block: 'center' });
        }
    },

    methods: {
        async load() {
            const { accountId } = this;
            this.isLoading = true;
            this.loadErrorMessage = null;
            this.invalidField = null;
            try {
                const { profile } = await this.aaixStripeApiService.datevProfile(accountId);
                if (accountId === this.accountId) {
                    this.profile = { ...NEW_PROFILE, ...profile };
                }
            } catch (error) {
                this.loadErrorMessage = this.errorMessage(error);
            }
            this.isLoading = accountId !== this.accountId;
        },

        async save() {
            this.isSaving = true;
            this.invalidField = null;
            try {
                await this.aaixStripeApiService.saveDatevProfile(this.accountId, { ...this.profile, chartOfAccounts: this.profile.chartOfAccounts ?? '' });
                this.createNotificationSuccess({ message: this.$t('aaix-stripe.datev.saved') });
                this.$emit('saved');
            } catch (error) {
                this.invalidField = error.response?.data?.errors?.[0]?.meta?.parameters?.field ?? null;
                if (!this.invalidField) {
                    this.notifyError(error);
                }
            }
            this.isSaving = false;
        },

        fieldError(name) {
            return this.invalidField === name ? { detail: this.$t('aaix-stripe.datev.invalid') } : null;
        },

        options(name, values) {
            return values.map((value) => ({ value, label: this.$t(`aaix-stripe.datev.${name}.${value}`) }));
        },
    },
};
