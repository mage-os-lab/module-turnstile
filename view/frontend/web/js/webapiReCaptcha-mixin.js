/**
 * Token contract of Turnstile web API forms (checkout place order, checkout coupon):
 * a trigger forgets any earlier token, obtains a fresh one and hands it to exactly one listener;
 * the widget is reset right after delivery, so a retry after a failed request gets a new token.
 * Turnstile tokens never enter registry.tokens, so addListener() cannot replay a cached token.
 */
define([
    'Magento_ReCaptchaWebapiUi/js/webapiReCaptchaRegistry'
], function (registry) {
    'use strict';

    return function (Component) {
        return Component.extend({
            /**
             * @inheritdoc
             */
            reCaptchaCallback: function (token) {
                var listener;

                if (!this.isTurnstile()) {
                    return this._super(token);
                }

                if (this.turnstilePending) {
                    this.turnstileDeliver(token);

                    return;
                }

                // Persistent listeners (checkout coupon) only record the latest token.
                listener = registry._listeners[this.getReCaptchaId()];

                if (typeof listener === 'function') {
                    listener(token);
                }
            },

            /**
             * @inheritdoc
             */
            initParentForm: function (parentForm, widgetId) {
                var self = this,
                    id = this.getReCaptchaId();

                if (!this.isTurnstile()) {
                    return this._super(parentForm, widgetId);
                }

                // Token acquisition is asynchronous in every Turnstile mode, so place order keeps its listener.
                registry._isInvisibleType[id] = true;

                if (this.autoTrigger) {
                    this.turnstileRequestToken();
                    registry.triggers[id] = new Function();
                } else {
                    registry.triggers[id] = function () {
                        self.turnstileRequestToken();
                    };
                }
                this.tokenField = null;
            },

            /**
             * Hand over the widget's valid token, or start a challenge whose callback delivers it.
             */
            turnstileRequestToken: function () {
                var token;

                delete registry.tokens[this.getReCaptchaId()];
                this.turnstilePending = true;
                token = this.turnstileGetToken();

                if (token) {
                    this.turnstileDeliver(token);

                    return;
                }
                this.turnstileExecute();
            },

            /**
             * Hand the token to the waiting listener once, then reset the widget: the token is spent.
             *
             * @param {String} token
             */
            turnstileDeliver: function (token) {
                var id = this.getReCaptchaId(),
                    listener = registry._listeners[id];

                this.turnstilePending = false;
                registry.removeListener(id);
                window.turnstile.reset(this.turnstileWidgetId);

                if (typeof listener === 'function') {
                    listener(token);
                }
            }
        });
    };
});
