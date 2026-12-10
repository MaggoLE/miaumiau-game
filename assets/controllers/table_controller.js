import { Controller } from '@hotwired/stimulus';

/*
 * Moves the game on without a click: a bot moves after a short pause, and a human turn
 * ends when its time is up. The server checks both, the browser only asks for it.
 */
export default class extends Controller {
    static targets = ['advance', 'timerBar', 'timerText', 'roundClock'];
    static values = { botTurn: Boolean, deadline: Number, timeLimit: Number, roundStarted: Number };

    // A bot thinks for a random time, so that the game does not feel mechanical.
    static BOT_DELAY_MIN_MS = 3000;
    static BOT_DELAY_MAX_MS = 5000;

    connect() {
        if (this.roundStartedValue > 0 && this.hasRoundClockTarget) {
            this.clockInterval = setInterval(() => this.showRoundClock(), 1000);
        }
        if (this.botTurnValue) {
            const { BOT_DELAY_MIN_MS: min, BOT_DELAY_MAX_MS: max } = this.constructor;
            this.timeout = setTimeout(() => this.advance(), min + Math.random() * (max - min));
        } else if (this.deadlineValue > 0) {
            this.tick();
            this.interval = setInterval(() => this.tick(), 100);
        }
    }

    disconnect() {
        clearTimeout(this.timeout);
        clearInterval(this.interval);
        clearInterval(this.clockInterval);
    }

    showRoundClock() {
        const seconds = Math.max(0, Math.floor((Date.now() - this.roundStartedValue) / 1000));
        const hours = Math.floor(seconds / 3600);
        const minutes = Math.floor((seconds % 3600) / 60);
        const pad = (n) => String(n).padStart(2, '0');
        this.roundClockTarget.textContent = hours > 0
            ? `${hours}:${pad(minutes)}:${pad(seconds % 60)}`
            : `${minutes}:${pad(seconds % 60)}`;
    }

    tick() {
        const left = Math.max(0, this.deadlineValue - Date.now());
        if (this.hasTimerBarTarget) {
            this.timerBarTarget.style.width = `${Math.min(100, (left / (this.timeLimitValue * 1000)) * 100)}%`;
            this.timerBarTarget.classList.toggle('low', left < 3000);
        }
        if (this.hasTimerTextTarget) {
            this.timerTextTarget.textContent = `${Math.ceil(left / 1000)} s`;
        }
        if (left === 0) {
            clearInterval(this.interval);
            // A short delay, so that the server's clock has passed the deadline as well.
            this.timeout = setTimeout(() => this.advance(), 300);
        }
    }

    advance() {
        this.advanceTarget.requestSubmit();
    }
}
