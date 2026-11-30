import './bootstrap';

/*
 * "Install app" and push-notification controls. Both are browser-only
 * features with no Livewire equivalent, which is why they live here.
 * Alpine comes with Livewire; these register before it starts.
 */

const ua = navigator.userAgent;
const isIos = /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
const isAndroid = /Android/i.test(ua);
const isStandalone = () =>
    window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;

// Chrome/Edge/Samsung fire this when the app can be installed. Keep it so
// our own "Install App" button can show the prompt later.
let installPrompt = null;

window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    installPrompt = event;
    if (window.Alpine) window.Alpine.store('pwa').canPrompt = true;
});

window.addEventListener('appinstalled', () => {
    installPrompt = null;
    if (window.Alpine) Object.assign(window.Alpine.store('pwa'), { canPrompt: false, installed: true });
});

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.content ?? '';
}

function vapidKey() {
    return document.querySelector('meta[name="vapid-public-key"]')?.content ?? '';
}

function urlBase64ToUint8Array(base64) {
    const padding = '='.repeat((4 - (base64.length % 4)) % 4);
    const raw = atob((base64 + padding).replace(/-/g, '+').replace(/_/g, '/'));
    return Uint8Array.from([...raw].map((c) => c.charCodeAt(0)));
}

async function postJson(url, body) {
    const response = await fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
        },
        credentials: 'same-origin',
        body: JSON.stringify(body),
    });
    if (!response.ok) throw new Error(`HTTP ${response.status}`);
}

function saveSubscription(subscription) {
    const encodings = window.PushManager?.supportedContentEncodings ?? ['aesgcm'];
    return postJson('/push/subscriptions', {
        ...subscription.toJSON(),
        contentEncoding: encodings.includes('aes128gcm') ? 'aes128gcm' : 'aesgcm',
    });
}

// Resolves to null if no service worker becomes ready (e.g. a dev server).
function serviceWorkerReady(timeoutMs = 5000) {
    return Promise.race([
        navigator.serviceWorker.ready,
        new Promise((resolve) => setTimeout(() => resolve(null), timeoutMs)),
    ]);
}

document.addEventListener('alpine:init', () => {
    const Alpine = window.Alpine;

    Alpine.store('pwa', {
        canPrompt: installPrompt !== null,
        installed: isStandalone(),
        ios: isIos,
        mobile: isIos || isAndroid,

        async install() {
            if (!installPrompt) return;
            installPrompt.prompt();
            const { outcome } = await installPrompt.userChoice;
            installPrompt = null;
            this.canPrompt = false;
            if (outcome === 'accepted') this.installed = true;
        },
    });

    // Small reminder on Home for phones that haven't installed the app.
    Alpine.data('installHint', () => ({
        dismissed: false,
        init() {
            try { this.dismissed = localStorage.getItem('install-hint-dismissed') === '1'; } catch (e) {}
        },
        get visible() {
            const pwa = Alpine.store('pwa');
            return !this.dismissed && !pwa.installed && pwa.mobile;
        },
        dismiss() {
            this.dismissed = true;
            try { localStorage.setItem('install-hint-dismissed', '1'); } catch (e) {}
        },
    }));

    /*
     * States: loading | unavailable (no server key) | ios-install (iPhone
     * outside the installed app) | unsupported | denied | off | on
     */
    Alpine.data('pushToggle', () => ({
        state: 'loading',
        busy: false,
        error: '',

        async init() {
            if (!vapidKey()) { this.state = 'unavailable'; return; }

            const supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
            if (!supported) {
                this.state = isIos && !isStandalone() ? 'ios-install' : 'unsupported';
                return;
            }
            if (Notification.permission === 'denied') { this.state = 'denied'; return; }

            try {
                const registration = await serviceWorkerReady();
                if (!registration) { this.state = 'unsupported'; return; }
                const subscription = await registration.pushManager.getSubscription();
                if (subscription) {
                    // Re-link quietly: another user may have logged in on this device.
                    saveSubscription(subscription).catch(() => {});
                    this.state = 'on';
                } else {
                    this.state = 'off';
                }
            } catch (e) {
                this.state = 'off';
            }
        },

        async enable() {
            this.busy = true;
            this.error = '';
            try {
                const permission = await Notification.requestPermission();
                if (permission !== 'granted') {
                    this.state = permission === 'denied' ? 'denied' : 'off';
                    return;
                }
                const registration = await serviceWorkerReady();
                if (!registration) throw new Error('no service worker');
                const subscription = await registration.pushManager.subscribe({
                    userVisibleOnly: true,
                    applicationServerKey: urlBase64ToUint8Array(vapidKey()),
                });
                await saveSubscription(subscription);
                this.state = 'on';
            } catch (e) {
                this.error = "Couldn't turn notifications on. Please try again.";
            } finally {
                this.busy = false;
            }
        },

        async disable() {
            this.busy = true;
            this.error = '';
            try {
                const registration = await serviceWorkerReady();
                const subscription = await registration?.pushManager.getSubscription();
                if (subscription) {
                    await postJson('/push/subscriptions/delete', { endpoint: subscription.endpoint }).catch(() => {});
                    await subscription.unsubscribe();
                }
                this.state = 'off';
            } catch (e) {
                this.error = "Couldn't turn notifications off. Please try again.";
            } finally {
                this.busy = false;
            }
        },
    }));
});
