import { Controller } from '@hotwired/stimulus';

/*
 * Shows one name field per chosen bot, and the fields of the chosen match mode.
 * Also used by the form to open a table, which has no bot fields.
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
        // The form to open a table has no bots.
        if (!this.hasCountTarget) {
            return;
        }
        const count = Number(this.countTarget.value);
        this.nameTargets.forEach((label, index) => {
            label.hidden = index >= count;
            label.querySelector('input').disabled = index >= count;
        });
    }
}
