import { Controller } from '@hotwired/stimulus';

// Kept across Turbo visits: the body and this controller are replaced on every visit.
let lastPing = { game: null, at: 0 };

/*
 * Sends signs of life of a logged-in player, so that the lobby shows the player online, and in a game
 * when the page shows a running game. Closing the page sends a last sign, so the player is offline at
 * once. See App\Account\Presence.
 */
export default class extends Controller {
    static values = { url: String, token: String, game: String, interval: Number };

    connect() {
        // Every move reloads the game page, so a sign of life is only sent when the game changed or the interval passed.
        if (lastPing.game !== this.gameValue || Date.now() - lastPing.at > this.intervalValue * 1000) {
            this.ping();
        }
        this.timer = setInterval(() => this.ping(), this.intervalValue * 1000);
        this.onHide = () => navigator.sendBeacon(this.urlValue, this.data_({ gone: '1' }));
        this.onVisible = () => document.visibilityState === 'visible' && this.ping();
        window.addEventListener('pagehide', this.onHide);
        document.addEventListener('visibilitychange', this.onVisible);
    }

    disconnect() {
        clearInterval(this.timer);
        window.removeEventListener('pagehide', this.onHide);
        document.removeEventListener('visibilitychange', this.onVisible);
    }

    ping() {
        lastPing = { game: this.gameValue, at: Date.now() };
        fetch(this.urlValue, { method: 'POST', body: this.data_({ game: this.gameValue }), keepalive: true }).catch(() => {});
    }

    data_(fields) {
        const data = new FormData();
        data.append('_token', this.tokenValue);
        Object.entries(fields).forEach(([key, value]) => data.append(key, value));

        return data;
    }
}
