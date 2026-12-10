import { Controller } from '@hotwired/stimulus';

/*
 * Moves the game on without a click: a bot moves after a short pause, and a human turn
 * ends when its time is up. The server checks both, the browser only asks for it.
 */
export default class extends Controller {
    static targets = ['advance', 'timerBar', 'timerText'];
    static values = { botTurn: Boolean, deadline: Number, timeLimit: Number };

    static BOT_DELAY_MS = 900;

    connect() {
        if (this.botTurnValue) {
            this.timeout = setTimeout(() => this.advance(), this.constructor.BOT_DELAY_MS);
        } else if (this.deadlineValue > 0) {
            this.tick();
            this.interval = setInterval(() => this.tick(), 100);
        }
    }

    disconnect() {
        clearTimeout(this.timeout);
        clearInterval(this.interval);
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
