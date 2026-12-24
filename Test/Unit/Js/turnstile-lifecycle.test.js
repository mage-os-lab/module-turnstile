/** Run with node --test Test/Unit/Js/turnstile-lifecycle.test.js; no Magento installation needed. */
'use strict';
const assert = require('node:assert/strict');
const {test} = require('node:test');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = path.resolve(__dirname, '../../..');

function deferred() {
    let state = 'pending', value;
    const done = [], fail = [];
    const result = {
        state: () => state,
        promise: () => result,
        done(fn) { if (state === 'resolved') { fn(value); } else { done.push(fn); } return result; },
        fail(fn) { if (state === 'rejected') { fn(value); } else { fail.push(fn); } return result; },
        always(fn) { return result.done(fn).fail(fn); },
        resolve(v) { if (state === 'pending') { state = 'resolved'; value = v; done.forEach(fn => fn(v)); } return result; },
        reject(v) { if (state === 'pending') { state = 'rejected'; value = v; fail.forEach(fn => fn(v)); } return result; }
    };
    return result;
}
function amd(file, dependencies, globals = {}) {
    let exported;
    vm.runInNewContext(fs.readFileSync(path.join(root, file), 'utf8'), {
        define: (names, factory) => { exported = factory(...dependencies); }, ...globals
    }, {filename: file});
    return exported;
}
function acquisition(invisible = true) {
    const registry = {tokens: {}, triggers: {}, _listeners: {}, _isInvisibleType: {},
        removeListener(id) { delete this._listeners[id]; }};
    let paymentChanged;
    const quote = {paymentMethod: {subscribe(fn) { paymentChanged = fn; return {dispose() {}}; }}};
    const methods = amd('view/frontend/web/js/webapiReCaptcha-mixin.js', [{}, registry, quote, x => x, {addSuccessMessage() {}}],
        {window: {clearTimeout() {}}})({extend: x => x});
    const component = Object.assign({
        isTurnstile: () => true,
        getReCaptchaId: () => 'captcha',
        getIsInvisibleRecaptcha: () => invisible,
        turnstileGetToken() { return this.token || ''; },
        turnstileExecute() { this.executed = true; },
        turnstileReset() { this.token = ''; },
        turnstileStartDeadline() {},
        turnstileFail() { if (this.turnstileReject) { this.turnstileReject(); } this.failed = true; }
    }, methods);
    component.initParentForm();
    return {component, registry, paymentChanged: () => paymentChanged()};
}

test('loader rejects a failed download, retries, and reuses a native API', () => {
    let script;
    const timers = new Map();
    const window = {
        setTimeout(fn) { timers.set('timeout', fn); return 'timeout'; },
        clearTimeout(id) { timers.delete(id); },
        setInterval(fn) { timers.set('poll', fn); return 'poll'; },
        clearInterval(id) { timers.delete(id); }
    };
    const document = {
        querySelector: () => script,
        createElement() { return {events: {}, addEventListener(name, fn) { this.events[name] = fn; },
            removeEventListener(name) { delete this.events[name]; }, remove() { script = null; }}; },
        head: {appendChild(element) { script = element; element.parentNode = this; }}
    };
    const api = amd('view/base/web/js/turnstile.js', [{Deferred: deferred}], {window, document});
    const first = api.load();
    script.events.error();
    assert.equal(first.state(), 'rejected');
    const retry = api.load();
    assert.equal(retry.state(), 'pending');
    window.turnstile = {render() {}};
    timers.get('poll')();
    assert.equal(retry.state(), 'resolved');
    assert.equal(api.load().state(), 'resolved');
});

test('loader times out an existing script without injecting a duplicate', () => {
    let timeout, appended = 0;
    const script = {addEventListener() {}, removeEventListener() {}, remove() {}, parentNode: {}};
    const api = amd('view/base/web/js/turnstile.js', [{Deferred: deferred}], {
        window: {setTimeout(fn) { timeout = fn; }, clearTimeout() {}, setInterval() {}, clearInterval() {}},
        document: {querySelector: () => script, head: {appendChild() { appended++; }}}
    });
    const request = api.load();
    timeout();
    assert.equal(request.state(), 'rejected');
    assert.equal(appended, 0);
});

