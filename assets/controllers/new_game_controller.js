import { Controller } from '@hotwired/stimulus';

/*
 * Shows one name field per chosen bot. Hidden fields are disabled, so they are not sent.
 */
export default class extends Controller {
    static targets = ['count', 'name'];

    connect() {
        this.showNames();
    }

    showNames() {
        const count = Number(this.countTarget.value);
        this.nameTargets.forEach((label, index) => {
            label.hidden = index >= count;
            label.querySelector('input').disabled = index >= count;
        });
    }
}
