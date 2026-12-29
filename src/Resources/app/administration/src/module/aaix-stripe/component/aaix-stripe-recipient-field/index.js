import template from './aaix-stripe-recipient-field.html.twig';

export default {
    template,

    emits: ['update:value'],

    props: {
        value: {
            type: Array,
            required: true,
        },
        error: {
            type: Object,
            default: null,
        },
        disabled: {
            type: Boolean,
            default: false,
        },
    },

    methods: {
        update(recipients) {
            const addresses = recipients.flatMap((recipient) => recipient.split(/[\s,;]+/)).filter(Boolean);
            this.$emit('update:value', [...new Set(addresses)]);
        },

        commit({ target }) {
            if (!target.value?.trim()) {
                return;
            }
            this.update([...this.value, target.value]);
            Object.assign(target, { value: '' }).dispatchEvent(new Event('input'));
        },
    },
};