test('execute acquisition delivers once and rejects the previous request', () => {
    const {component, registry} = acquisition();
    let rejected = 0, delivered = 0;
    component.turnstileRequestToken(() => { throw Error('stale listener'); }, () => rejected++);
    component.turnstileRequestToken(() => delivered++, () => rejected++);
    const current = component.turnstileRequestId;
    component.turnstileDeliver('old', current - 1);
    assert.equal(delivered, 0);
    component.reCaptchaCallback('fresh');
    component.reCaptchaCallback('late');
    assert.equal(rejected, 1);
    assert.equal(delivered, 1);
    assert.equal(component.turnstilePending, false);
    assert.equal(registry._listeners.captcha, undefined);
});

test('managed completion rejects the click and requires another click', () => {
    const {component} = acquisition(false);
    let rejected = 0, delivered = 0;
    component.turnstileRequestToken(() => delivered++, () => rejected++, false);
    component.reCaptchaCallback('solved');
    assert.equal(rejected, 1);
    assert.equal(delivered, 0);
    component.token = 'solved';
    component.turnstileRequestToken(() => delivered++, () => rejected++, false);
    assert.equal(delivered, 1);
});

test('payment switch settles pending acquisition and removes its listener', () => {
    const {component, registry, paymentChanged} = acquisition();
    let rejected = false;
    registry._listeners.captcha = () => {};
    component.turnstileRequestToken(() => {}, () => { rejected = true; });
    paymentChanged();
    assert.equal(rejected, true);
    assert.equal(registry._listeners.captcha, undefined);
    assert.equal(component.turnstilePending, false);
});

test('auto-trigger keeps a usable trigger and unconsumed token for a later listener', () => {
    const {component, registry} = acquisition();
    component.autoTrigger = true;
    component.initParentForm();
    component.token = 'prefetched';
    component.reCaptchaCallback('prefetched');
    let delivered;
    registry.triggers.captcha(token => { delivered = token; });
    assert.equal(delivered, 'prefetched');
});

test('coupon waits for acquisition and clears its cached token after request settlement', () => {
    let acquire, calls = 0;
    const trigger = (resolve) => { acquire = resolve; };
    trigger.turnstile = true;
    const registry = {triggers: {'recaptcha-checkout-coupon-apply': trigger}};
    const network = deferred();
    const action = () => { calls++; assert.equal(trigger.couponToken, 'fresh'); return network; };
    action.registerDataModifier = () => {};
    const apply = amd('view/frontend/web/js/coupon-action-mixin.js',
        [{Deferred: deferred, extend: Object.assign}, registry])(action);
    const request = apply('SAVE');
    assert.equal(calls, 0);
    assert.equal(request.state(), 'pending');
    acquire('fresh');
    assert.equal(calls, 1);
    network.reject();
    assert.equal(request.state(), 'rejected');
    assert.equal(trigger.couponToken, '');
    assert.equal(apply.registerDataModifier, action.registerDataModifier);
});

test('native callbacks from a removed widget cannot settle or invalidate its replacement', () => {
    const callbacks = [], element = {};
    const chain = {0: element, closest() { return this; }, hasClass: () => true, find() { return this; },
        prop() { return this; }, data() { return this; }};
    const methods = amd('view/frontend/web/js/reCaptcha-mixin.js', [() => chain, {}, {}, x => x,
        {options: (settings, options) => options}], {
        window: {turnstile: {render(target, options) { callbacks.push(options); return callbacks.length; }}}
    })({extend: x => x});
    let delivered = 0, invalidated = 0;
    const component = Object.assign({turnstileElement: element, settings: {},
        reCaptchaCallback() { delivered++; }, validateReCaptcha() {}, turnstileClearError() {},
        turnstileInvalidate() { invalidated++; }}, {turnstileRender: methods.turnstileRender});
    component.turnstileRender();
    component.turnstileRender();
    callbacks[0].callback('stale');
    callbacks[0]['error-callback']();
    assert.equal(delivered, 0);
    assert.equal(invalidated, 0);
    callbacks[1].callback('current');
    assert.equal(delivered, 1);
    assert.equal(component.turnstileToken, 'current');
});


