/**
 * ec-pwa.js — registers the service worker, adds an "Install Equity Coffee"
 * button, and handles push-notification opt-in once a session is active.
 *
 * Drop into <head> with `defer`:
 *   <script src="/js/ec-pwa.js" defer></script>
 */

(function () {
  if (!('serviceWorker' in navigator)) return;

  window.addEventListener('load', () => {
    navigator.serviceWorker.register('/sw.js').catch((e) => console.warn('SW reg failed', e));
  });

  // Install prompt
  let deferred;
  window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    deferred = e;
    showInstallButton();
  });

  function showInstallButton() {
    if (document.getElementById('ec-pwa-install')) return;
    const btn = document.createElement('button');
    btn.id = 'ec-pwa-install';
    btn.type = 'button';
    btn.setAttribute('aria-label', 'Install Equity Coffee app');
    btn.innerHTML = '<i class="fa-solid fa-download" aria-hidden="true"></i> Install app';
    Object.assign(btn.style, {
      position: 'fixed', bottom: '88px', right: '20px', zIndex: 9000,
      background: '#3E2723', color: '#fff', border: 'none',
      borderRadius: '999px', padding: '12px 18px',
      fontFamily: 'inherit', fontWeight: '600', fontSize: '0.95rem',
      cursor: 'pointer', boxShadow: '0 12px 28px rgba(62,39,35,.25)'
    });
    btn.addEventListener('click', async () => {
      if (!deferred) return;
      deferred.prompt();
      const { outcome } = await deferred.userChoice;
      if (window.ec) window.ec.track('pwa.install.prompt', { outcome });
      deferred = null;
      btn.remove();
    });
    document.body.appendChild(btn);
  }

  // Push notifications (opt-in after meaningful action; called from app code)
  window.ecEnablePush = async function () {
    if (!('Notification' in window) || !('PushManager' in window)) return false;
    try {
      const reg = await navigator.serviceWorker.ready;
      const perm = await Notification.requestPermission();
      if (perm !== 'granted') return false;
      const VAPID_KEY = window.EC_VAPID_PUBLIC_KEY;
      if (!VAPID_KEY) {
        console.warn('EC_VAPID_PUBLIC_KEY missing'); return false;
      }
      const sub = await reg.pushManager.subscribe({
        userVisibleOnly: true,
        applicationServerKey: urlBase64ToUint8Array(VAPID_KEY)
      });
      await fetch('/api/push_subscribe.php', {
        method: 'POST',
        credentials: 'include',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(sub)
      });
      if (window.ec) window.ec.track('push.enabled');
      return true;
    } catch (e) { console.warn(e); return false; }
  };

  function urlBase64ToUint8Array(base64) {
    const padding = '='.repeat((4 - base64.length % 4) % 4);
    const b64 = (base64 + padding).replace(/-/g, '+').replace(/_/g, '/');
    const raw = atob(b64);
    return Uint8Array.from(Array.from(raw).map((c) => c.charCodeAt(0)));
  }
})();
