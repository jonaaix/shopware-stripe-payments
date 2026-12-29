import template from './aaix-stripe-dispatches.html.twig';
import '../../scss/table.scss';
import './aaix-stripe-dispatches.scss';
import { formatPeriod, namePeriod, splitMoment } from '../../../../util/booking-period';
import download from '../../../../util/download';

const STATUS_VARIANTS = {
    waiting: 'neutral',
    sending: 'neutral',
    sent: 'positive',
    empty: 'neutral',
    failed: 'critical',
};
const OVERDUE_AFTER_MS = 3600000;

export default {
    template,

    inject: ['aaixStripeApiService', 'acl'],

    mixins: [Shopware.Mixin.getByName('aaix-stripe-error'), Shopware.Mixin.getByName('aaix-stripe-accounts')],

    data() {
        return {
            accounts: [],
            dispatches: [],
            unresolved: [],
            next: null,
            hasMore: false,
            dispatchToSend: null,
            isLoading: true,
            isLoadingMore: false,
            loadErrorMessage: null,
            requestId: 0,
        };
    },

    computed: {
        canEdit() {
            return this.acl.can('aaix_stripe.editor');
        },

        accountId() {
            const { account } = this.$route.query;

            return this.accounts.some(({ id }) => id === account) ? account : (this.accounts[0]?.id ?? null);
        },

        isOverdue() {
            return this.next !== null && Date.parse(this.next.dueAt) < Date.now() - OVERDUE_AFTER_MS;
        },
    },

    watch: {
        accountId(accountId, previous) {
            if (previous) {
                this.loadDispatches();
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
            await this.loadDispatches();
        },

        async loadDispatches() {
            this.requestId += 1;
            const { requestId, accountId } = this;
            this.isLoading = accountId !== null;
            this.isLoadingMore = false;
            this.loadErrorMessage = null;
            Object.assign(this, { dispatches: [], unresolved: [], next: null, hasMore: false });
            if (!this.isLoading) {
                return;
            }
            try {
                const { dispatches, unresolved, next, hasMore } = await this.aaixStripeApiService.datevDispatches(accountId, 0);
                if (requestId === this.requestId) {
                    Object.assign(this, { dispatches, unresolved, next, hasMore });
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

        async loadMore() {
            const { requestId } = this;
            this.isLoadingMore = true;
            try {
                const { dispatches, hasMore } = await this.aaixStripeApiService.datevDispatches(this.accountId, this.dispatches.length);
                if (requestId === this.requestId) {
                    this.dispatches.push(...dispatches);
                    this.hasMore = hasMore;
                }
            } catch (error) {
                this.notifyError(error);
            }
            if (requestId === this.requestId) {
                this.isLoadingMore = false;
            }
        },

        selectAccount(account) {
            return this.$router.replace({ name: this.$route.name, query: { ...this.$route.query, account } });
        },

        openSettings() {
            return this.$router.push({ name: 'aaix.stripe.index.settings', query: { dispatch: this.accountId } });
        },

        async onSent() {
            this.dispatchToSend = null;
            await this.loadDispatches();
        },

        async downloadFiles({ id }) {
            try {
                const { files } = await this.aaixStripeApiService.datevDispatchFiles(id);
                files.forEach(({ name, content }) => download(name, Uint8Array.from(atob(content), (character) => character.charCodeAt(0)), 'text/csv'));
            } catch (error) {
                this.notifyError(error);
            }
        },

        status({ status, sentBy, nextAttemptAt, attempts }) {
            const name = { sent: sentBy ? 'resent' : 'sent', waiting: attempts > 0 ? 'retry' : 'waiting' }[status] ?? status;

            return {
                variant: name === 'retry' ? 'attention' : STATUS_VARIANTS[status],
                label: this.$t(`aaix-stripe.dispatch.status.${name}`, name === 'retry' ? this.moment(nextAttemptAt) : {}),
            };
        },

        isFinished({ status }) {
            return ['sent', 'failed'].includes(status);
        },

        failureText({ failure }) {
            return failure === null ? '' : (this.errorText(failure.code, failure.values) ?? this.$t('aaix-stripe.error.unknown'));
        },

        startedAt({ startedAt }) {
            const { day, time } = splitMoment(startedAt);

            return `${day}, ${time}`;
        },

        moment: splitMoment,
        periodDays: formatPeriod,
        periodName: namePeriod,
    },
};
