/**
 * Tests that a refused order cannot be tried again before the new total is shown.
 *
 * Run with: node --test Test/Js/*.test.js
 */
'use strict';

const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const MIXIN = path.join(__dirname, '../../view/frontend/web/js/model/refresh-total-mixin.js');

/** As much of jQuery's Deferred as the mixin and the payment methods use; callbacks run at once, as in jQuery. */
function Deferred() {
    const callbacks = {resolved: [], rejected: []};
    let state = 'pending', args;
    const settle = (next) => function (context, values) {
        if (state === 'pending') {
            state = next;
            args = Array.from(values || []);
            callbacks[next].forEach((callback) => callback.apply(context, args));
        }
        return deferred;
    };
    const on = (when) => (callback) => {
        state === when ? callback.apply(null, args) : callbacks[when].push(callback);
        return deferred;
    };
    const deferred = {
        state: () => state,
        promise: () => deferred,
        done: on('resolved'),
        fail: on('rejected'),
        resolveWith: settle('resolved'),
        rejectWith: settle('rejected')
    };
    return deferred;
}

/** The checkout with this amount paid, and the order request that the customer has just sent. */
function placeOrder(amount) {
    const checkout = {order: Deferred(), totals: null, loader: 0, redirect: null};
    const modules = {
        'jquery': {Deferred},
        'mage/url': {build: (route) => 'https://shop.test/' + route},
        'mage/utils/wrapper': {wrap: (target, wrapper) => (...args) => wrapper(target, ...args)},
        'Magento_Checkout/js/action/get-totals': (callbacks, deferred) => { checkout.totals = deferred; },
        'Magento_Checkout/js/model/full-screen-loader': {
            startLoader: () => checkout.loader++,
            stopLoader: () => checkout.loader--
        },
        'Magento_Checkout/js/model/totals': {
            getSegment: (code) => code === 'giftcard' && amount !== null ? {value: amount} : null
        }
    };
    let mixin;

    vm.runInNewContext(fs.readFileSync(MIXIN, 'utf8'), {
        define: (names, factory) => { mixin = factory(...names.map((name) => modules[name])); },
        window: {location: {replace: (url) => { checkout.redirect = url; }}}
    });
    checkout.result = mixin((...args) => {
        checkout.sent = args;
        return checkout.order;
    })('payment', 'messages');
    return checkout;
}

test('a refused order fails only once the new total is shown', () => {
    const checkout = placeOrder(-50);
    let refusal;

    checkout.result.fail((response) => { refusal = response; });
    assert.deepStrictEqual(checkout.sent, ['payment', 'messages']);
    checkout.order.rejectWith(null, ['refused']);
    assert.strictEqual(checkout.result.state(), 'pending', 'Place Order stays disabled while totals are loading');
    assert.strictEqual(checkout.loader, 1);

    checkout.totals.resolveWith(null);
    assert.strictEqual(refusal, 'refused');
    assert.strictEqual(checkout.loader, 0);
});

test('the customer is sent to the cart when the new total cannot be read', () => {
    const checkout = placeOrder(-50);

    checkout.order.rejectWith(null, ['refused']);
    checkout.totals.rejectWith(null);
    assert.strictEqual(checkout.result.state(), 'pending');
    assert.strictEqual(checkout.redirect, 'https://shop.test/checkout/cart');
});

test('a placed order goes on at once', () => {
    const checkout = placeOrder(-50);

    checkout.order.resolveWith(null, [42]);
    assert.strictEqual(checkout.result.state(), 'resolved');
    assert.strictEqual(checkout.totals, null);
});

test('a cart without gift cards is left to core', () => {
    [null, 0].forEach((amount) => {
        const checkout = placeOrder(amount);

        assert.strictEqual(checkout.result, checkout.order);
    });
});
