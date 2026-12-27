const { ApiService } = Shopware.Classes;

class AaixStripeApiService extends ApiService {
    constructor(httpClient, loginService) {
        super(httpClient, loginService, '_action/aaix-stripe');
        this.name = 'aaixStripeApiService';
    }

    settings() {
        return this.request('get', 'settings');
    }

    accountNames() {
        return this.request('get', 'account-names');
    }

    connectAccount(account) {
        return this.request('post', 'account', account);
    }

    updateAccount(accountId, account) {
        return this.request('patch', `account/${accountId}`, account);
    }

    refreshAccount(accountId) {
        return this.request('post', `account/${accountId}/refresh`, {});
    }

    deleteAccount(accountId) {
        return this.request('delete', `account/${accountId}`);
    }

    assignSalesChannel(salesChannelId, accountId) {
        return this.request('put', `sales-channel/${salesChannelId}`, { accountId: accountId ?? '' });
    }

    toggleMethod(type, enabled) {
        return this.request('put', `method/${type}`, { enabled });
    }

    orderPayments(orderId) {
        return this.request('get', `order/${orderId}/payments`);
    }

    syncPayment(paymentId) {
        return this.request('post', `payment/${paymentId}/sync`, {});
    }

    paymentRefunds(paymentId) {
        return this.request('get', `payment/${paymentId}/refunds`);
    }

    refundPayment(paymentId, refund) {
        return this.request('post', `payment/${paymentId}/refunds`, refund);
    }

    transactions(accountId, filters) {
        return this.request('get', `account/${accountId}/transactions`, undefined, filters);
    }

    payouts(accountId, month) {
        return this.request('get', `account/${accountId}/payouts/${month}`);
    }

    datevFile(accountId, month) {
        return this.request('get', `account/${accountId}/payouts/${month}/datev`);
    }

    datevProfile(accountId) {
        return this.request('get', `account/${accountId}/datev-profile`);
    }

    saveDatevProfile(accountId, profile) {
        return this.request('put', `account/${accountId}/datev-profile`, profile);
    }

    async request(method, path, data, params = {}) {
        const response = await this.httpClient.request({
            method,
            url: `${this.getApiBasePath()}/${path}`,
            data,
            params: { ...params, locale: Shopware.Store.get('session').currentLocale },
            headers: this.getBasicHeaders(),
        });

        return ApiService.handleResponse(response);
    }
}

Shopware.Application.addServiceProvider(
    'aaixStripeApiService',
    (container) => new AaixStripeApiService(Shopware.Application.getContainer('init').httpClient, container.loginService),
);
