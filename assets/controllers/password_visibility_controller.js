import { Controller } from '@hotwired/stimulus';

const EYE = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
const EYE_OFF = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.6 5.1A10.6 10.6 0 0 1 12 5c6.4 0 10 7 10 7a17.6 17.6 0 0 1-2.9 3.9M6.6 6.6C3.7 8.4 2 12 2 12s3.6 7 10 7a9.7 9.7 0 0 0 5.4-1.6"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/><path d="M2 2l20 20"/></svg>';

/*
 * Adds a button to every password field of the page that shows or hides the password.
 * It sits on <body>, so it runs again after every Turbo visit and on every form page.
 */
export default class extends Controller {
    connect() {
        this.element.querySelectorAll('input[type=password]').forEach((input) => this.enhance(input));
    }

    enhance(input) {
        if (input.closest('.password-field')) {
            return;
        }
        const wrapper = document.createElement('span');
        wrapper.className = 'password-field';
        input.replaceWith(wrapper);
        wrapper.append(input);

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'password-toggle';
        wrapper.append(button);
        this.show(input, button, false);

        button.addEventListener('click', () => {
            this.show(input, button, input.type === 'password');
            input.focus();
        });
        // The password is hidden again when the form is sent, so it is not visible after "back" in the browser.
        input.form?.addEventListener('submit', () => this.show(input, button, false));
    }

    show(input, button, visible) {
        input.type = visible ? 'text' : 'password';
        button.innerHTML = visible ? EYE_OFF : EYE;
        button.setAttribute('aria-pressed', visible ? 'true' : 'false');
        button.setAttribute('aria-label', visible ? 'Passwort verbergen' : 'Passwort anzeigen');
        button.title = visible ? 'Passwort verbergen' : 'Passwort anzeigen';
    }
}
