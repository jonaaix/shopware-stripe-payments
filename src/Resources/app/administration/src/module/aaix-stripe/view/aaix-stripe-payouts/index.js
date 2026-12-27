import template from './aaix-stripe-payouts.html.twig';
import '../../scss/table.scss';
import './aaix-stripe-payouts.scss';
import csv from '../../../../util/csv';
import download from '../../../../util/download';

const STATE_VARIANTS = {
    complete: 'positive',
    missingOrder: 'attention',
    manual: 'neutral',
    reconciling: 'neutral',
    withoutPayout: 'neutral',
    failed: 'critical',
    unbalanced: 'critical',
};
const LISTED_MONTHS = 36;
const DATEV_CURRENCY = 'EUR';
const COLUMN_COUNT = 7;

export default {
    template,

    inject: ['aaixStripeApiService', 'acl'],

    mixins: [Shopware.Mixin.getByName('aaix-stripe-error'), Shopware.Mixin.getByName('aaix-stripe-accounts')],

    data() {
        return {
            accounts: [],
            report: null,
            isLoading: true,
            isExporting: false,
            loadErrorMessage: null,
            requestId: 0,
            columnCount: COLUMN_COUNT,
        };
    },

    computed: {
        currentMonth() {
            return new Intl.DateTimeFormat('sv-SE', { timeZone: 'Europe/Berlin' }).format(Date.now()).slice(0, 7);
        },

        filters() {
            const { account, month } = this.$route.query;

            return {
                account: this.accounts.some(({ id }) => id === account) ? account : (this.accounts[0]?.id ?? null),
                month: this.months.includes(month) ? month : this.currentMonth,
            };
        },

        months() {
            const [year, month] = this.currentMonth.split('-').map(Number);

            return Array.from({ length: LISTED_MONTHS }, (_, index) => new Date(Date.UTC(year, month - 1 - index, 1)).toISOString().slice(0, 7));
        },

        monthOptions() {
            return this.months.map((month) => ({ value: month, label: this.monthName(month) }));
        },

        rows() {
            const { payouts, withoutPayout } = this.report;
            const currencies = [...new Set(withoutPayout.map(({ currency }) => currency))];

            return [
                ...currencies.map((currency) => {
                    const transactions = withoutPayout.filter((transaction) => transaction.currency === currency);
                    const net = this.sum(transactions, 'net');
                    const gross = this.sum(transactions.filter(({ kind }) => kind !== 'fee'), 'amount');

                    return { id: `without-payout-${currency}`, state: 'withoutPayout', currency, transactions, gross, net, fee: gross - net };
                }),
                ...payouts,
            ];
        },

        totals() {
            return ['gross', 'fee', 'paidOut', 'withoutPayout'].map((name) => ({
                name,
                values: this.report.totals.length ? this.report.totals.map((total) => this.money(total[name], total.currency)) : ['–'],
            }));
        },

        unbalanced() {
            return this.report.payouts.filter(({ state }) => state === 'unbalanced');
        },

        skippedCurrencies() {
            return this.report.totals.map(({ currency }) => currency).filter((currency) => currency !== DATEV_CURRENCY);
        },
    },

    watch: {
        filters(filters, previous) {
            if (previous.account && (filters.account !== previous.account || filters.month !== previous.month)) {
                this.loadReport();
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
            await this.loadReport();
        },

        async loadReport() {
            this.requestId += 1;
            const { requestId, filters } = this;
            this.report = null;
            this.loadErrorMessage = null;
            this.isLoading = filters.account !== null;
            if (!this.isLoading) {
                return;
            }
            try {
                const report = await this.aaixStripeApiService.payouts(filters.account, filters.month);
                if (requestId === this.requestId) {
                    this.report = report;
                }
            } catch (error) {
                if (requestId === this.requestId) {
                    this.loadErrorMessage = this.errorMessage(error);
                }
            }
            if (requestId === this.requestId) {
                this.isLoading = false;
            }
        },

        applyQuery(changes) {
            const query = Object.fromEntries(Object.entries({ ...this.$route.query, ...changes }).filter(([, value]) => value));

            return this.$router.replace({ name: this.$route.name, query });
        },

        applyFilter(changes) {
            return this.applyQuery({ ...changes, payout: null });
        },

        moveMonth(step) {
            return this.applyFilter({ month: this.months[this.months.indexOf(this.filters.month) + step] });
        },

        canMoveMonth(step) {
            return this.months[this.months.indexOf(this.filters.month) + step] !== undefined;
        },

        isOpen({ id, transactions }) {
            return transactions.length > 0 && this.$route.query.payout === id;
        },

        toggle(row) {
            return row.transactions.length ? this.applyQuery({ payout: this.isOpen(row) ? null : row.id }) : undefined;
        },

        async exportDatev() {
            const { account, month } = this.filters;
            if (!this.report.hasDatevProfile) {
                this.createNotificationInfo({ message: this.$t('aaix-stripe.datev.setUpFirst') });

                return this.$router.push({ name: 'aaix.stripe.index.settings', query: { datev: account } });
            }
            this.isExporting = true;
            try {
                const { fileName, content } = await this.aaixStripeApiService.datevFile(account, month);
                download(fileName, Uint8Array.from(atob(content), (character) => character.charCodeAt(0)), 'text/csv');
            } catch (error) {
                this.notifyError(error);
            }
            this.isExporting = false;

            return undefined;
        },

        exportOverview() {
            const text = (key) => this.$t(`aaix-stripe.${key}`);
            const header = ['payout.arrivesOn', 'payout.reference', 'transaction.date', 'transaction.kindLabel', 'payout.orderNumber', 'payout.invoiceNumber',
                'transaction.method', 'payout.gross', 'payout.fee', 'payout.net', 'payout.currency', 'payment.reference'].map(text);
            const rows = this.rows.flatMap((row) => {
                const payout = [row.arrivesOn ? this.day(row.arrivesOn) : text('payout.state.withoutPayout'), row.arrivesOn ? row.id : ''];

                return [
                    ...row.transactions.map((transaction) => [...payout, this.day(transaction.bookedOn), text(`transaction.kind.${transaction.kind}`),
                        transaction.orderNumber, transaction.invoiceNumbers.join(', '), transaction.methodName, transaction.amount, transaction.fee,
                        transaction.net, transaction.currency, transaction.paymentRef]),
                    [...payout, '', text('payout.sum'), '', '', '', row.gross, row.fee, row.net, row.currency, ''],
                ];
            });
            download(`Stripe_${this.filters.month}.csv`, csv([header, ...rows], Shopware.Store.get('session').currentLocale), 'text/csv;charset=utf-8');
        },

        sum(transactions, field) {
            return Math.round(transactions.reduce((sum, transaction) => sum + transaction[field], 0) * 1000) / 1000;
        },

        stateLabel({ state, withoutOrder }) {
            return this.$t(`aaix-stripe.payout.state.${state}`, { count: withoutOrder }, withoutOrder ?? 1);
        },

        stateVariant({ state }) {
            return STATE_VARIANTS[state];
        },

        day(value) {
            return this.format(value, { day: '2-digit', month: '2-digit', year: 'numeric' });
        },

        monthName(value) {
            return this.format(`${value.slice(0, 7)}-01`, { month: 'long', year: 'numeric' });
        },

        format(day, options) {
            return new Intl.DateTimeFormat(Shopware.Store.get('session').currentLocale, { ...options, timeZone: 'UTC' }).format(new Date(day));
        },
    },
};
