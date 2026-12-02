/** Payflow consumes one token per payment attempt. */
define(['jquery'], function ($) {
    'use strict';

    return function (Component) {
        return Component.extend({
            initParentForm: function (parentForm, widgetId) {
                var self = this;

                if (!this.isTurnstile()) {
                    return this._super(parentForm, widgetId);
                }
                this.tokenField = $('<input type="hidden" name="token">')[0];
                this.$parentForm = parentForm;
                this.turnstileReject = function () {
                    self.turnstilePaypalAttempt = false;
                    parentForm.off('captcha:endExecute');
                };
                parentForm.append(this.tokenField);
                parentForm.on('captcha:startExecute' + this.turnstileEventNamespace, function (event) {
                    var token = self.turnstileGetToken();

                    event.preventDefault();
                    event.stopImmediatePropagation();
                    self.turnstilePaypalAttempt = true;
                    self.tokenField.value = '';
                    if (token) {
                        self.reCaptchaCallback(token);
                    } else {
                        self.turnstilePending = true;
                        self.turnstileStartDeadline();
                        self.turnstileExecute();
                    }
                });
                parentForm.on('payment:error' + this.turnstileEventNamespace +
                    ' captcha:paymentFailed' + this.turnstileEventNamespace, function () {
                    self.turnstileReset();
                });
            },

            reCaptchaCallback: function (token) {
                if (!this.isTurnstile()) {
                    return this._super(token);
                }
                window.clearTimeout(this.turnstileDeadline);
                this.turnstileDeadline = null;
                if (!this.turnstilePending && !this.turnstileGetToken()) {
                    return;
                }
                // A managed widget completing on render must never start payment.
                if (!this.turnstilePending && !this.turnstilePaypalAttempt) {
                    return;
                }
                if (this.turnstilePending && !this.getIsInvisibleRecaptcha()) {
                    this.turnstileFail('Verification complete, place the order again.');
                    this.turnstileToken = token;
                    return;
                }
                this.turnstilePending = false;
                this.tokenField.value = token;
                try {
                    this.$parentForm.trigger('captcha:endExecute');
                } finally {
                    this.turnstilePaypalAttempt = false;
                    this.tokenField.value = '';
                    this.turnstileReset();
                }
            }
        });
    };
});
