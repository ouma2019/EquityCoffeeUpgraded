/**
 * ec-trust-score.js — drop-in trust score badge fetcher.
 * Renders a tiered badge into any element with [data-ec-trust="<supplier-slug>"].
 *
 * <span data-ec-trust="bonita-coffee-co"></span>
 *   → fetches /api/v1/suppliers/<slug>/trust-score
 *   → renders <span class="ec-trust" data-tier="A">…</span>
 *
 * Styles come from /css/ec-improvements.css.
 */
(function () {
  const els = document.querySelectorAll('[data-ec-trust]');
  if (!els.length) return;

  const cache = new Map();
  els.forEach(async el => {
    const slug = el.dataset.ecTrust;
    if (!slug) return;
    try {
      let data = cache.get(slug);
      if (!data) {
        const res = await fetch(`/api/v1/suppliers/${encodeURIComponent(slug)}/trust-score`);
        const j = await res.json();
        if (!j.ok) throw new Error('No score');
        data = j.data;
        cache.set(slug, data);
      }
      const score = data.score || 0;
      const tier = data.tier || 'D';
      el.innerHTML = `
        <span class="ec-trust" data-tier="${tier}" title="Equity Coffee Open Trust Score: ${score} (Tier ${tier})">
          <i class="fa-solid fa-shield-halved"></i>
          Trust <span class="ec-trust__num">${score}</span>
        </span>
      `;
      el.querySelector('.ec-trust').addEventListener('click', () => {
        if (window.ec) window.ec.track('trust.badge.clicked', { slug, score, tier });
        window.open(`/supplier/${encodeURIComponent(slug)}#trust`, '_self');
      });
    } catch (e) {
      el.innerHTML = `<span class="ec-trust" data-tier="D" title="Score not yet available">Trust —</span>`;
    }
  });
})();
