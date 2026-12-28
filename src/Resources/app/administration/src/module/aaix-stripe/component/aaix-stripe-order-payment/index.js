import template from './aaix-stripe-order-payment.html.twig';
import './aaix-stripe-order-payment.scss';

const HAS_BEEN_PAID = ['paid', 'partiallyRefunded', 'refunded', 'inquiry', 'disputed'];

const REFUND_BADGE_VARIANTS = {
    succeeded: 'positive',
    pending: 'info',
    requires_action: 'attention',
    failed: 'critical',
    canceled: 'critical',
};

const BADGE_VARIANTS = {
    paid: 'positive',
    authorized: 'info',
    processing: 'info',
    pending: 'attention',
    partiallyRefunded: 'attention',
    refunded: 'neutral',
    canceled: 'neutral',
    failed: 'critical',
    inquiry: 'attention',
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
            refunds: {},
            refundsError: null,
            refundingId: null,
            isLoadingRefunds: false,
            isSyncing: false,
        };
    },

    computed: {
        latest() {
            return this.payments[0] ?? null;
        },

        refundingPayment() {
            return this.payments.find(({ id }) => id === this.refundingId) ?? null;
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
            await this.loadRefunds();
        },

        async loadRefunds() {
            this.isLoadingRefunds = true;
            this.refundsError = null;
            try {
                const paid = this.payments.filter(({ state }) => HAS_BEEN_PAID.includes(state));
                const answers = await Promise.all(paid.map(({ id }) => this.aaixStripeApiService.paymentRefunds(id)));
                this.refunds = Object.fromEntries(paid.map(({ id }, index) => [id, answers[index].refunds]));
            } catch (error) {
                this.refundsError = this.errorMessage(error);
            }
            this.isLoadingRefunds = false;
        },

        async sync({ id, state }) {
            this.isSyncing = true;
            try {
                await this.aaixStripeApiService.syncPayment(id);
            } catch (error) {
                this.notifyError(error);
            }
            await this.load();
            this.isSyncing = false;
            if (this.payments.find((payment) => payment.id === id)?.state !== state) {
                Shopware.Utils.EventBus.emit('aaix-stripe-payment-changed');
            }
        },

        async finishRefund() {
            this.refundingId = null;
            await this.load();
            Shopware.Utils.EventBus.emit('aaix-stripe-payment-changed');
        },

        closeRefund(isOutcomeUnknown) {
            const payment = this.refundingPayment;
            this.refundingId = null;
            if (isOutcomeUnknown && this.acl.can('order.editor')) {
                this.sync(payment);
            }
        },

        refundBadgeVariant({ status }) {
            return REFUND_BADGE_VARIANTS[status];
        },

        refundNote({ reason, failureReason }) {
            const key = failureReason ? `aaix-stripe.refund.failure.${failureReason}` : `aaix-stripe.refund.reason.${reason}`;

            return this.$te(key) ? this.$t(key) : '';
        },

        dateTime(value) {
            return Shopware.Filter.getByName('date')(value, { year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit' });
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
