/** Wait for acquisition before the coupon action builds its headers. */
define(['jquery', 'Magento_ReCaptchaWebapiUi/js/webapiReCaptchaRegistry'], function ($, registry) {
    'use strict';

    return function (action) {
        function apply() {
            var args = arguments,
                context = this,
                trigger = registry.triggers['recaptcha-checkout-coupon-apply'],
                deferred = $.Deferred();

            if (!trigger || !trigger.turnstile) {
                return action.apply(context, args);
            }
            trigger(function (token) {
                trigger.couponToken = token;
                try {
                    action.apply(context, args).done(function () {
                        deferred.resolve.apply(deferred, arguments);
                    }).fail(function () {
                        deferred.reject.apply(deferred, arguments);
                    }).always(function () {
                        trigger.couponToken = '';
                    });
                } catch (error) {
                    trigger.couponToken = '';
                    deferred.reject(error);
                }
            }, function () {
                deferred.reject();
            }, true);
            return deferred.promise();
        }
        $.extend(apply, action);
        return apply;
    };
});
