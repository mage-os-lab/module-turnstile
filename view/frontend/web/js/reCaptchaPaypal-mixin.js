/**
 * Turnstile variant of Magento_ReCaptchaPaypal/js/reCaptchaPaypal#initParentForm,
 * which calls grecaptcha directly. Google instances keep the original method.
 */
define(['jquery'], function ($) {
    'use strict';

    return function (Component) {
        return Component.extend({
            /**
             * @inheritdoc
             */
            initParentForm: function (parentForm, widgetId) {
                var self = this;

                if (!this.isTurnstile()) {
                    return this._super(parentForm, widgetId);
                }

                parentForm.on('captcha:startExecute', function (event) {
                    if (!self.tokenField.value && self.getIsInvisibleRecaptcha()) {
                        self.turnstileExecute();
                        event.preventDefault();
                        event.stopImmediatePropagation();
                    } else {
                        self.$parentForm.trigger('captcha:endExecute');
                    }
                });

                this.tokenField = $('<input type="text" name="token" style="display: none">')[0];
                this.$parentForm = parentForm;
                parentForm.append(this.tokenField);
            }
        });
    };
});
