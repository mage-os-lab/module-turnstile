/**
 * Turnstile lifecycle for Magento_ReCaptchaFrontendUi/js/reCaptcha. Instances whose UI config is not
 * Turnstile keep the original Google behaviour through _super().
 */
define([
    'jquery',
    'ko',
    'Magento_Ui/js/model/messageList',
    'mage/translate',
    'MageOS_Turnstile/js/turnstile'
], function ($, ko, messageList, $t, turnstileApi) {
    'use strict';

    var CHECKOUT_TEMPLATE = 'MageOS_Turnstile/turnstile-checkout',
        TEMPLATES = {
            'Magento_ReCaptchaFrontendUi/reCaptcha': 'MageOS_Turnstile/turnstile',
            'Magento_ReCaptchaCheckout/reCaptcha': CHECKOUT_TEMPLATE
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

                turnstileApi.load().fail(this.turnstileFail.bind(this));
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
                window.setTimeout(function () {
                    self.initCaptcha();
                }, 0);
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

                $wrapper = $('#' + this.getReCaptchaId() + '-wrapper');
                $element = $wrapper.find('.g-recaptcha').first();

                if (!$element.length) {
                    return;
                }

                if ($element.data('turnstileWidget') !== undefined ||
                    this.captchaInitialized && this.turnstileElement === $element[0]) {
                    return;
                }
                if (this.turnstileElement) {
                    this.turnstileDispose();
                }
                turnstileApi.register(this.getReCaptchaId(), this);
                this.captchaInitialized = true;
                $element.attr('id', this.getReCaptchaId());
                this.turnstileElement = $element[0];
                ko.utils.domNodeDisposal.addDisposeCallback($element[0], function () {
                    if (self.turnstileElement === $element[0]) {
                        self.turnstileDispose();
                    }
                });
                this.turnstileEventNamespace = '.mageosTurnstile' + this.getReCaptchaId().replace(/[^a-z0-9]/gi, '');
                this.initParentForm($wrapper.parents('form'), this.turnstileWidgetId);
                this.turnstileReady();
            },

            turnstileReady: function (callback) {
                var self = this,
                    element = this.turnstileElement;

                turnstileApi.load().done(function () {
                    if (!element || self.turnstileElement !== element) {
                        return;
                    }
                    try {
                        if (self.turnstileWidgetId === undefined) {
                            self.turnstileRender();
                        }
                        if (callback) {
                            callback();
                        }
                    } catch (error) {
                        self.turnstileFail();
                    }
                }).fail(function () {
                    if (self.turnstileElement === element) {
                        self.turnstileFail();
                    }
                });
            },

            turnstileRender: function () {
                var self = this,
                    $element = $(this.turnstileElement),
                    $wrapper = $element.closest('[id$="-wrapper"]'),
                    generation = this.turnstileGeneration = (this.turnstileGeneration || 0) + 1;

                this.turnstileWidgetId = window.turnstile.render(this.turnstileElement, turnstileApi.options(
                    this.settings,
                    {
                        callback: function (token) {
                            if (self.turnstileElement !== $element[0] || generation !== self.turnstileGeneration) {
                                return;
                            }
                            if ($wrapper.hasClass('recaptcha-checkout-place-order')) {
                                $element.find('[name="g-recaptcha-response"]').prop('disabled', true);
                            }
                            self.turnstileToken = token;
                            self.turnstileSubmitted = false;
                            self.turnstileClearError();
                            self.reCaptchaCallback(token);
                            self.validateReCaptcha(true);
                        },
                        'expired-callback': function () {
                            if (generation === self.turnstileGeneration) {
                                self.turnstileInvalidate();
                            }
                        },
                        'timeout-callback': function () {
                            if (generation === self.turnstileGeneration) {
                                self.turnstileInvalidate();
                            }
                        },
                        'error-callback': function () {
                            if (generation === self.turnstileGeneration) {
                                self.turnstileInvalidate();
                            }
                        }
                    }
                ));
                $element.data('turnstileWidget', this.turnstileWidgetId);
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

                this.tokenField = null;
                this.$parentForm = parentForm;
                if (parentForm.length > 0) {
                    if (this.getIsInvisibleRecaptcha()) {
                        this.tokenField = $('<input type="text" name="token" style="display: none">')[0];
                        parentForm.append(this.tokenField);
                    }
                    parentForm.on('submit' + this.turnstileEventNamespace, function (event) {
                        if (self.turnstileWidgetId === undefined || (self.tokenField && !self.tokenField.value)) {
                            self.$parentForm.find('button:not([type]), [type=submit]').attr('disabled', true);
                            self.turnstileStartDeadline();
                            self.turnstileExecute();
                            event.preventDefault();
                            event.stopImmediatePropagation();
                        } else if (self.turnstileToken) {
                            self.turnstileSubmitted = true;
                        }
                    });

                    // Run before knockout submit bindings, as the core component does.
                    listeners = $._data(parentForm[0], 'events').submit;
                    listeners.unshift(listeners.pop());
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
                        .find('input[type=checkbox].mageos-turnstile-required, input[type=checkbox].required-captcha')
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
                token = this.turnstileToken && window.turnstile.getResponse(this.turnstileWidgetId);

                return token && !window.turnstile.isExpired(this.turnstileWidgetId) ? token : '';
            },

            /**
             * Obtain a new token: the callback receives it.
             */
            turnstileExecute: function () {
                var self = this;

                this.turnstileReady(function () {
                    self.turnstileToken = '';
                    try {
                        window.turnstile.remove(self.turnstileWidgetId);
                        self.turnstileRender();
                        if (self.getIsInvisibleRecaptcha()) {
                            window.turnstile.execute(self.turnstileElement);
                        }
                    } catch (error) {
                        self.turnstileFail();
                    }
                });
            },

            /**
             * Drop the current token and start a new challenge (managed mode re-runs on its own).
             */
            turnstileReset: function () {
                this.turnstileInvalidate();
                if (this.turnstileWidgetId === undefined) {
                    return;
                }
                try {
                    window.turnstile.reset(this.turnstileWidgetId);
                    window.turnstile.remove(this.turnstileWidgetId);
                    this.turnstileRender();
                } catch (error) {
                    this.turnstileDispose();
                }
            },

            /**
             * Forget the token held by the form.
             */
            turnstileInvalidate: function () {
                this.turnstileToken = '';
                this.turnstileSubmitted = false;
                if (this.turnstilePending || this.turnstileDeadline) {
                    this.turnstileFail();
                }
                this.validateReCaptcha(false);

                if (this.tokenField) {
                    this.tokenField.value = '';
                }
            },

            reCaptchaCallback: function (token) {
                if (this.isTurnstile()) {
                    window.clearTimeout(this.turnstileDeadline);
                    this.turnstileDeadline = null;
                    if (!this.getIsInvisibleRecaptcha() && this.$parentForm) {
                        this.$parentForm.find('button:not([type]), [type=submit]').prop('disabled', false);
                    }
                }
                return this._super(token);
            },

            turnstileStartDeadline: function () {
                window.clearTimeout(this.turnstileDeadline);
                this.turnstileDeadline = window.setTimeout(this.turnstileFail.bind(this), 120000);
            },

            turnstileFail: function (message) {
                var isAwaited = this.turnstilePending || this.turnstileDeadline;

                this.turnstileGeneration = (this.turnstileGeneration || 0) + 1;
                window.clearTimeout(this.turnstileDeadline);
                this.turnstileDeadline = null;
                this.turnstileToken = '';
                if (this.tokenField) {
                    this.tokenField.value = '';
                }
                if (this.turnstileReject) {
                    this.turnstileReject();
                }
                this.turnstilePending = false;
                $('#' + this.getReCaptchaId() + '-wrapper').closest('form').find('button:not([type]), [type=submit]')
                    .prop('disabled', false);
                message = typeof message === 'string' ? message : $t('Verification failed. Please try again.');
                if (this.template === CHECKOUT_TEMPLATE) {
                    messageList.addErrorMessage({message: message});
                } else if (isAwaited) {
                    this.turnstileShowError(message);
                }
            },

            /**
             * Show a message next to the widget: most pages with a form do not render messageList.
             *
             * @param {String} message
             */
            turnstileShowError: function (message) {
                this.turnstileClearError();
                this.$turnstileError = $(
                    '<div class="message message-error error mageos-turnstile-error" role="alert">'
                )
                    .append($('<div>').text(message))
                    .insertBefore('#' + this.getReCaptchaId() + '-wrapper');
            },

            turnstileClearError: function () {
                if (this.$turnstileError) {
                    this.$turnstileError.remove();
                    this.$turnstileError = null;
                }
            },

            turnstileDispose: function () {
                this.turnstileInvalidate();
                this.turnstileClearError();
                if (this.turnstileWidgetId !== undefined) {
                    try {
                        window.turnstile.remove(this.turnstileWidgetId);
                    } catch (error) {
                        // The API may already have removed a detached widget.
                    }
                }
                $(this.turnstileElement).removeData('turnstileWidget');
                if (this.$parentForm && this.turnstileEventNamespace) {
                    this.$parentForm.off(this.turnstileEventNamespace);
                }
                $(this.tokenField).remove();
                if (this.turnstileCleanup) {
                    this.turnstileCleanup();
                }
                turnstileApi.unregister(this.getReCaptchaId());
                this.turnstileWidgetId = undefined;
                this.turnstileElement = null;
                this.captchaInitialized = false;
            },

            destroy: function () {
                if (this.isTurnstile()) {
                    this.turnstileDispose();
                }
                return this._super();
            }
        });
    };
});
