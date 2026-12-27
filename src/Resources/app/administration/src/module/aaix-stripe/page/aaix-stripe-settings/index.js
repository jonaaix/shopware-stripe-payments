import template from './aaix-stripe-settings.html.twig';
import './aaix-stripe-settings.scss';

const { Criteria } = Shopware.Data;
const PRODUCT_COMPARISON_TYPE_ID = 'ed535e5722134ac1aa6524f73e26881b';
const LISTED_NAMES = 3;

export default {
    template,

    inject: ['aaixStripeApiService', 'repositoryFactory', 'acl'],

    mixins: [Shopware.Mixin.getByName('aaix-stripe-error')],

    data() {
        return {
            isLoading: true,
            hasLoadError: false,
            accounts: [],
            assignments: {},
            methods: [],
            salesChannels: [],
            editedAccount: null,
            isAccountModalOpen: false,
            accountToDelete: null,
            busyKey: null,
        };
    },

    metaInfo() {
        return { title: this.$createTitle() };
    },

    computed: {
        canEdit() {
            return this.acl.can('aaix_stripe.editor');
        },

        accountOptions() {
            return this.accounts.map(({ id, name, livemode }) => ({
                value: id,
                label: livemode ? name : `${name} (${this.$t('aaix-stripe.account.test')})`,
            }));
        },

        availableTypes() {
            return new Set(this.accounts.flatMap(({ availableMethods }) => availableMethods));
        },

        methodRows() {
            return this.methods
                .map((method) => ({ ...method, isAvailable: this.availableTypes.has(method.type), scope: this.scopeOf(method) }))
                .sort((a, b) => b.isAvailable - a.isAvailable);
        },
    },

    created() {
        this.load();
    },

    methods: {
        async load() {
            this.isLoading = true;
            this.hasLoadError = false;
            try {
                await Promise.all([this.loadSettings(), this.loadSalesChannels()]);
            } catch {
                this.hasLoadError = true;
            } finally {
                this.isLoading = false;
            }
        },

        async loadSettings() {
            const { accounts, assignments, methods } = await this.aaixStripeApiService.settings();
            this.accounts = accounts;
            this.assignments = assignments;
            this.methods = methods;
        },

        async loadSalesChannels() {
            const criteria = new Criteria(1, 500);
            criteria.addFilter(Criteria.not('AND', [Criteria.equals('typeId', PRODUCT_COMPARISON_TYPE_ID)]));
            criteria.addSorting(Criteria.sort('name'));
            this.salesChannels = await this.repositoryFactory.create('sales_channel').search(criteria);
        },

        scopeOf({ currencies, countries }) {
            const regions = new Intl.DisplayNames([Shopware.Store.get('session').currentLocale], { type: 'region' });

            return [
                currencies.length ? this.shorten(currencies) : this.$t('aaix-stripe.method.allCurrencies'),
                ...(countries.length ? [this.shorten(countries.map((iso) => regions.of(iso)))] : []),
            ].join(' · ');
        },

        shorten(names) {
            const listed = names.slice(0, LISTED_NAMES).join(', ');

            return names.length > LISTED_NAMES
                ? this.$t('aaix-stripe.method.more', { names: listed, count: names.length - LISTED_NAMES })
                : listed;
        },

        openAccount(account = null) {
            this.editedAccount = account;
            this.isAccountModalOpen = true;
        },

        async onAccountSaved() {
            this.isAccountModalOpen = false;
            await this.loadSettings();
        },

        async run(key, action) {
            this.busyKey = key;
            try {
                await action();
            } catch (error) {
                this.notifyError(error);
            }
            await this.loadSettings().catch(this.notifyError);
            this.busyKey = null;
        },

        refreshAccount({ id }) {
            return this.run(id, () => this.aaixStripeApiService.refreshAccount(id));
        },

        async deleteAccount() {
            const { id } = this.accountToDelete;
            this.accountToDelete = null;
            await this.run(id, () => this.aaixStripeApiService.deleteAccount(id));
        },

        assign(salesChannelId, accountId) {
            return this.run(salesChannelId, () => this.aaixStripeApiService.assignSalesChannel(salesChannelId, accountId));
        },

        toggle({ type }, enabled) {
            return this.run(type, () => this.aaixStripeApiService.toggleMethod(type, enabled));
        },
    },
};
