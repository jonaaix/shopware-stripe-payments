import template from './aaix-stripe-refund-modal.html.twig';
import './aaix-stripe-refund-modal.scss';

const REASONS = ['requested_by_customer', 'duplicate', 'fraudulent'];
const REFUNDED_TO_BANK_ACCOUNT = ['customer_balance', 'konbini', 'promptpay'];
const NOTHING_REFUNDED = 'AAIX_STRIPE__REFUND_NOT_CREATED';
const UNKNOWN_OUTCOME = 'AAIX_STRIPE__REFUND_UNKNOWN';

export default {
    template,

    inject: ['aaixStripeApiService'],

    mixins: [Shopware.Mixin.getByName('aaix-stripe-error'), Shopware.Mixin.getByName('aaix-stripe-accounts')],

    props: {
        payment: {
            type: Object,
            required: true,
        },
    },

    emits: ['close', 'refunded', 'outdated'],

    data() {
        return {
            amount: this.payment.refundable,
            reason: REASONS[0],
            requestRef: Shopware.Utils.createId(),
            error: null,
            isRefunding: false,
            isOutcomeUnknown: false,
        };
    },

    computed: {
        digits() {
            return new Intl.NumberFormat('en', { style: 'currency', currency: this.payment.currency }).resolvedOptions().maximumFractionDigits;
        },

        isTooMuch() {
            return this.amount > this.payment.refundable;
        },

        amountError() {
            return this.isTooMuch && !this.isOutcomeUnknown ? { detail: this.$t('aaix-stripe.refund.tooMuch') } : null;
        },

        canRefund() {
            return !this.isRefunding && (this.isOutcomeUnknown || (this.amount > 0 && !this.isTooMuch));
        },

        reasonOptions() {
            return REASONS.map((reason) => ({ value: reason, label: this.$t(`aaix-stripe.refund.reason.${reason}`) }));
        },

        hint() {
            if (this.reason === 'fraudulent') {
                return this.$t('aaix-stripe.refund.hint.fraudulent');
            }

            return REFUNDED_TO_BANK_ACCOUNT.includes(this.payment.methodType) ? this.$t('aaix-stripe.refund.hint.bankAccount') : null;
        },
    },

    watch: {
        'payment.refundable'(refundable) {
            this.amount = refundable;
        },
    },

    methods: {
        close() {
            if (!this.isRefunding) {
                this.$emit('close', this.isOutcomeUnknown);
            }
        },

        async refund() {
            this.isRefunding = true;
            this.error = null;
            try {
                await this.aaixStripeApiService.refundPayment(this.payment.id, {
                    amount: this.amount,
                    knownRefunded: this.payment.amountRefunded,
                    reason: this.reason,
                    requestRef: this.requestRef,
                });
                this.createNotificationSuccess({
                    message: this.$t('aaix-stripe.refund.done', { amount: this.money(this.amount, this.payment.currency) }),
                });
                this.$emit('refunded');
            } catch (error) {
                this.fail(error);
            } finally {
                this.isRefunding = false;
            }
        },

        fail(error) {
            const { status, data } = error.response ?? {};
            const isRefused = (status >= 400 && status < 500) || data?.errors?.[0]?.code === NOTHING_REFUNDED;
            this.isOutcomeUnknown = !isRefused;
            if (!isRefused) {
                this.error = this.$t(`aaix-stripe.error.${UNKNOWN_OUTCOME}`);

                return;
            }
            this.error = this.errorMessage(error);
            this.requestRef = Shopware.Utils.createId();
            this.$emit('outdated');
        },
    },
};
