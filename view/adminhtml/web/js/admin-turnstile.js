/**
 * Explicit Turnstile render for admin login and forgot password; the token is posted as g-recaptcha-response.
 */
define(['jquery', 'mage/translate', 'MageOS_Turnstile/js/turnstile'], function ($, $t, turnstileApi) {
    'use strict';

    return function (config, element) {
        turnstileApi.load().done(function (turnstile) {
            turnstile.render(element, turnstileApi.options(config.settings));
        }).fail(function () {
            $(element).closest('form').find('[type=submit]').prop('disabled', false);
            $('<div class="message message-error">').text($t('Verification failed. Please try again.'))
                .insertBefore(element);
        });
    };
});