function checkout(invisible = true, nativeApi = true, storefront = false) {
    const timers = new Map(), scripts = [], messages = [], inlineMessages = [], callbacks = [];
    let script, allowed = true, spinning = false, calls = 0, token = '', disabled = false, posts = 0;
    const events = {submit: []};
    const registry = {tokens: {}, triggers: {}, _listeners: {}, _isInvisibleType: {},
        addListener(id, fn) { this._listeners[id] = fn; },
        removeListener(id) { delete this._listeners[id]; }};
    const element = {}, input = {value: ''};
    const chain = {0: element, length: 1,
        last() { return this; }, first() { return this; },
        attr(name, value) { if (name === 'disabled') { disabled = value; return this; } return 'captcha'; },
        closest() { return this; }, parents() { return this; }, find() { return this; },
        hasClass: () => !storefront,
        prop(name, value) { if (name === 'disabled') { disabled = value; } return this; },
        on(name, fn) { events.submit.push(fn); return this; }, append() {},
        submit() { posts++; }, data() { return undefined; },
        removeData() {}, remove() {}};
    const box = () => ({
        text(value) { this.content = value; return this; },
        append(child) { this.content = child.content; return this; },
        insertBefore(target) { inlineMessages.push([target, this.content]); this.entry = inlineMessages.at(-1); return this; },
        remove() { inlineMessages.splice(inlineMessages.indexOf(this.entry), 1); return this; }
    });
    const $ = selector => {
        if (typeof selector === 'string' && selector.startsWith('<div')) { return box(); }
        return typeof selector === 'string' && selector.startsWith('<input') ? {0: input} : chain;
    };
    $._data = () => events;
    $.each = (items, callback) => Object.entries(items).forEach(([id, widget]) => callback(id, widget));
    $.Deferred = deferred;
    $.extend = Object.assign;
    const window = {
        setTimeout(fn, ms) { const id = {}; timers.set(id, {fn, ms}); return id; },
        clearTimeout(id) { timers.delete(id); },
        setInterval(fn, ms) { const id = {}; timers.set(id, {fn, ms}); return id; },
        clearInterval(id) { timers.delete(id); }
    };
    const native = {render(target, options) { callbacks.push(options); return callbacks.length; },
        remove() { token = ''; }, reset() { token = ''; }, execute() {},
        getResponse: () => token, isExpired: () => false};
    if (nativeApi) { window.turnstile = native; }
    const document = {documentElement: {contains: () => true}, querySelector: () => script,
        createElement() { return {events: {}, addEventListener(name, fn) { this.events[name] = fn; },
            removeEventListener(name) { delete this.events[name]; }, remove() { script = null; }}; },
        head: {appendChild(element) { script = element; element.parentNode = this; scripts.push(element); }}};
    const api = amd('view/base/web/js/turnstile.js', [$], {window, document});
    const messageList = {addErrorMessage(message) { messages.push(message.message); },
        addSuccessMessage(message) { messages.push(message.message); }};
    const rendering = amd('view/frontend/web/js/reCaptcha-mixin.js', [$,
        {utils: {domNodeDisposal: {addDisposeCallback() {}}}}, messageList, x => x, api],
    {window})({extend: x => x});
    const acquisition = amd('view/frontend/web/js/webapiReCaptcha-mixin.js', [$, registry,
        {paymentMethod: {subscribe() { return {dispose() {}}; }}}, x => x, messageList],
    {window})({extend: x => x});
    const component = Object.assign({}, rendering, storefront ? {} : acquisition, {
        _super(value) {
            if (invisible) { input.value = value; disabled = false; posts++; }
        },
        settings: {invisible, rendering: {provider: 'mageos_turnstile'}},
        template: storefront ? 'MageOS_Turnstile/turnstile' : 'MageOS_Turnstile/turnstile-checkout',
        getReCaptchaId: () => 'captcha', getIsInvisibleRecaptcha: () => invisible
    });
    component.initCaptcha();
    const network = deferred();
    const action = (url, payload) => {
        calls++;
        assert.equal(payload.xReCaptchaValue, 'fresh');
        return network;
    };
    const wrapper = {wrap(original, fn) { return function (...args) { return fn(original, ...args); }; }};
    const coreMixin = amd('Test/Unit/Js/fixtures/place-order-core.js', [$, wrapper, registry]);
    const turnstileMixin = amd('view/frontend/web/js/place-order-mixin.js', [$, registry,
        {stopLoader() { spinning = false; }}]);
    const placeOrder = turnstileMixin(coreMixin(action));
    return {component, registry, scripts, messages, inlineMessages, callbacks, network, input,
        submit() {
            let prevented = false;
            events.submit[0]({preventDefault() { prevented = true; }, stopImmediatePropagation() {}});
            if (!prevented) { posts++; }
            return prevented;
        },
        disabled: () => disabled, posts: () => posts,
        resetMessages() { api.resetAll(); },
        click() {
            assert.equal(allowed, true);
            allowed = false;
            spinning = true;
            return placeOrder('/orders', {}, {}).fail(() => { allowed = true; });
        },
        allowed: () => allowed, spinning: () => spinning, calls: () => calls,
        failScript() { script.events.error(); },
        loadScript() { window.turnstile = native; window.mageosTurnstileOnload(); },
        solve() { token = 'fresh'; callbacks.at(-1).callback(token); },
        deadline(ms) {
            const entries = [...timers.values()].filter(timer => timer.ms === ms);
            assert.ok(entries.length);
            entries.forEach(timer => timer.fn());
        }
    };
}

