/**
 * Explicit Turnstile render for admin login and forgot password; the token is posted as g-recaptcha-response.
 */
define(['MageOS_Turnstile/js/turnstile'], function (turnstileApi) {
    'use strict';

    return function (config, element) {
        turnstileApi.load().done(function (turnstile) {
            turnstile.render(element, turnstileApi.options(config.settings));
        });
    };
});
