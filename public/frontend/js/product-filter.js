// Price slider of the product filter column: it fills the form's hidden
// min_price and max_price, leaving either one out at the end of the track.
(function () {
    const form = document.getElementById('pf-price-form');
    const track = form && form.querySelector('[data-price-slider]');
    if (!track || typeof noUiSlider === 'undefined') {
        return;
    }

    const ceiling = Number(track.dataset.max);
    const step = Number(track.dataset.step);
    const minInput = form.querySelector('[data-price-input="min"]');
    const maxInput = form.querySelector('[data-price-input="max"]');
    const fromLabel = form.querySelector('[data-price-from]');
    const toLabel = form.querySelector('[data-price-to]');
    const vnd = (amount) => Math.round(amount).toLocaleString('vi-VN') + ' đ';

    // Most shoes cost under five million: that stretch gets three quarters of
    // the track, so a few dear pairs do not squeeze it into a sliver.
    const knee = 5000000;
    const range = ceiling > knee
        ? { min: [0, step], '75%': [knee, step * 10], max: [ceiling] }
        : { min: [0, step], max: [ceiling] };

    noUiSlider.create(track, {
        start: [Number(minInput.value) || 0, Math.min(Number(maxInput.value) || ceiling, ceiling)],
        connect: true,
        range: range,
    });

    track.noUiSlider.on('update', function (values) {
        const from = Math.round(Number(values[0]));
        const to = Math.round(Number(values[1]));
        fromLabel.textContent = vnd(from);
        toLabel.textContent = vnd(to);
        minInput.value = from > 0 ? from : '';
        maxInput.value = to < ceiling ? to : '';
    });

    // Leave empty fields out of the address rather than sending "min_price=".
    const inputs = form.querySelectorAll('input');
    form.addEventListener('submit', function () {
        inputs.forEach(function (input) {
            input.disabled = input.value === '';
        });
    });
    // Coming back with the browser's back button restores the page as it was
    // left, fields disabled included.
    window.addEventListener('pageshow', function () {
        inputs.forEach(function (input) {
            input.disabled = false;
        });
    });
})();