test('both checkout targets apply core before Turnstile in either config merge order', () => {
    let config;
    vm.runInNewContext(fs.readFileSync(path.join(root, 'view/frontend/requirejs-config.js'), 'utf8'), {
        set config(value) { config = value; }, get config() { return config; }
    });
    for (const target of ['Magento_Checkout/js/model/place-order',
        'Magento_PurchaseOrder/js/model/place-order-purchase-quote']) {
        const core = {'Magento_ReCaptchaCheckout/js/model/place-order-mixin': true};
        const ours = config.config.mixins[target];
        for (const configs of [[core, ours], [ours, core]]) {
            assert.deepEqual(Object.keys(Object.assign({}, ...configs)), [
                'Magento_ReCaptchaCheckout/js/model/place-order-mixin',
                'MageOS_Turnstile/js/place-order-mixin'
            ]);
        }
    }
    assert.equal(config.config.mixins['Magento_ReCaptchaCheckout/js/model/place-order-mixin'], undefined);
});

for (const failure of ['error-callback', 'timeout-callback', 'messages reset', 'deadline']) {
    test(`pending checkout ${failure} rejects, enables another click and stops the spinner`, () => {
        const env = checkout();
        const request = env.click();
        assert.equal(request.state(), 'pending');
        assert.equal(env.allowed(), false);
        if (failure === 'messages reset') {
            env.resetMessages();
        } else if (failure === 'deadline') {
            env.deadline(120000);
        } else {
            env.callbacks.at(-1)[failure]();
        }
        assert.equal(request.state(), 'rejected');
        assert.equal(env.allowed(), true);
        assert.equal(env.spinning(), false);
        assert.equal(env.calls(), 0);
        assert.equal(env.registry._listeners.captcha, undefined);
        const retry = env.click();
        env.solve();
        assert.equal(env.calls(), 1);
        assert.equal(retry.state(), 'pending');
        assert.equal(env.spinning(), true);
        env.network.resolve();
        assert.equal(retry.state(), 'resolved');
    });
}

