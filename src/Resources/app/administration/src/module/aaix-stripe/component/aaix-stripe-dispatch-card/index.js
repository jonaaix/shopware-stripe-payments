import template from './aaix-stripe-dispatch-card.html.twig';
import './aaix-stripe-dispatch-card.scss';
import { addDays, bookingClock, formatDay, formatPeriod, namePeriod } from '../../../../util/booking-period';

const NEW_SCHEDULE = {
    isActive: false,
    recipients: [],
    interval: 'monthly',
    delayDays: 5,
    sendTime: '08:00',
    nextDay: null,
};
const MINUTES_BETWEEN_TIMES = 30;

export default {
    template,

    inject: ['aaixStripeApiService', 'acl'],

    mixins: [Shopware.Mixin.getByName('aaix-stripe-error'), Shopware.Mixin.getByName('aaix-stripe-accounts')],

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
        const { dispatch } = this.$route.query;

        return {
            accountId: this.accounts.some(({ id }) => id === dispatch) ? dispatch : this.accounts[0].id,
            form: { ...NEW_SCHEDULE },
            saved: null,
            periods: {},
            hasDatevProfile: false,
            hasDispatches: false,
            mailTemplateId: null,
            invalidField: null,
            isLoading: true,
            isSaving: false,
            isTesting: false,
            loadErrorMessage: null,
        };
    },

    computed: {
        isComplete() {
            return this.form.recipients.length > 0 && this.form.delayDays > 0 && this.selectedPeriod !== undefined;
        },

        intervalOptions() {
            return Object.keys(this.periods).map((interval) => ({ value: interval, label: this.$t(`aaix-stripe.dispatch.interval.${interval}`) }));
        },

        timeOptions() {
            const times = Array.from({ length: 1440 / MINUTES_BETWEEN_TIMES }, (_, index) => {
                const minutes = index * MINUTES_BETWEEN_TIMES;

                return [Math.floor(minutes / 60), minutes % 60].map((part) => String(part).padStart(2, '0')).join(':');
            });

            return [...new Set([...times, this.form.sendTime])].sort().map((time) => ({ value: time, label: time }));
        },

        selectablePeriods() {
            return this.periods[this.form.interval] ?? [];
        },

        periodOptions() {
            return this.selectablePeriods.map((period) => ({ value: period.firstDay, label: namePeriod(period) }));
        },

        selectedPeriod() {
            return this.selectablePeriods.find(({ firstDay }) => firstDay === this.form.nextDay);
        },

        preview() {
            if (!this.isComplete) {
                return null;
            }
            const now = bookingClock();
            const due = this.selectablePeriods.filter((period) => period.firstDay >= this.form.nextDay && `${this.dueDay(period)} ${this.form.sendTime}` <= now);
            if (due.length > 0) {
                return {
                    variant: 'attention',
                    title: this.$t('aaix-stripe.dispatch.dueTitle', { count: due.length }, due.length),
                    text: this.$t('aaix-stripe.dispatch.dueText', { period: formatPeriod({ ...due[0], lastDay: due.at(-1).lastDay }) }, due.length),
                };
            }

            return {
                variant: 'info',
                title: this.$t('aaix-stripe.dispatch.nextTitle', { day: formatDay(this.dueDay(this.selectedPeriod)), time: this.form.sendTime }),
                text: this.$t('aaix-stripe.dispatch.nextText', { period: formatPeriod(this.selectedPeriod) }),
            };
        },
    },

    watch: {
        accountId() {
            this.load();
        },

        'form.interval'() {
            if (this.selectedPeriod === undefined) {
                this.form.nextDay = this.defaultDay();
            }
        },
    },

    created() {
        this.load();
    },

    mounted() {
        if (this.$route.query.dispatch) {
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
                const { schedule, periods, hasDatevProfile, hasDispatches, mailTemplateId } = await this.aaixStripeApiService.datevSchedule(accountId);
                if (accountId === this.accountId) {
                    Object.assign(this, { saved: schedule, periods, hasDatevProfile, hasDispatches, mailTemplateId });
                    this.form = { ...NEW_SCHEDULE, ...schedule };
                    this.form.nextDay = this.selectedPeriod?.firstDay ?? this.defaultDay();
                }
            } catch (error) {
                this.loadErrorMessage = this.errorMessage(error);
            }
            this.isLoading = accountId !== this.accountId;
        },

        defaultDay() {
            const today = bookingClock().slice(0, 10);
            const current = this.selectablePeriods.find(({ lastDay }) => lastDay >= today);

            return (this.hasDispatches ? this.selectablePeriods[0] : current)?.firstDay ?? null;
        },

        dueDay({ lastDay }) {
            return addDays(lastDay, this.form.delayDays);
        },

        async toggle(isActive) {
            this.form.isActive = isActive;
            // Switching off counts at once, otherwise the tax advisor would keep getting e-mails until somebody saves.
            if (!isActive && this.saved?.isActive) {
                await this.store({ ...this.saved, isActive: false }, 'aaix-stripe.dispatch.switchedOff');
            }
        },

        save() {
            return this.store(this.form, 'aaix-stripe.dispatch.saved');
        },

        async store(schedule, message) {
            this.isSaving = true;
            this.invalidField = null;
            try {
                await this.aaixStripeApiService.saveDatevSchedule(this.accountId, schedule);
                this.saved = { ...schedule };
                this.createNotificationSuccess({ message: this.$t(message) });
            } catch (error) {
                this.form.isActive = schedule.isActive || this.saved?.isActive === true;
                this.invalidField = error.response?.data?.errors?.[0]?.meta?.parameters?.field ?? null;
                if (!this.invalidField) {
                    this.notifyError(error);
                }
            }
            this.isSaving = false;
        },

        async sendTest() {
            this.isTesting = true;
            try {
                const { recipient } = await this.aaixStripeApiService.sendDatevTest(this.accountId, this.form.interval);
                this.createNotificationSuccess({ message: this.$t('aaix-stripe.dispatch.testSent', { recipient }) });
            } catch (error) {
                this.notifyError(error);
            }
            this.isTesting = false;
        },

        fieldError(name) {
            const message = name === 'recipients' ? 'aaix-stripe.dispatch.invalidRecipient' : 'aaix-stripe.datev.invalid';

            return this.invalidField === name ? { detail: this.$t(message) } : null;
        },
    },
};
