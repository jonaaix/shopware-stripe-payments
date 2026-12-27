(() => {
    if (window.AaixStripePayments) return;

    const STRIPE_JS = 'https://js.stripe.com/endive/stripe.js';
    const READY_TIMEOUT_MS = 20000;
    const WALLET_CHECK_TIMEOUT_MS = 10000;
    const WALLET_BUTTON_HEIGHT_PX = 48;
    const EXPRESS_METHODS = { applePay: 'always', googlePay: 'always', link: 'auto', paypal: 'auto', klarna: 'auto', amazonPay: 'auto' };
    const walletChecks = new Map();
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

    function createElements(stripe, config, types, container) {
        return stripe.elements({
            mode: 'payment',
            amount: config.amount,
            currency: config.currency,
            allowedPaymentMethodTypes: types,
            locale: config.locale.split('-')[0],
            appearance: appearanceFor(container),
            ...(config.savesMethod ? { setupFutureUsage: 'off_session' } : {}),
        });
    }

    function discard(element) {
        try {
            element.destroy();
        } catch (error) {
            // Stripe has already removed an element that failed to load.
        }
    }

    function mountUntilReady(element, container) {
        return new Promise((resolve, reject) => {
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
            discard(element);
            throw error;
        });
    }

    async function mount(container, config, methodId) {
        const method = config.methods[methodId];
        if (!method?.collectsDetails || method.wallet) return null;

        const Stripe = await loadStripeJs();
        const stripe = Stripe(config.publishableKey);
        const billing = config.billing?.address?.country ? config.billing : null;
        const elements = createElements(stripe, config, method.types, container);
        const element = elements.create('payment', {
            fields: billing
                ? { billingDetails: { name: 'never', email: 'never', phone: billing.phone ? 'never' : 'auto', address: 'never' } }
                : { billingDetails: 'auto' },
            wallets: { applePay: 'never', googlePay: 'never', link: 'never' },
        });

        await mountUntilReady(element, container);

        return new PaymentFields(stripe, elements, element, container, billing);
    }

    // ----- Wallets -----

    async function createWalletButton(container, config, methods) {
        const Stripe = await loadStripeJs();
        const stripe = Stripe(config.publishableKey);
        const wallets = methods.map((method) => method.wallet);
        const types = [...new Set(methods.flatMap((method) => method.types))];
        const elements = createElements(stripe, config, types, container);
        const element = elements.create('expressCheckout', {
            billingAddressRequired: true,
            buttonHeight: WALLET_BUTTON_HEIGHT_PX,
            buttonType: { applePay: 'buy', googlePay: 'buy' },
            layout: { maxColumns: 1, overflow: 'never' },
            paymentMethods: Object.fromEntries(Object.entries(EXPRESS_METHODS).map(([name, shown]) => [name, wallets.includes(name) ? shown : 'never'])),
        });

        return { stripe, elements, element };
    }

    function availableWallets(config) {
        const methods = Object.values(config.methods).filter((method) => method.wallet);
        if (methods.length === 0) return Promise.resolve([]);

        const key = [config.publishableKey, config.currency, config.savesMethod, ...methods.map((method) => method.wallet).sort()].join();
        if (!walletChecks.has(key)) {
            walletChecks.set(key, checkWallets(config, methods).catch((error) => {
                walletChecks.delete(key);
                throw error;
            }));
        }

        return walletChecks.get(key);
    }

    async function checkWallets(config, methods) {
        const probe = document.createElement('div');
        probe.style.cssText = 'position:absolute;width:320px;visibility:hidden;pointer-events:none';
        probe.setAttribute('aria-hidden', 'true');
        document.body.append(probe);
        const { element } = await createWalletButton(probe, config, methods).catch((error) => {
            probe.remove();
            throw error;
        });

        return new Promise((resolve) => {
            const timer = setTimeout(() => resolve([]), WALLET_CHECK_TIMEOUT_MS);
            const finish = (available) => {
                clearTimeout(timer);
                resolve(available);
            };
            element.on('availablepaymentmethodschange', ({ paymentMethods }) => finish(methods.map((method) => method.wallet).filter((name) => paymentMethods?.[name]?.available)));
            element.on('loaderror', () => finish([]));
            element.mount(probe);
        }).finally(() => {
            discard(element);
            probe.remove();
        });
    }

    async function mountWallet(container, config, methodId, { mayPay, pay, fail }) {
        const method = config.methods[methodId];
        if (!(await availableWallets(config)).includes(method.wallet)) return null;

        const { stripe, elements, element } = await createWalletButton(container, config, [method]);
        element.on('click', (event) => (mayPay() ? event.resolve() : event.reject()));
        element.on('confirm', async (event) => {
            const { error: invalid } = await elements.submit();
            const { error, confirmationToken } = invalid ? { error: invalid } : await stripe.createConfirmationToken({ elements });
            if (error) {
                event.paymentFailed({ reason: 'fail' });
                fail(error.message);
                return;
            }
            pay(confirmationToken.id);
        });
        await mountUntilReady(element, container);

        return {
            setAmount: (amount) => elements.update({ amount }),
            destroy: () => element.destroy(),
        };
    }

    // ----- Shopware's own checkout -----

    function setToken(form, config, token) {
        const input = form.querySelector(`input[name="${config.fieldName}"]`) ?? form.appendChild(
            Object.assign(document.createElement('input'), { type: 'hidden', name: config.fieldName }),
        );
        input.value = token;
    }

    function connectWallet(root) {
        const form = document.getElementById('confirmOrderForm');
        const config = JSON.parse(root.dataset.aaixStripeConfig);
        const alert = root.querySelector('[data-aaix-stripe-error]');
        const placeholder = root.querySelector('[data-aaix-stripe-loading]');
        const orderButton = document.querySelector('button[form="confirmOrderForm"][type="submit"], #confirmOrderForm button[type="submit"]');
        if (!orderButton || orderButton.disabled) {
            placeholder.hidden = true;
            return;
        }
        const host = document.createElement('div');
        const showError = (message) => {
            alert.textContent = message;
            alert.hidden = message === '';
        };
        orderButton.disabled = true;
        orderButton.after(host);

        mountWallet(host, config, root.dataset.aaixStripeMethod, {
            mayPay: () => form.reportValidity(),
            pay: (token) => {
                setToken(form, config, token);
                form.requestSubmit();
            },
            fail: showError,
        }).then((button) => {
            if (button) orderButton.hidden = true;
            else showError(root.dataset.aaixStripeWalletUnavailable);
        }).catch((error) => {
            console.error(error);
            showError(root.dataset.aaixStripeUnavailable);
        }).finally(() => { placeholder.hidden = true; });
    }

    async function revealWallets(markers) {
        const config = JSON.parse(markers[0].dataset.aaixStripeConfig);
        const available = await availableWallets(config).catch(() => []);
        markers.filter((marker) => available.includes(config.methods[marker.dataset.aaixStripeWallet].wallet)).forEach((marker) => marker.remove());
    }

    function connectFields(root) {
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
                setToken(form, config, token);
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

    window.AaixStripePayments = { mount, mountWallet, availableWallets };

    const connectAll = () => {
        document.querySelectorAll('[data-aaix-stripe-method]').forEach((root) => {
            const isWallet = JSON.parse(root.dataset.aaixStripeConfig).methods[root.dataset.aaixStripeMethod].wallet;
            isWallet ? connectWallet(root) : connectFields(root);
        });
        const markers = [...document.querySelectorAll('[data-aaix-stripe-wallet]')];
        if (markers.length > 0) revealWallets(markers);
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', connectAll);
    else connectAll();
})();
