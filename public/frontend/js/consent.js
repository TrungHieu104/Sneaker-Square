// The data collection notice: shown until the visitor chooses, and reopened
// from the footer to change that choice.
(function () {
    const box = document.getElementById('data-consent');
    if (!box) {
        return;
    }

    const form = box.querySelector('form');
    const prefs = box.querySelector('[data-consent-prefs]');
    const first = box.querySelector('[data-consent-first]');
    const save = box.querySelector('[data-consent-save]');
    const more = box.querySelector('[data-consent-more]');
    const toggle = form.querySelector('input[name="analytics"]');
    const prefix = box.dataset.version + '.';

    const choice = () => {
        const match = document.cookie.match(new RegExp('(?:^|; )' + box.dataset.cookie + '=([^;]*)'));
        const value = match ? decodeURIComponent(match[1]) : '';
        // A choice made under older wording no longer counts.
        return value.startsWith(prefix) ? value : null;
    };

    const showPrefs = (on) => {
        prefs.hidden = !on;
        save.hidden = !on;
        first.hidden = on;
        more.setAttribute('aria-expanded', String(on));
    };

    const open = (withPrefs) => {
        toggle.checked = choice() === prefix + '1';
        showPrefs(withPrefs);
        box.hidden = false;
    };

    if (choice() === null) {
        open(false);
    }

    more.addEventListener('click', () => {
        showPrefs(true);
        toggle.focus();
    });

    document.querySelectorAll('[data-consent-open]').forEach((link) => link.addEventListener('click', (event) => {
        event.preventDefault();
        open(true);
        toggle.focus();
    }));

    // Closing without choosing is only for someone who already has a choice.
    box.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && choice() !== null) {
            box.hidden = true;
        }
    });

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        const button = event.submitter;
        const data = new FormData(form);
        data.set('choice', button ? button.value : 'necessary');

        fetch(form.action, { method: 'POST', body: data, credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then((response) => {
                if (!response.ok) {
                    throw new Error(String(response.status));
                }
                box.hidden = true;
            })
            .catch(() => {
                // Post the form itself, which comes back to this page.
                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = 'choice';
                hidden.value = data.get('choice');
                form.appendChild(hidden);
                HTMLFormElement.prototype.submit.call(form);
            });
    });
})();
