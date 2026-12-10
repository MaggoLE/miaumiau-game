import { Controller } from '@hotwired/stimulus';

/*
 * Shows the chosen options on the preview cat at once. The server draws the same cat after saving.
 */
export default class extends Controller {
    static targets = ['preview'];
    static values = { furs: Object, eyes: Object };

    update() {
        const form = this.element.querySelector('form');
        const value = (name) => form.querySelector(`input[name$="[${name}]"]:checked`)?.value;
        const fur = this.fursValue[value('fur')];
        const eyes = this.eyesValue[value('eyes')];

        if (fur) {
            this.previewTarget.style.setProperty('--fur', fur[1]);
            this.previewTarget.style.setProperty('--fur-dark', fur[2]);
        }
        if (eyes) {
            this.previewTarget.style.setProperty('--eyes', eyes[1]);
        }
        this.previewTarget.dataset.pattern = value('pattern');
        this.previewTarget.dataset.accessory = value('accessory');
    }
}
