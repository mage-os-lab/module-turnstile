/**
 * Cloudflare Turnstile loader, widget options and widget registry shared by the storefront and admin.
 * Independent of Google's loader, readiness event and registry.
 */
define(['jquery'], function ($) {
    'use strict';

    var PROVIDER = 'mageos_turnstile',
        ONLOAD_CALLBACK = 'mageosTurnstileOnload',
        SCRIPT_URL = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=' + ONLOAD_CALLBACK,
        ready,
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
            var script, timer, poll, attempt;

            if (isApiAvailable()) {
                return $.Deferred().resolve(window.turnstile).promise();
            }
            if (requested) {
                return ready.promise();
            }
            requested = true;
            attempt = ready = $.Deferred();
            script = document.querySelector('script[src*="challenges.cloudflare.com/turnstile"]');

            function finish(failed) {
                if (attempt.state() !== 'pending') {
                    return;
                }
                window.clearTimeout(timer);
                window.clearInterval(poll);
                script.removeEventListener('error', fail);
                requested = false;
                if (failed) {
                    script.remove();
                    attempt.reject();
                } else {
                    attempt.resolve(window.turnstile);
                }
            }
            function fail() {
                finish(true);
            }
            window[ONLOAD_CALLBACK] = function () {
                if (isApiAvailable()) {
                    finish(false);
                }
            };
            if (!script) {
                script = document.createElement('script');
                script.src = SCRIPT_URL;
                script.async = true;
            }
            script.addEventListener('error', fail);
            timer = window.setTimeout(fail, 15000);
            poll = window.setInterval(window[ONLOAD_CALLBACK], 50);
            if (!script.parentNode) {
                document.head.appendChild(script);
            }
            return attempt.promise();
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
            if (widgets[id] && widgets[id] !== widget) {
                widgets[id].turnstileDispose();
            }
            widgets[id] = widget;
        },

        /**
         * @param {String} id - captcha id
         */
        unregister: function (id) {
            delete widgets[id];
        },

        /**
         * Reset the rendered widgets whose token was submitted or is being waited for.
         *
         * @param {HTMLElement} [form] - limit the reset to widgets of this form
         */
        resetAll: function (form) {
            $.each(widgets, function (id, widget) {
                if (!widget.turnstileElement || !document.documentElement.contains(widget.turnstileElement)) {
                    widget.turnstileDispose();
                } else if ((widget.turnstileSubmitted || widget.turnstilePending || widget.turnstileDeadline) &&
                    (!form || $(widget.turnstileElement).closest('form')[0] === form)) {
                    widget.turnstileReset();
                }
            });
        }
    };
});
