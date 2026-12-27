import template from './aaix-stripe-transactions.html.twig';
import './aaix-stripe-transactions.scss';

const BADGE_VARIANTS = {
    payment: 'positive',
    refund: 'attention',
    reversal: 'critical',
    payout: 'neutral',
    fee: 'neutral',
    other: 'neutral',
};
const DEFAULT_DAYS = 30;
const DAY_IN_MS = 86400000;

export default {
    template,

    inject: ['aaixStripeApiService', 'acl'],

    mixins: [Shopware.Mixin.getByName('aaix-stripe-error')],

    data() {
        return {
            accounts: [],
            transactions: [],
            nextCursor: null,
            isLoading: true,
            isLoadingMore: false,
            loadErrorMessage: null,
            requestId: 0,
        };
    },

    computed: {
        timeZone() {
            return Shopware.Store.get('session').currentUser?.timeZone ?? 'UTC';
        },

        defaultFilters() {
            return {
                account: this.accounts[0]?.id ?? null,
                from: this.day(Date.now() - (DEFAULT_DAYS - 1) * DAY_IN_MS),
                to: this.day(Date.now()),
                kind: null,
            };
        },

        filters() {
            const { account, from, to, kind } = this.$route.query;

            return {
                account: this.accounts.some(({ id }) => id === account) ? account : this.defaultFilters.account,
                from: from ?? this.defaultFilters.from,
                to: to ?? this.defaultFilters.to,
                kind: kind in BADGE_VARIANTS ? kind : null,
            };
        },

        isFiltered() {
            return ['from', 'to', 'kind'].some((name) => this.filters[name] !== this.defaultFilters[name]);
        },

        accountOptions() {
            return this.accounts.map(({ id, name, livemode }) => ({
                value: id,
                label: livemode ? name : `${name} (${this.$t('aaix-stripe.account.test')})`,
            }));
        },

        kindOptions() {
            return Object.keys(BADGE_VARIANTS).map((kind) => ({ value: kind, label: this.$t(`aaix-stripe.transaction.kind.${kind}`) }));
        },
    },

    watch: {
        filters(filters, previous) {
            if (previous.account && Object.keys(filters).some((name) => filters[name] !== previous[name])) {
                this.loadTransactions();
            }
        },
    },

    created() {
        this.load();
    },

    methods: {
        async load() {
            this.isLoading = true;
            this.loadErrorMessage = null;
            try {
                this.accounts = (await this.aaixStripeApiService.settings()).accounts;
            } catch (error) {
                this.loadErrorMessage = this.errorMessage(error);
                this.isLoading = false;

                return;
            }
            await this.loadTransactions();
        },

        async loadTransactions() {
            this.requestId += 1;
            const requestId = this.requestId;
            this.transactions = [];
            this.nextCursor = null;
            this.loadErrorMessage = null;
            this.isLoadingMore = false;
            if (!this.filters.account) {
                this.isLoading = false;

                return;
            }
            this.isLoading = true;
            try {
                await this.append(requestId);
            } catch (error) {
                if (requestId === this.requestId) {
                    this.loadErrorMessage = this.errorMessage(error);
                }
            }
            if (requestId === this.requestId) {
                this.isLoading = false;
            }
        },

        async loadMore() {
            const { requestId } = this;
            this.isLoadingMore = true;
            try {
                await this.append(requestId);
            } catch (error) {
                this.notifyError(error);
            }
            if (requestId === this.requestId) {
                this.isLoadingMore = false;
            }
        },

        async append(requestId) {
            const { account, ...filters } = this.filters;
            let found = [];
            let after = this.nextCursor;
            do {
                const page = await this.aaixStripeApiService.transactions(account, { ...filters, after, timezone: this.timeZone });
                if (requestId !== this.requestId) {
                    return;
                }
                found = page.transactions;
                after = page.nextCursor;
            } while (!found.length && after);
            this.transactions = [...this.transactions, ...found];
            this.nextCursor = after;
        },

        applyFilter(changes) {
            const filters = { ...this.filters, ...changes };
            const query = Object.fromEntries(Object.entries(filters).filter(([name, value]) => value && value !== this.defaultFilters[name]));

            return this.$router.replace({ name: this.$route.name, query });
        },

        applyDay(name, value) {
            const day = value?.slice(0, 10);
            if (!day || day === this.filters[name]) {
                return undefined;
            }
            const period = { from: this.filters.from, to: this.filters.to, [name]: day };

            return this.applyFilter(period.from <= period.to ? period : { from: day, to: day });
        },

        resetFilters() {
            return this.applyFilter({ ...this.defaultFilters, account: this.filters.account });
        },

        day(time) {
            return new Intl.DateTimeFormat('sv-SE', { timeZone: this.timeZone }).format(time);
        },

        moment(value) {
            return Shopware.Filter.getByName('date')(value, { day: '2-digit', month: '2-digit' });
        },

        money(amount, currency) {
            return Shopware.Filter.getByName('currency')(amount, currency, 2);
        },

        badgeVariant({ kind }) {
            return BADGE_VARIANTS[kind];
        },
    },
};
