// The running clock in the browser: elapsed time, the tab marker and the 15-minute chime.
// The clock itself lives on the server (App\Domain\Time\TaskClock).

const CHIME_EVERY = 15 * 60; // seconds
const CHIMED_KEY = 'clock-chimed'; // "<clock id>:<last 15-minute mark played>", shared by all tabs

let audio = null;

// Browsers only allow sound after a click or key press, so prepare it on the first one.
// Suspended again at once: an idle but running context can keep the computer awake.
const unlockAudio = () => {
    audio ??= new AudioContext();
    audio.resume().then(() => audio.suspend()).catch(() => {});
};
window.addEventListener('pointerdown', unlockAudio, { once: true });
window.addEventListener('keydown', unlockAudio, { once: true });

const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

/** Two soft bell notes. Resolves to false when the browser does not allow sound yet. */
async function chime() {
    audio ??= new AudioContext();
    // Without permission, resume() may never settle.
    await Promise.race([audio.resume().catch(() => {}), wait(500)]);

    if (audio.state !== 'running') {
        return false;
    }

    [659.25, 880].forEach((frequency, i) => {
        const at = audio.currentTime + 0.05 + i * 0.22;
        const note = audio.createOscillator();
        const volume = audio.createGain();
        note.frequency.value = frequency;
        volume.gain.setValueAtTime(0.0001, at);
        volume.gain.exponentialRampToValueAtTime(0.15, at + 0.02);
        volume.gain.exponentialRampToValueAtTime(0.0001, at + 1.2);
        note.connect(volume).connect(audio.destination);
        note.start(at);
        note.stop(at + 1.25);
    });

    await wait(1700);
    await audio.suspend();

    return true;
}

const chimedMark = (id) => {
    const [clock, mark] = (localStorage.getItem(CHIMED_KEY) ?? '').split(':').map(Number);

    return clock === id ? mark : null;
};

const pad = (n) => String(n).padStart(2, '0');

document.addEventListener('alpine:init', () => {
    window.Alpine.data('taskClock', ({ id, elapsed, task, icon }) => ({
        time: '',
        startedAt: Date.now() - elapsed * 1000,
        timer: null,
        chiming: false,
        checkedMark: 0,
        pageTitle: document.title,
        pageIcon: null,

        init() {
            const link = document.querySelector('link[rel="icon"]');
            this.pageIcon = link?.getAttribute('href');
            link?.setAttribute('href', icon);

            // First seen in this browser: marks already passed stay silent.
            if (chimedMark(id) === null) {
                localStorage.setItem(CHIMED_KEY, `${id}:${this.mark()}`);
            }

            this.tick();
            this.timer = setInterval(() => this.tick(), 1000);
        },

        destroy() {
            clearInterval(this.timer);
            this.timer = null;
            document.title = this.pageTitle;
            document.querySelector('link[rel="icon"]')?.setAttribute('href', this.pageIcon);
        },

        seconds() {
            return Math.max(0, Math.floor((Date.now() - this.startedAt) / 1000));
        },

        mark() {
            return Math.floor(this.seconds() / CHIME_EVERY);
        },

        tick() {
            const total = this.seconds();
            const hours = Math.floor(total / 3600);
            const minutes = pad(Math.floor(total / 60) % 60);
            const title = `● ${hours}:${minutes} ${task}`;

            this.time = `${hours}:${minutes}:${pad(total % 60)}`;

            if (document.title !== title) {
                document.title = title;
            }

            if (!this.chiming && this.mark() > (chimedMark(id) ?? 0)) {
                this.chiming = true;
                this.remind().finally(() => (this.chiming = false));
            }
        },

        /** Chimes once per mark across tabs; if sound is still blocked, a later tick tries again. */
        async remind() {
            const mark = this.mark();

            // Ask the server once per mark: the clock may have been stopped on another computer.
            if (this.checkedMark < mark) {
                this.checkedMark = mark;
                await this.$wire.$refresh().catch(() => {});
            }

            await navigator.locks.request('clock-chime', async () => {
                if (this.timer !== null && mark > (chimedMark(id) ?? 0) && (await chime())) {
                    localStorage.setItem(CHIMED_KEY, `${id}:${mark}`);
                }
            });
        },
    }));
});

// Starting or stopping in one tab updates the others.
const tabs = new BroadcastChannel('clock');
let fromAnotherTab = false;

window.addEventListener('clock-changed', () => {
    if (!fromAnotherTab) {
        tabs.postMessage('changed');
    }
});

tabs.addEventListener('message', () => {
    fromAnotherTab = true;
    window.Livewire?.dispatch('clock-changed');
    fromAnotherTab = false;
});
