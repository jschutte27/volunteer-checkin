// Kiosk helpers: idle reset, keep focus for barcode scanners, spoken feedback.

window.kioskIdle = function (idleSeconds, step) {
    return {
        last: Date.now(),
        timer: null,
        init() {
            this.timer = setInterval(() => {
                const current = this.$wire.step;
                if (current !== 'start' && Date.now() - this.last > idleSeconds * 1000) {
                    this.last = Date.now();
                    this.$wire.resetKiosk();
                }
            }, 1000);
        },
        destroy() { clearInterval(this.timer); },
        touch() { this.last = Date.now(); },
        // Keep the name box focused on the start screen so a scanner "types" into it.
        refocus(el) {
            setTimeout(() => {
                const active = document.activeElement;
                if (document.body.contains(el) && (!active || active === document.body)) el.focus();
            }, 300);
        },
    };
};

(function () {
    let audio;
    function tone(kind) {
        try {
            audio = audio || new (window.AudioContext || window.webkitAudioContext)();
            const notes = kind === 'warning' ? [440, 330] : [660, 880];
            notes.forEach((freq, i) => {
                const osc = audio.createOscillator();
                const gain = audio.createGain();
                osc.frequency.value = freq;
                osc.connect(gain); gain.connect(audio.destination);
                const t = audio.currentTime + i * 0.18;
                gain.gain.setValueAtTime(0.2, t);
                gain.gain.exponentialRampToValueAtTime(0.001, t + 0.16);
                osc.start(t); osc.stop(t + 0.17);
            });
        } catch (e) { /* audio not available */ }
    }

    function say(text) {
        if (!('speechSynthesis' in window) || !text) return;
        window.speechSynthesis.cancel();
        const u = new SpeechSynthesisUtterance(text);
        u.rate = 1;
        window.speechSynthesis.speak(u);
    }

    document.addEventListener('livewire:init', () => {
        Livewire.on('kiosk-feedback', ({ tone: kind, text }) => {
            tone(kind);
            setTimeout(() => say(text), 400);
        });
    });
})();