test('managed late solve enables the second click and retains its token for one order', () => {
    const env = checkout(false);
    const first = env.click();
    env.solve();
    assert.equal(first.state(), 'rejected');
    assert.equal(env.calls(), 0);
    assert.equal(env.allowed(), true);
    assert.equal(env.spinning(), false);
    assert.ok(env.messages.includes('Verification complete, place the order again.'));
    const second = env.click();
    assert.equal(env.calls(), 1);
    env.network.resolve();
    assert.equal(second.state(), 'resolved');
});

for (const failure of ['download error', 'load deadline']) {
    test(`checkout retries api.js on the same page after ${failure}`, () => {
        const env = checkout(true, false);
        const firstScript = env.scripts[0];
        const first = env.click();
        assert.equal(env.scripts.length, 1);
        if (failure === 'download error') { env.failScript(); } else { env.deadline(15000); }
        assert.equal(first.state(), 'rejected');
        assert.equal(env.allowed(), true);
        assert.equal(env.spinning(), false);
        assert.equal(env.calls(), 0);
        const retry = env.click();
        assert.equal(env.scripts.length, 2);
        assert.notEqual(env.scripts[1], firstScript);
        assert.equal(retry.state(), 'pending');
        env.loadScript();
        env.solve();
        assert.equal(env.calls(), 1);
        env.network.resolve();
        assert.equal(retry.state(), 'resolved');
    });
}

test('Google and absent widgets retain the already mixed core action', () => {
    for (const trigger of [undefined, () => {}]) {
        const registry = {triggers: {captcha: trigger}};
        const $ = () => ({last() { return this; }, attr: () => 'captcha'});
        $.Deferred = deferred;
    $.extend = Object.assign;
        const mixin = amd('view/frontend/web/js/place-order-mixin.js', [$, registry, {}]);
        const expected = {};
        const context = {};
        const action = mixin(function (...args) {
            assert.equal(this, context);
            assert.deepEqual(args, ['/orders', {}, {}]);
            return expected;
        });
        assert.equal(action.call(context, '/orders', {}, {}), expected);
    }
});

for (const invisible of [true, false]) {
    test(`contact ${invisible ? 'execute' : 'managed'} submit retries a failed script without posting unverified`, () => {
        const env = checkout(invisible, false, true);
        const failed = [['#captcha-wrapper', 'Verification failed. Please try again.']];
        env.failScript();
        assert.deepEqual(env.inlineMessages, [], 'no message before the shopper submits');
        assert.equal(env.disabled(), false);
        assert.equal(env.submit(), true);
        assert.equal(env.posts(), 0);
        assert.equal(env.scripts.length, 2);
        env.failScript();
        assert.deepEqual(env.inlineMessages, failed);
        assert.deepEqual(env.messages, []);
        assert.equal(env.disabled(), false);
        assert.equal(env.submit(), true);
        assert.equal(env.scripts.length, 3);
        env.failScript();
        assert.deepEqual(env.inlineMessages, failed, 'a second failure replaces the message');
        assert.equal(env.submit(), true);
        env.loadScript();
        env.solve();
        assert.deepEqual(env.inlineMessages, []);
        assert.equal(env.disabled(), false);
        if (invisible) {
            assert.equal(env.posts(), 1);
        } else {
            assert.equal(env.posts(), 0);
            assert.equal(env.submit(), false);
            assert.equal(env.posts(), 1);
        }
    });
}

test('an unrelated message resets only widgets whose token was submitted', () => {
    const env = checkout(false, true, true);
    env.solve();
    env.resetMessages();
    assert.equal(env.callbacks.length, 1);
    assert.equal(env.submit(), false);
    env.resetMessages();
    assert.equal(env.callbacks.length, 2);
    env.resetMessages();
    assert.equal(env.callbacks.length, 2);
});
