import { Controller } from '@hotwired/stimulus';

/*
 * Moves the game on without a click: a bot moves at the time the server set, and a human turn ends
 * when its time is up. The server checks both, the browser only asks for it. Every browser at the
 * table asks, and the server lets only the first request move.
 *
 * The browser compares its clock with the server time of the page, so a wrong clock does not move the
 * deadlines. Each deadline gets one timer: a browser slows down repeating timers in a hidden tab, but a
 * single timer still runs about on time. When the tab is visible again, an overdue step is asked for at once.
 */
export default class extends Controller {
    static targets = ['advance', 'timerBar', 'timerText', 'roundClock', 'grace'];
    static values = {
        botTurn: Boolean,
        deadline: Number,
        botMoveAt: Number,
        serverNow: Number,
        timeLimit: Number,
        roundStarted: Number,
        connectionsUrl: String,
    };

    // ONLINE-03: how often a browser asks the server to check the connections at the table
    static CONNECTION_CHECK_MS = 10000;

    // Games from before the server set the time of the bot move
    static BOT_DELAY_MIN_MS = 3000;
    static BOT_DELAY_MAX_MS = 5000;

    // A short delay after the deadline, so that the server's clock has passed it as well
    static AFTER_DEADLINE_MS = 300;

    connect() {
        this.clockOffset = this.serverNowValue > 0 ? this.serverNowValue - Date.now() : 0;

        if (this.roundStartedValue > 0 && this.hasRoundClockTarget) {
            this.clockInterval = setInterval(() => this.showRoundClock(), 1000);
        }

        const dueAt = this.dueAt();
        if (dueAt !== null) {
            this.timeout = setTimeout(() => this.advance(), Math.max(0, dueAt - this.now()));
            this.onVisible = () => {
                if (document.visibilityState === 'visible' && this.now() >= dueAt) {
                    this.advance();
                }
            };
            document.addEventListener('visibilitychange', this.onVisible);
        }
        if (this.connectionsUrlValue) {
            this.connectionTimer = setInterval(() => this.checkConnections(), this.constructor.CONNECTION_CHECK_MS);
        }
        if (this.hasGraceTarget) {
            this.connectedAt = Date.now();
            this.graceInterval = setInterval(() => this.showGrace(), 1000);
        }
        if (!this.botTurnValue && this.deadlineValue > 0) {
            this.tick();
            this.interval = setInterval(() => this.tick(), 100);
        }
    }

    disconnect() {
        clearTimeout(this.timeout);
        clearInterval(this.interval);
        clearInterval(this.clockInterval);
        clearInterval(this.connectionTimer);
        clearInterval(this.graceInterval);
        if (this.onVisible) {
            document.removeEventListener('visibilitychange', this.onVisible);
        }
    }

    // The time of the server, in milliseconds
    now() {
        return Date.now() + this.clockOffset;
    }

    // When to ask the server for the next step, or null when a human player has no time limit
    dueAt() {
        if (this.botTurnValue) {
            if (this.botMoveAtValue > 0) {
                return this.botMoveAtValue;
            }
            const { BOT_DELAY_MIN_MS: min, BOT_DELAY_MAX_MS: max } = this.constructor;

            return this.now() + min + Math.random() * (max - min);
        }

        return this.deadlineValue > 0 ? this.deadlineValue + this.constructor.AFTER_DEADLINE_MS : null;
    }

    showRoundClock() {
        const seconds = Math.max(0, Math.floor((this.now() - this.roundStartedValue) / 1000));
        const hours = Math.floor(seconds / 3600);
        const minutes = Math.floor((seconds % 3600) / 60);
        const pad = (n) => String(n).padStart(2, '0');
        this.roundClockTarget.textContent = hours > 0
            ? `${hours}:${pad(minutes)}:${pad(seconds % 60)}`
            : `${minutes}:${pad(seconds % 60)}`;
    }

    tick() {
        const left = Math.max(0, this.deadlineValue - this.now());
        if (this.hasTimerBarTarget) {
            this.timerBarTarget.style.width = `${Math.min(100, (left / (this.timeLimitValue * 1000)) * 100)}%`;
            this.timerBarTarget.classList.toggle('low', left < 3000);
        }
        if (this.hasTimerTextTarget) {
            this.timerTextTarget.textContent = `${Math.ceil(left / 1000)} s`;
        }
        if (left === 0) {
            clearInterval(this.interval);
        }
    }

    // The server asks the hub which players are connected. A change reaches every browser as a refresh.
    checkConnections() {
        const data = new FormData();
        data.append('_token', this.advanceTarget.querySelector('[name=_token]').value);
        fetch(this.connectionsUrlValue, { method: 'POST', body: data }).catch(() => {});
    }

    // Counts down the grace period of a player without connection
    showGrace() {
        const passed = Math.floor((Date.now() - this.connectedAt) / 1000);
        this.graceTargets.forEach((target) => {
            target.textContent = Math.max(0, Number(target.dataset.seconds) - passed);
        });
    }

    advance() {
        if (this.advanced) {
            return;
        }
        this.advanced = true;
        this.advanceTarget.requestSubmit();
    }
}
