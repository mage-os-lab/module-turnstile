/** Give Turnstile acquisition a rejection path around the core token-only adapter. */
define([
    'jquery',
    'Magento_ReCaptchaWebapiUi/js/webapiReCaptchaRegistry',
    'Magento_Checkout/js/model/full-screen-loader'
], function ($, registry, fullScreenLoader) {
    'use strict';

    return function (coreAction) {
        return function () {
            var id = $('.recaptcha-checkout-place-order:visible .g-recaptcha').last().attr('id'),
                trigger = registry.triggers[id],
                deferred = $.Deferred();

            if (!trigger || !trigger.turnstile) {
                return coreAction.apply(this, arguments);
            }
            registry.triggers[id] = function () {
                trigger(registry._listeners[id], function () {
                    fullScreenLoader.stopLoader();
                    deferred.reject();
                }, false);
            };
            try {
                coreAction.apply(this, arguments).done(function () {
                    deferred.resolve.apply(deferred, arguments);
                }).fail(function () {
                    deferred.reject.apply(deferred, arguments);
                });
            } finally {
                registry.triggers[id] = trigger;
            }
            return deferred.promise();
        };
    };
});
