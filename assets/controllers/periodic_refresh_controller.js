import { Controller } from '@hotwired/stimulus';

/*
 * Loads the page again at an interval while it is visible, like a refresh over Mercure.
 */
export default class extends Controller {
    static values = { seconds: Number };

    connect() {
        this.timer = setInterval(() => {
            if (document.visibilityState === 'visible') {
                window.Turbo.session.refresh(window.location.href);
            }
        }, this.secondsValue * 1000);
    }

    disconnect() {
        clearInterval(this.timer);
    }
}
