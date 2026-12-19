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
    // Set by the page from Admin → Settings → Check-in settings → Kiosk audio.
    const settings = Object.assign({ tones: true, speech: true, volume: 0.8, rate: 1 }, window.kioskAudio || {});
    let audio;
    function tone(kind) {
        if (!settings.tones || settings.volume <= 0) return;
        try {
            audio = audio || new (window.AudioContext || window.webkitAudioContext)();
            const notes = kind === 'warning' ? [440, 330] : [660, 880];
            notes.forEach((freq, i) => {
                const osc = audio.createOscillator();
                const gain = audio.createGain();
                osc.frequency.value = freq;
                osc.connect(gain); gain.connect(audio.destination);
                const t = audio.currentTime + i * 0.18;
                gain.gain.setValueAtTime(Math.max(0.0001, 0.25 * settings.volume), t);
                gain.gain.exponentialRampToValueAtTime(0.001, t + 0.16);
                osc.start(t); osc.stop(t + 0.17);
            });
        } catch (e) { /* audio not available */ }
    }

    function say(text) {
        if (!settings.speech || settings.volume <= 0 || !('speechSynthesis' in window) || !text) return;
        window.speechSynthesis.cancel();
        const u = new SpeechSynthesisUtterance(text);
        u.rate = settings.rate;
        u.volume = settings.volume;
        window.speechSynthesis.speak(u);
    }

    document.addEventListener('livewire:init', () => {
        Livewire.on('kiosk-feedback', ({ tone: kind, text }) => {
            tone(kind);
            setTimeout(() => say(text), settings.tones ? 400 : 0);
        });
    });
})();
