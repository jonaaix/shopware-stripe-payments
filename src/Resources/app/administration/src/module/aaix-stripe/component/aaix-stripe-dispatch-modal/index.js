import template from './aaix-stripe-dispatch-modal.html.twig';
import { namePeriod } from '../../../../util/booking-period';

export default {
    template,

    inject: ['aaixStripeApiService'],

    mixins: [Shopware.Mixin.getByName('aaix-stripe-error')],

    emits: ['close', 'sent'],

    props: {
        dispatch: {
            type: Object,
            required: true,
        },
    },

    data() {
        return {
            recipients: [...this.dispatch.recipients],
            recipientError: null,
            isSending: false,
        };
    },

    computed: {
        period() {
            return namePeriod(this.dispatch);
        },
    },

    methods: {
        async send() {
            this.isSending = true;
            this.recipientError = null;
            try {
                const { dispatch } = await this.aaixStripeApiService.sendDatevDispatch(this.dispatch.id, this.recipients);
                this.report(dispatch);
                this.$emit('sent');
            } catch (error) {
                if (error.response?.data?.errors?.[0]?.meta?.parameters?.field === 'recipients') {
                    this.recipientError = { detail: this.$t('aaix-stripe.dispatch.invalidRecipient') };
                } else {
                    this.notifyError(error);
                }
            }
            this.isSending = false;
        },

        report({ status, failure }) {
            if (status === 'failed') {
                this.createNotificationError({ message: this.errorText(failure.code, failure.values) ?? this.$t('aaix-stripe.error.unknown') });

                return;
            }
            const key = status === 'empty' ? 'aaix-stripe.dispatch.nothingSent' : 'aaix-stripe.dispatch.resent';
            this.createNotificationSuccess({ message: this.$t(key, { period: this.period }) });
        },
    },
};
