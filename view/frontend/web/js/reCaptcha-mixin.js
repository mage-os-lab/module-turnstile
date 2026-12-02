/**
 * Turnstile lifecycle for Magento_ReCaptchaFrontendUi/js/reCaptcha. Instances whose UI config is not
 * Turnstile keep the original Google behaviour through _super().
 */
define([
    'jquery',
    'MageOS_Turnstile/js/turnstile'
], function ($, turnstileApi) {
    'use strict';

    var TEMPLATES = {
        'Magento_ReCaptchaFrontendUi/reCaptcha': 'MageOS_Turnstile/turnstile',
        'Magento_ReCaptchaCheckout/reCaptcha': 'MageOS_Turnstile/turnstile-checkout'
    };

    return function (Component) {
        return Component.extend({
            /**
             * @inheritdoc
             */
            initialize: function () {
                this._super();

                if (this.isTurnstile() && TEMPLATES[this.template]) {
                    this.template = TEMPLATES[this.template];
                }

                return this;
            },

            /**
             * @returns {Boolean}
             */
            isTurnstile: function () {
                return turnstileApi.isTurnstile(this.settings);
            },

            /**
             * @inheritdoc
             */
            _loadApi: function () {
                if (!this.isTurnstile()) {
                    return this._super();
                }

                turnstileApi.load();
            },

            /**
             * @inheritdoc
             */
            renderReCaptcha: function () {
                var self = this;

                if (!this.isTurnstile()) {
                    return this._super();
                }

                // The wrapper id is bound after this call, so render on the next tick.
                turnstileApi.load().done(function () {
                    window.setTimeout(function () {
                        self.initCaptcha();
                    }, 0);
                });
            },

            /**
             * @inheritdoc
             */
            initCaptcha: function () {
                var self = this,
                    $wrapper,
                    $element;

                if (!this.isTurnstile()) {
                    return this._super();
                }

                if (this.captchaInitialized) {
                    return;
                }

                $wrapper = $('#' + this.getReCaptchaId() + '-wrapper');
                $element = $wrapper.find('.g-recaptcha').first();

                if (!$element.length) {
                    return;
                }

                this.captchaInitialized = true;
                $element.attr('id', this.getReCaptchaId());
                this.turnstileElement = $element[0];
                this.turnstileWidgetId = window.turnstile.render(this.turnstileElement, turnstileApi.options(
                    this.settings,
                    {
                        callback: function (token) {
                            self.reCaptchaCallback(token);
                            self.validateReCaptcha(true);
                        },
                        'expired-callback': function () {
                            self.turnstileInvalidate();
                        },
                        'timeout-callback': function () {
                            self.turnstileInvalidate();
                        },
                        'error-callback': function () {
                            self.turnstileInvalidate();
                        }
                    }
                ));
                turnstileApi.register(this.getReCaptchaId(), this);
                this.initParentForm($wrapper.parents('form'), this.turnstileWidgetId);
            },

            /**
             * @inheritdoc
             */
            initParentForm: function (parentForm, widgetId) {
                var self = this,
                    listeners,
                    submitButton;

                if (!this.isTurnstile()) {
                    return this._super(parentForm, widgetId);
                }

                if (this.getIsInvisibleRecaptcha() && parentForm.length > 0) {
                    parentForm.submit(function (event) {
                        if (!self.tokenField.value) {
                            self.$parentForm.find('button:not([type]), [type=submit]').attr('disabled', true);
                            self.turnstileExecute();
                            event.preventDefault();
                            event.stopImmediatePropagation();
                        }
                    });

                    // Run before knockout submit bindings, as the core component does.
                    listeners = $._data(parentForm[0], 'events').submit;
                    listeners.unshift(listeners.pop());

                    this.tokenField = $('<input type="text" name="token" style="display: none">')[0];
                    this.$parentForm = parentForm;
                    parentForm.append(this.tokenField);
                } else {
                    this.tokenField = null;
                }

                submitButton = parentForm.find('button:not([type]), [type=submit]');

                if (submitButton.length) {
                    submitButton.prop('disabled', false);
                }
            },

            /**
             * Mark only this component's own checkbox.
             *
             * @inheritdoc
             */
            validateReCaptcha: function (state) {
                if (!this.isTurnstile()) {
                    return this._super(state);
                }

                if (!this.getIsInvisibleRecaptcha()) {
                    return $('#' + this.getReCaptchaId() + '-wrapper')
                        .find('input[type=checkbox].mageos-turnstile-required')
                        .prop('checked', state);
                }
            },

            /**
             * @returns {String} current token, empty when none or expired
             */
            turnstileGetToken: function () {
                var token;

                if (this.turnstileWidgetId === undefined) {
                    return '';
                }
                token = window.turnstile.getResponse(this.turnstileWidgetId);

                return token && !window.turnstile.isExpired(this.turnstileWidgetId) ? token : '';
            },

            /**
             * Obtain a new token: the callback receives it.
             */
            turnstileExecute: function () {
                if (this.turnstileWidgetId === undefined) {
                    return;
                }
                window.turnstile.reset(this.turnstileWidgetId);

                if (this.getIsInvisibleRecaptcha()) {
                    window.turnstile.execute(this.turnstileElement);
                }
            },

            /**
             * Drop the current token and start a new challenge (managed mode re-runs on its own).
             */
            turnstileReset: function () {
                if (this.turnstileWidgetId === undefined) {
                    return;
                }
                this.turnstileInvalidate();
                window.turnstile.reset(this.turnstileWidgetId);
            },

            /**
             * Forget the token held by the form.
             */
            turnstileInvalidate: function () {
                this.validateReCaptcha(false);

                if (this.tokenField) {
                    this.tokenField.value = '';
                }
            },

            /**
             * @inheritdoc
             */
            destroy: function () {
                if (this.isTurnstile() && this.turnstileWidgetId !== undefined) {
                    window.turnstile.remove(this.turnstileWidgetId);
                    turnstileApi.unregister(this.getReCaptchaId());
                    this.turnstileWidgetId = undefined;
                }

                return this._super();
            }
        });
    };
});
