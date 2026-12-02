/**
 * Turnstile variant of Magento_ReCaptchaCheckoutSalesRule/js/checkout-sales-rule#initParentForm,
 * which calls grecaptcha directly. Google instances keep the original method.
 */
define([
    'jquery',
    'Magento_ReCaptchaWebapiUi/js/webapiReCaptcha',
    'Magento_ReCaptchaWebapiUi/js/webapiReCaptchaRegistry',
    'Magento_SalesRule/js/action/set-coupon-code',
    'Magento_SalesRule/js/action/cancel-coupon',
    'Magento_Checkout/js/model/quote'
], function ($, WebapiReCaptcha, recaptchaRegistry, setCouponCodeAction, cancelCouponAction, quote) {
    'use strict';

    return function (Component) {
        return Component.extend({
            /**
             * @inheritdoc
             */
            initParentForm: function (parentForm, widgetId) {
                var self = this,
                    captchaId = this.getReCaptchaId(),
                    totals = quote.getTotals()(),
                    xRecaptchaValue;

                if (!this.isTurnstile()) {
                    return this._super(parentForm, widgetId);
                }

                WebapiReCaptcha.prototype.initParentForm.call(this, parentForm, widgetId);

                if (totals && totals['coupon_code'] != null) {
                    self.validateReCaptcha(true);
                    $('#' + captchaId).hide();
                }

                if (recaptchaRegistry.triggers.hasOwnProperty(captchaId)) {
                    recaptchaRegistry.addListener(captchaId, function (token) {
                        xRecaptchaValue = token;
                    });
                }

                setCouponCodeAction.registerDataModifier(function (headers) {
                    headers['X-ReCaptcha'] = xRecaptchaValue;
                });

                if (self.getIsInvisibleRecaptcha()) {
                    self.turnstileExecute();
                    self.validateReCaptcha(true);
                }

                setCouponCodeAction.registerFailCallback(function () {
                    xRecaptchaValue = '';
                    self.turnstileExecute();
                    self.validateReCaptcha(self.getIsInvisibleRecaptcha());
                    $('#' + captchaId).show();
                });

                setCouponCodeAction.registerSuccessCallback(function () {
                    self.validateReCaptcha(true);
                    $('#' + captchaId).hide();
                });

                cancelCouponAction.registerSuccessCallback(function () {
                    xRecaptchaValue = '';
                    self.turnstileExecute();
                    self.validateReCaptcha(self.getIsInvisibleRecaptcha());
                    $('#' + captchaId).show();
                });
            }
        });
    };
});
