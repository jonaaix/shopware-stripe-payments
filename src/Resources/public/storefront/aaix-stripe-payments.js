(() => {
    const STRIPE_JS = 'https://js.stripe.com/endive/stripe.js';
    const READY_TIMEOUT_MS = 20000;
    let stripeJs = null;

    function loadStripeJs() {
        stripeJs ??= new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = STRIPE_JS;
            script.onload = () => resolve(window.Stripe);
            script.onerror = () => {
                stripeJs = null;
                script.remove();
                reject(new Error('Stripe.js could not be loaded.'));
            };
            document.head.append(script);
        });

        return stripeJs;
    }

    // ----- Appearance -----

    const canvas = document.createElement('canvas').getContext('2d', { willReadFrequently: true });

    function toRgba(color) {
        canvas.clearRect(0, 0, 1, 1);
        canvas.fillStyle = color;
        canvas.fillRect(0, 0, 1, 1);

        return [...canvas.getImageData(0, 0, 1, 1).data];
    }

    function toHex([red, green, blue]) {
        return `#${[red, green, blue].map((part) => part.toString(16).padStart(2, '0')).join('')}`;
    }

    function backgroundBehind(element) {
        for (let node = element; node; node = node.parentElement) {
            const rgba = toRgba(getComputedStyle(node).backgroundColor);
            if (rgba[3] === 255) return rgba;
        }

        return [255, 255, 255, 255];
    }

    function appearanceFor(container) {
        const style = getComputedStyle(container);
        const background = backgroundBehind(container);
        const isDark = (background[0] * 299 + background[1] * 587 + background[2] * 114) / 1000 < 128;
        const primary = style.getPropertyValue('--aaix-stripe-primary').trim() || style.getPropertyValue('--bs-primary').trim();

        return {
            theme: isDark ? 'night' : 'stripe',
            variables: {
                colorBackground: toHex(background),
                colorText: toHex(toRgba(style.color)),
                ...(primary ? { colorPrimary: toHex(toRgba(primary)) } : {}),
                fontFamily: style.fontFamily,
                fontSizeBase: '16px',
                borderRadius: '6px',
            },
        };
    }

    // ----- Payment fields -----

    function billingDetails(billing) {
        return {
            name: billing.name,
            email: billing.email,
            ...(billing.phone ? { phone: billing.phone } : {}),
            address: {
                line1: billing.address.line1 ?? '',
                line2: billing.address.line2 ?? '',
                postal_code: billing.address.postalCode ?? '',
                city: billing.address.city ?? '',
                state: billing.address.state ?? '',
                country: billing.address.country,
            },
        };
    }

    class PaymentFields {
        constructor(stripe, elements, element, container, billing) {
            this.stripe = stripe;
            this.elements = elements;
            this.element = element;
            this.billing = billing;
            this.themeObserver = new MutationObserver(() => elements.update({ appearance: appearanceFor(container) }));
            this.themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['data-bs-theme', 'class'] });
        }

        async confirmationToken() {
            const { error: invalid } = await this.elements.submit();
            if (invalid) throw new Error(invalid.message);

            const { error, confirmationToken } = await this.stripe.createConfirmationToken({
                elements: this.elements,
                params: this.billing ? { payment_method_data: { billing_details: billingDetails(this.billing) } } : {},
            });
            if (error) throw new Error(error.message);

            return confirmationToken.id;
        }

        setAmount(amount) {
            this.elements.update({ amount });
        }

        destroy() {
            this.themeObserver.disconnect();
            this.element.destroy();
        }
    }

    async function mount(container, config, methodId) {
        const method = config.methods[methodId];
        if (!method?.collectsDetails) return null;

        const Stripe = await loadStripeJs();
        const stripe = Stripe(config.publishableKey);
        const billing = config.billing?.address?.country ? config.billing : null;
        const elements = stripe.elements({
            mode: 'payment',
            amount: config.amount,
            currency: config.currency,
            allowedPaymentMethodTypes: [method.type],
            locale: config.locale.split('-')[0],
            appearance: appearanceFor(container),
        });
        const element = elements.create('payment', {
            fields: billing
                ? { billingDetails: { name: 'never', email: 'never', phone: billing.phone ? 'never' : 'auto', address: 'never' } }
                : { billingDetails: 'auto' },
            wallets: { applePay: 'never', googlePay: 'never', link: 'never' },
        });

        await new Promise((resolve, reject) => {
            const timer = setTimeout(() => reject(new Error('The payment fields did not load in time.')), READY_TIMEOUT_MS);
            element.on('ready', () => {
                clearTimeout(timer);
                resolve();
            });
            element.on('loaderror', ({ error }) => {
                clearTimeout(timer);
                reject(new Error(error.message));
            });
            element.mount(container);
        }).catch((error) => {
            element.destroy();
            throw error;
        });

        return new PaymentFields(stripe, elements, element, container, billing);
    }

    // ----- Shopware's own checkout -----

    function connectCheckout(root) {
        const form = document.getElementById('confirmOrderForm');
        const config = JSON.parse(root.dataset.aaixStripeConfig);
        const host = root.querySelector('[data-aaix-stripe-fields]');
        const alert = root.querySelector('[data-aaix-stripe-error]');
        const placeholder = root.querySelector('[data-aaix-stripe-loading]');
        let isPassing = false;

        const showError = (message) => {
            alert.textContent = message;
            alert.hidden = message === '';
            if (message !== '') root.scrollIntoView({ behavior: 'smooth', block: 'center' });
        };
        const start = () => mount(host, config, root.dataset.aaixStripeMethod)
            .catch((error) => {
                console.error(error);
                throw new Error(root.dataset.aaixStripeUnavailable);
            })
            .finally(() => { placeholder.hidden = true; });
        let fields = start();
        fields.catch((error) => showError(error.message));

        document.addEventListener('submit', async (event) => {
            if (event.target !== form || isPassing) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            const button = event.submitter;
            if (button?.disabled) return;
            showError('');
            if (button) button.disabled = true;

            try {
                fields = fields.catch(start);
                const token = await (await fields).confirmationToken();
                const input = form.querySelector(`input[name="${config.fieldName}"]`) ?? form.appendChild(
                    Object.assign(document.createElement('input'), { type: 'hidden', name: config.fieldName }),
                );
                input.value = token;
                if (button) button.disabled = false;
                isPassing = true;
                form.requestSubmit(button);
            } catch (error) {
                showError(error.message);
                if (button) button.disabled = false;
            } finally {
                isPassing = false;
            }
        }, true);
    }

    window.AaixStripePayments = { mount };

    const connectAll = () => document.querySelectorAll('[data-aaix-stripe-config]').forEach(connectCheckout);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', connectAll);
    else connectAll();
})();
