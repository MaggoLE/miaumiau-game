import { Controller } from '@hotwired/stimulus';

/*
 * Shows a short notice when another player calls "Miau". The table reloads after every move, so
 * the controller remembers the calls it has shown in the session storage of the tab. On the first
 * visit of a game, older calls count as shown.
 */
export default class extends Controller {
    static values = { game: String, calls: Array };

    static VISIBLE_MS = 2000;

    connect() {
        const key = `miau-shown-${this.gameValue}`;
        const stored = sessionStorage.getItem(key);
        const shown = new Set(stored ? JSON.parse(stored) : []);
        const firstVisit = stored === null;

        this.callsValue.forEach((call) => {
            if (!shown.has(call.id)) {
                shown.add(call.id);
                if (!firstVisit) {
                    this.show(`${call.name} sagt „Miau“!`);
                }
            }
        });
        sessionStorage.setItem(key, JSON.stringify([...shown].slice(-50)));
    }

    show(text) {
        const container = document.getElementById('toasts');
        if (!container) {
            return;
        }
        const toast = document.createElement('p');
        toast.className = 'toast';
        toast.textContent = text;
        container.append(toast);
        setTimeout(() => {
            toast.classList.add('toast-hide');
            setTimeout(() => toast.remove(), 400);
        }, this.constructor.VISIBLE_MS);
    }
}
