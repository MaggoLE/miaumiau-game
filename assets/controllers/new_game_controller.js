import { Controller } from '@hotwired/stimulus';

/*
 * Shows one name field per chosen bot, and the fields of the chosen match mode.
 * Hidden fields are disabled, so they are not sent.
 */
export default class extends Controller {
    static targets = ['count', 'name', 'modeField'];

    connect() {
        this.showNames();
        this.showModeFields();
    }

    showModeFields() {
        const mode = this.element.querySelector('input[name="mode"]:checked')?.value;
        this.modeFieldTargets.forEach((label) => {
            label.hidden = label.dataset.mode !== mode;
            label.querySelector('input').disabled = label.dataset.mode !== mode;
        });
    }

    showNames() {
        const count = Number(this.countTarget.value);
        this.nameTargets.forEach((label, index) => {
            label.hidden = index >= count;
            label.querySelector('input').disabled = index >= count;
        });
    }
}
