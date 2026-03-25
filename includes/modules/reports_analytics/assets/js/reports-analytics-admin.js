/**
 * Reports analytics admin helpers.
 */
(function () {
    'use strict';

    document.querySelectorAll('.subscriptionpro-revenue-heatmap__cell').forEach(function (cell) {
        const value = Number(cell.style.getPropertyValue('--subscriptionpro-heat-intensity') || 0);
        cell.setAttribute('title', 'Intensity: ' + value.toFixed(2));
    });
}());
