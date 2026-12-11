import { Controller } from '@hotwired/stimulus';

/*
 * Copies the invite link. Without the clipboard API the text stays selected, so the player can copy it by hand.
 */
export default class extends Controller {
    static targets = ['source', 'button'];

    async copy() {
        this.sourceTarget.select();
        try {
            await navigator.clipboard.writeText(this.sourceTarget.value);
            this.buttonTarget.textContent = 'Kopiert';
        } catch {
            this.buttonTarget.textContent = 'Mit Strg+C kopieren';
        }
    }
}
