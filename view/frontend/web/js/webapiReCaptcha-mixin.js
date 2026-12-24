/** Turnstile acquisition is bounded and owned by one request and listener. */
define([
    'jquery',
    'Magento_ReCaptchaWebapiUi/js/webapiReCaptchaRegistry',
    'Magento_Checkout/js/model/quote',
    'mage/translate',
    'Magento_Ui/js/model/messageList'
], function ($, registry, quote, $t, messageList) {
    'use strict';

    return function (Component) {
        return Component.extend({
            reCaptchaCallback: function (token) {
                var pending = this.turnstilePending;

                if (!this.isTurnstile()) {
                    return this._super(token);
                }
                if (!pending) {
                    return; // Keep an unconsumed auto-trigger/managed token on the widget.
                }
                if (pending.id !== this.turnstileRequestId) {
                    return;
                }
                if (!this.getIsInvisibleRecaptcha() && !pending.allowLate) {
                    window.clearTimeout(this.turnstileDeadline);
                    this.turnstileDeadline = null;
                    this.turnstileReject();
                    messageList.addSuccessMessage({message: $t('Verification complete, place the order again.')});
                    return;
                }
                this.turnstileDeliver(token, pending.id);
            },

            initParentForm: function () {
                var self = this,
                    id = this.getReCaptchaId(),
                    subscription;

                if (!this.isTurnstile()) {
                    return this._super.apply(this, arguments);
                }
                registry._isInvisibleType[id] = true;
                registry.triggers[id] = function (resolve, reject, allowLate) {
                    return self.turnstileRequestToken(resolve, reject, allowLate);
                };
                registry.triggers[id].turnstile = true;
                subscription = quote.paymentMethod.subscribe(function () {
                    if (self.turnstilePending) {
                        self.turnstileFail();
                    }
                    self.turnstileReset();
                });
                this.turnstileCleanup = function () {
                    subscription.dispose();
                    registry.removeListener(id);
                    delete registry.triggers[id];
                    delete registry.tokens[id];
                    delete registry._isInvisibleType[id];
                };
                this.tokenField = null;
                if (this.autoTrigger && this.getIsInvisibleRecaptcha()) {
                    this.turnstileExecute();
                }
            },

            turnstileRequestToken: function (resolve, reject, allowLate) {
                var self = this,
                    id = this.getReCaptchaId(),
                    token = this.turnstileGetToken(),
                    listener = resolve || registry._listeners[id],
                    requestId;

                if (this.turnstilePending) {
                    this.turnstileFail();
                }
                delete registry.tokens[id];
                requestId = this.turnstileRequestId = (this.turnstileRequestId || 0) + 1;
                this.turnstilePending = {id: requestId, listener: listener, allowLate: allowLate};
                this.turnstileReject = function () {
                    registry.removeListener(id);
                    self.turnstilePending = false;
                    self.turnstileReject = null;
                    if (reject) {
                        reject();
                    }
                };
                this.turnstileStartDeadline();
                if (token) {
                    this.turnstileDeliver(token, requestId);
                } else {
                    this.turnstileExecute();
                }
            },

            turnstileDeliver: function (token, requestId) {
                var pending = this.turnstilePending;

                if (!pending || pending.id !== requestId) {
                    return;
                }
                window.clearTimeout(this.turnstileDeadline);
                this.turnstileDeadline = null;
                this.turnstilePending = false;
                this.turnstileReject = null;
                registry.removeListener(this.getReCaptchaId());
                this.turnstileReset();
                if (typeof pending.listener === 'function') {
                    pending.listener(token);
                }
            }
        });
    };
});
