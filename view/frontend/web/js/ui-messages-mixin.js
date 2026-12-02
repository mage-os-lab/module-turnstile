/**
 * Reset Turnstile widgets when an error message is added, so the next submit carries a new token.
 */
define(['MageOS_Turnstile/js/turnstile'], function (turnstileApi) {
    'use strict';

    return function (Component) {
        return Component.extend({
            /**
             * @inheritdoc
             */
            initialize: function () {
                this._super();

                this.messageContainer.errorMessages.subscribe(function (changes) {
                    var added = changes.some(function (change) {
                        return change.status === 'added';
                    });

                    if (added) {
                        turnstileApi.resetAll();
                    }
                }, null, 'arrayChange');

                return this;
            }
        });
    };
});
