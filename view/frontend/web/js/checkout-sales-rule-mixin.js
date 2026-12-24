/** Coupon acquisition is performed by the set-coupon-code action adapter. */
define([
    'jquery',
    'Magento_ReCaptchaWebapiUi/js/webapiReCaptcha',
    'Magento_ReCaptchaWebapiUi/js/webapiReCaptchaRegistry',
    'Magento_SalesRule/js/action/set-coupon-code',
    'Magento_SalesRule/js/action/cancel-coupon',
    'Magento_Checkout/js/model/quote'
], function ($, WebapiReCaptcha, registry, setCouponCodeAction, cancelCouponAction, quote) {
    'use strict';

    return function (Component) {
        return Component.extend({
            initParentForm: function (parentForm, widgetId) {
                var self = this,
                    id = this.getReCaptchaId(),
                    totals = quote.getTotals()(),
                    trigger;

                if (!this.isTurnstile()) {
                    return this._super(parentForm, widgetId);
                }
                WebapiReCaptcha.prototype.initParentForm.call(this, parentForm, widgetId);
                trigger = registry.triggers[id];
                setCouponCodeAction.registerDataModifier(function (headers) {
                    if (registry.triggers[id] === trigger) {
                        headers['X-ReCaptcha'] = trigger.couponToken || '';
                        trigger.couponToken = '';
                    }
                });
                function reset(applied) {
                    if (registry.triggers[id] !== trigger) {
                        return;
                    }
                    trigger.couponToken = '';
                    self.turnstileReset();
                    self.validateReCaptcha(applied || self.getIsInvisibleRecaptcha());
                    $('#' + id).toggle(!applied);
                }
                setCouponCodeAction.registerFailCallback(function () { reset(false); });
                setCouponCodeAction.registerSuccessCallback(function () { reset(true); });
                cancelCouponAction.registerSuccessCallback(function () { reset(false); });
                reset(!!(totals && totals['coupon_code'] != null));
                if (self.getIsInvisibleRecaptcha()) {
                    self.validateReCaptcha(true);
                }
            }
        });
    };
});
