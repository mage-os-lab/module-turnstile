/**
 * Reset Turnstile widgets when an error message is added, so the next submit carries a new token.
 */
define(['jquery', 'ko', 'MageOS_Turnstile/js/turnstile'], function ($, ko, turnstileApi) {
    'use strict';

    return function (Component) {
        return Component.extend({
            /**
             * @inheritdoc
             */
            initialize: function () {
                var self = this;

                this._super();

                this.turnstileMessageSubscription = this.messageContainer.errorMessages.subscribe(function (changes) {
                    var added = changes.some(function (change) {
                        return change.status === 'added';
                    });

                    if (added) {
                        var element = document.getElementById(self.getId ? self.getId() : self.name),
                            form = $(element).closest('form')[0];

                        if (!form) {
                            $('[data-bind]').each(function () {
                                if (!form && ko.dataFor(this) === self) {
                                    form = $(this).closest('form')[0];
                                }
                            });
                        }
                        turnstileApi.resetAll(form);
                    }
                }, null, 'arrayChange');

                return this;
            },

            destroy: function () {
                if (this.turnstileMessageSubscription) {
                    this.turnstileMessageSubscription.dispose();
                }
                return this._super();
            }
        });
    };
});
