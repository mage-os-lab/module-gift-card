/**
 * Keeps the customer from ordering again before the new total is on the screen.
 *
 * A refused order may mean that the gift cards now pay less (Plugin/CheckBalance.php). The payment methods enable
 * "Place Order" again as soon as the action fails, so the failure is passed on only once the totals are read again.
 */
define([
    'jquery',
    'mage/url',
    'mage/utils/wrapper',
    'Magento_Checkout/js/action/get-totals',
    'Magento_Checkout/js/model/full-screen-loader',
    'Magento_Checkout/js/model/totals'
], function ($, urlBuilder, wrapper, getTotalsAction, fullScreenLoader, totals) {
    'use strict';

    return function (action) {
        return wrapper.wrap(action, function (originalAction) {
            var args = Array.prototype.slice.call(arguments, 1),
                request = originalAction.apply(null, args),
                segment = totals.getSegment('giftcard'),
                result = $.Deferred();

            if (!segment || parseFloat(segment.value) === 0) {
                return request;
            }

            request.done(function () {
                result.resolveWith(this, arguments);
            }).fail(function () {
                var context = this,
                    response = arguments,
                    refreshed = $.Deferred();

                // also covers the other payment methods, each with a button of its own
                fullScreenLoader.startLoader();
                getTotalsAction([], refreshed);
                refreshed.done(function () {
                    fullScreenLoader.stopLoader();
                    result.rejectWith(context, response);
                }).fail(function () {
                    // the total is not known: the cart page shows it
                    window.location.replace(urlBuilder.build('checkout/cart'));
                });
            });

            return result.promise();
        });
    };
});
