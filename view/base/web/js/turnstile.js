/**
 * Cloudflare Turnstile loader, widget options and widget registry shared by the storefront and admin.
 * Independent of Google's loader, readiness event and registry.
 */
define(['jquery'], function ($) {
    'use strict';

    var PROVIDER = 'mageos_turnstile',
        ONLOAD_CALLBACK = 'mageosTurnstileOnload',
        SCRIPT_URL = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=' + ONLOAD_CALLBACK,
        ready = $.Deferred(),
        requested = false,
        widgets = {};

    /**
     * @returns {Boolean}
     */
    function isApiAvailable() {
        return !!(window.turnstile && typeof window.turnstile.render === 'function');
    }

    return {
        /**
         * @param {Object} settings - UI config of a captcha form
         * @returns {Boolean}
         */
        isTurnstile: function (settings) {
            return !!(settings && settings.rendering && settings.rendering.provider === PROVIDER);
        },

        /**
         * Load api.js once; resolves with window.turnstile.
         *
         * @returns {Object} promise
         */
        load: function () {
            var script;

            if (!requested) {
                requested = true;

                if (isApiAvailable()) {
                    ready.resolve(window.turnstile);
                } else {
                    window[ONLOAD_CALLBACK] = function () {
                        ready.resolve(window.turnstile);
                    };
                    script = document.createElement('script');
                    script.src = SCRIPT_URL;
                    script.async = true;
                    document.head.appendChild(script);
                }
            }

            return ready.promise();
        },

        /**
         * Turnstile render options from the UI config; only options Turnstile knows are passed.
         *
         * @param {Object} settings - UI config of a captcha form
         * @param {Object} callbacks
         * @returns {Object}
         */
        options: function (settings, callbacks) {
            var rendering = settings.rendering || {},
                options = {
                    sitekey: rendering.sitekey,
                    theme: rendering.theme || 'auto',
                    size: rendering.size || 'normal',
                    appearance: rendering.appearance || 'always',
                    language: rendering.language || 'auto',
                    'response-field-name': rendering['response-field-name'] || 'g-recaptcha-response'
                };

            if (rendering.action) {
                options.action = rendering.action;
            }

            if (settings.invisible) {
                options.execution = 'execute';
            }

            return $.extend(options, callbacks || {});
        },

        /**
         * @param {String} id - captcha id
         * @param {Object} widget - object with turnstileReset()
         */
        register: function (id, widget) {
            widgets[id] = widget;
        },

        /**
         * @param {String} id - captcha id
         */
        unregister: function (id) {
            delete widgets[id];
        },

        /**
         * Reset every rendered Turnstile widget.
         */
        resetAll: function () {
            $.each(widgets, function (id, widget) {
                widget.turnstileReset();
            });
        }
    };
});
