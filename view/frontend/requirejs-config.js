var config = {
    config: {
        mixins: {
            'Magento_Checkout/js/model/place-order': {
                'Magento_ReCaptchaCheckout/js/model/place-order-mixin': true,
                'MageOS_Turnstile/js/place-order-mixin': true
            },
            'Magento_PurchaseOrder/js/model/place-order-purchase-quote': {
                'Magento_ReCaptchaCheckout/js/model/place-order-mixin': true,
                'MageOS_Turnstile/js/place-order-mixin': true
            },
            'Magento_SalesRule/js/action/set-coupon-code': {
                'MageOS_Turnstile/js/coupon-action-mixin': true
            },
            'Magento_ReCaptchaFrontendUi/js/reCaptcha': {
                'MageOS_Turnstile/js/reCaptcha-mixin': true
            },
            'Magento_ReCaptchaWebapiUi/js/webapiReCaptcha': {
                'MageOS_Turnstile/js/webapiReCaptcha-mixin': true
            },
            'Magento_ReCaptchaCheckoutSalesRule/js/checkout-sales-rule': {
                'MageOS_Turnstile/js/checkout-sales-rule-mixin': true
            },
            'Magento_ReCaptchaPaypal/js/reCaptchaPaypal': {
                'MageOS_Turnstile/js/reCaptchaPaypal-mixin': true
            },
            'Magento_Ui/js/view/messages': {
                'MageOS_Turnstile/js/ui-messages-mixin': true
            }
        }
    }
};
