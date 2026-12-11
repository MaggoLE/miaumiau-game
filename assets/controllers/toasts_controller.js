import { Controller } from '@hotwired/stimulus';

/*
 * Shows short notices at the table, such as a "Miau" call of another player or a player who left
 * after the match. The table reloads after every move, so the controller remembers the notices it
 * has shown in the session storage of the tab. On the first visit of a game, older notices count as
 * shown.
 */
export default class extends Controller {
    static values = { game: String, notices: Array };

    static VISIBLE_MS = 2000;

    connect() {
        const key = `notices-shown-${this.gameValue}`;
        const stored = sessionStorage.getItem(key);
        const shown = new Set(stored ? JSON.parse(stored) : []);
        const firstVisit = stored === null;

        this.noticesValue.forEach((notice) => {
            if (!shown.has(notice.id)) {
                shown.add(notice.id);
                if (!firstVisit) {
                    // During a Turbo render the permanent #toasts is still a placeholder in the new
                    // page. Turbo puts it back before the next task.
                    setTimeout(() => this.show(notice.text), 0);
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
