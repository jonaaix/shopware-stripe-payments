import template from './aaix-stripe-order-payment.html.twig';
import './aaix-stripe-order-payment.scss';

const BADGE_VARIANTS = {
    paid: 'positive',
    authorized: 'info',
    processing: 'info',
    pending: 'attention',
    partiallyRefunded: 'attention',
    refunded: 'neutral',
    canceled: 'neutral',
    failed: 'critical',
    disputed: 'critical',
};

export default {
    template,

    inject: ['aaixStripeApiService', 'acl'],

    mixins: [Shopware.Mixin.getByName('aaix-stripe-error')],

    props: {
        orderId: {
            type: String,
            required: true,
        },
    },

    data() {
        return {
            payments: [],
            isSyncing: false,
        };
    },

    computed: {
        latest() {
            return this.payments[0] ?? null;
        },
    },

    watch: {
        orderId: {
            immediate: true,
            handler: 'load',
        },
    },

    methods: {
        async load() {
            this.payments = (await this.aaixStripeApiService.orderPayments(this.orderId).catch(() => ({ payments: [] }))).payments;
        },

        async sync() {
            this.isSyncing = true;
            try {
                await this.aaixStripeApiService.syncPayment(this.latest.id);
            } catch (error) {
                this.notifyError(error);
            }
            await this.load();
            this.isSyncing = false;
        },

        badgeVariant({ state }) {
            return BADGE_VARIANTS[state];
        },

        money(amount, currency) {
            return amount === null ? '–' : Shopware.Filter.getByName('currency')(amount, currency, 2);
        },

        riskLabel({ riskLevel }) {
            const key = `aaix-stripe.payment.risk.${riskLevel}`;

            return this.$te(key) ? this.$t(key) : '–';
        },

        failureLabel({ failureReason }) {
            return failureReason.replaceAll('_', ' ');
        },

        facts(payment) {
            return [
                { key: 'fee', value: this.money(payment.fee, payment.settlementCurrency) },
                { key: 'net', value: this.money(payment.net, payment.settlementCurrency) },
                { key: 'refunded', value: this.money(payment.amountRefunded, payment.currency) },
                { key: 'riskLevel', value: this.riskLabel(payment) },
                { key: 'account', value: payment.accountName },
                { key: 'reference', value: payment.intentRef ?? '–' },
            ];
        },
    },
};
