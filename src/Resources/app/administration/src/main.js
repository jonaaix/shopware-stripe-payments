import './acl';
import './service/aaix-stripe.api.service';
import './module/aaix-stripe';
import './extension/sw-order-detail-details';
import enGB from './snippet/en-GB.json';
import deDE from './snippet/de-DE.json';

Shopware.Locale.extend('en-GB', enGB);
Shopware.Locale.extend('de-DE', deDE);
