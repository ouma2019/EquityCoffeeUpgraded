/**
 * ec-whatsapp.js — drop-in click-to-WhatsApp button generator.
 *
 * Usage:
 *   <a data-ec-whatsapp data-kind="lot" data-id="42">Chat on WhatsApp</a>
 *   <a data-ec-whatsapp data-kind="supplier" data-slug="bonita-coffee-co">…</a>
 *
 * On click it:
 *   1. fetches /api/whatsapp_link.php to build a wa.me URL with lot context
 *   2. opens it in a new tab
 *   3. logs the click via /api/whatsapp_link.php (server-side counts only)
 */
(function () {
  document.addEventListener('click', async (e) => {
    const a = e.target.closest('[data-ec-whatsapp]');
    if (!a) return;
    e.preventDefault();
    const params = new URLSearchParams();
    if (a.dataset.kind) params.set('kind', a.dataset.kind);
    if (a.dataset.id)   params.set('id', a.dataset.id);
    if (a.dataset.slug) params.set('slug', a.dataset.slug);
    try {
      const r = await fetch('/api/whatsapp_link.php?' + params.toString(), { credentials: 'include' });
      const j = await r.json();
      if (!j.ok || !j.url) {
        a.style.opacity = '.6';
        a.title = j.message || 'WhatsApp not available for this listing';
        return;
      }
      if (window.ec) window.ec.track('whatsapp.click', { kind: a.dataset.kind, id: a.dataset.id || a.dataset.slug });
      window.open(j.url, '_blank', 'noopener');
    } catch (err) {
      console.warn('whatsapp link error', err);
    }
  });

  // Visual default — auto-styles links that have data-ec-whatsapp without their own class
  if (!document.getElementById('ec-whatsapp-style')) {
    const s = document.createElement('style');
    s.id = 'ec-whatsapp-style';
    s.textContent = `
      a[data-ec-whatsapp]:not(.btn):not(.custom){
        display:inline-flex;align-items:center;gap:8px;
        background:#25D366;color:#fff !important;
        padding:.55rem 1rem;border-radius:999px;
        font-weight:600;font-size:.92rem;text-decoration:none;
        box-shadow:0 8px 18px rgba(37,211,102,.25);
        transition:transform .15s ease, box-shadow .15s ease;
      }
      a[data-ec-whatsapp]:not(.btn):not(.custom):hover{transform:translateY(-1px);box-shadow:0 12px 22px rgba(37,211,102,.35)}
      a[data-ec-whatsapp]::before{
        content:'\\f232';font-family:'Font Awesome 6 Brands';font-weight:400;font-size:1.05rem;
      }
    `;
    document.head.appendChild(s);
  }
})();
