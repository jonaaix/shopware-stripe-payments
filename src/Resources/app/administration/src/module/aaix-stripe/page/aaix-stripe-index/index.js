import template from './aaix-stripe-index.html.twig';
import './aaix-stripe-index.scss';

export default {
    template,

    metaInfo() {
        return { title: this.$createTitle() };
    },

    computed: {
        tabs() {
            return ['transactions', 'payouts', 'dispatches', 'settings'].map((view) => {
                const name = `aaix.stripe.index.${view}`;

                return { name, label: this.$t(`aaix-stripe.tab.${view}`), onClick: () => this.$router.push({ name }) };
            });
        },
    },
};
