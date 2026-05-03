/**
 * ec-copilot.js — drop-in AI Deal Copilot widget.
 *
 * Usage on any page:
 *   <div id="ec-copilot"></div>
 *   <script src="/js/ec-copilot.js" defer></script>
 *
 * Optional config via window.EC_COPILOT_CONFIG = { apiKey: 'ec_live_...', endpoint: '/api/v1/copilot/search' }
 * (When omitted, falls back to a session-scoped relay endpoint at /api/copilot_relay.php
 *  that uses the logged-in user's plan quota.)
 */
(function () {
  const cfg = Object.assign({
    endpoint: '/api/v1/copilot/search',
    relay:    '/api/copilot_relay.php',
    fallback: '/api/copilot_search.php',   // free, keyword-only, no LLM key needed
    placeholder: 'Find me an 84+ washed Ethiopian SHB at < $5 / lb available before March',
    apiKey: null,
  }, window.EC_COPILOT_CONFIG || {});

  const mount = document.getElementById('ec-copilot');
  if (!mount) return;

  mount.innerHTML = `
    <div class="ec-copilot" data-testid="ec-copilot">
      <div class="ec-copilot__head">
        <span class="ec-copilot__badge"><i class="fa-solid fa-sparkles"></i> AI Deal Copilot</span>
        <span class="ec-copilot__tag">gpt-5.2 · powered by your Equity Coffee data</span>
      </div>
      <form class="ec-copilot__form" autocomplete="off">
        <input type="text" placeholder="${cfg.placeholder}" required minlength="4" maxlength="600" data-testid="copilot-input">
        <button type="submit" data-testid="copilot-submit"><i class="fa-solid fa-arrow-right"></i><span> Search</span></button>
      </form>
      <div class="ec-copilot__hint">Try: "wholesale Geisha 87+, sample available, Latin America"</div>
      <div class="ec-copilot__results" hidden></div>
    </div>
  `;

  // Inject CSS once
  if (!document.getElementById('ec-copilot-style')) {
    const s = document.createElement('style');
    s.id = 'ec-copilot-style';
    s.textContent = `
      .ec-copilot{background:#fff;border:1px solid var(--ec-border,#E5E5E0);border-radius:24px;padding:22px;box-shadow:0 16px 40px -16px rgba(62,39,35,.10);font-family:'Manrope',system-ui,sans-serif}
      .ec-copilot__head{display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:14px;flex-wrap:wrap}
      .ec-copilot__badge{display:inline-flex;align-items:center;gap:8px;background:linear-gradient(135deg, rgba(185,119,50,.10), rgba(75,83,32,.10));color:#3E2723;padding:6px 14px;border-radius:999px;font-weight:700;font-size:.82rem;letter-spacing:.04em}
      .ec-copilot__tag{font-size:.78rem;color:#8A8A8A}
      .ec-copilot__form{display:flex;gap:8px;border:1px solid #E5E5E0;border-radius:14px;padding:6px;background:#FAFAF8;transition:border-color .2s}
      .ec-copilot__form:focus-within{border-color:#B97732}
      .ec-copilot__form input{flex:1;border:none;background:transparent;outline:none;padding:10px 12px;font-size:1rem;font-family:inherit;color:#1A1A1A}
      .ec-copilot__form button{background:#3E2723;color:#fff;border:none;border-radius:10px;padding:10px 16px;font-weight:600;font-family:inherit;cursor:pointer;display:inline-flex;align-items:center;gap:8px}
      .ec-copilot__form button:hover{background:#2D1C19}
      .ec-copilot__form button[disabled]{opacity:.6;cursor:wait}
      .ec-copilot__hint{margin-top:10px;font-size:.84rem;color:#8A8A8A}
      .ec-copilot__results{margin-top:18px;display:flex;flex-direction:column;gap:10px}
      .ec-copilot__row{display:grid;grid-template-columns:60px 1fr auto;gap:14px;align-items:center;background:#fff;border:1px solid #EFEDE7;border-radius:14px;padding:14px;transition:border-color .15s, transform .15s}
      .ec-copilot__row:hover{border-color:#B97732;transform:translateY(-1px)}
      .ec-copilot__fit{display:flex;flex-direction:column;align-items:center;justify-content:center;background:#F5EAD6;color:#3E2723;border-radius:12px;padding:8px;font-weight:800;font-family:'Outfit',sans-serif}
      .ec-copilot__fit small{font-size:.65rem;font-weight:600;color:#8A8A8A;letter-spacing:.06em;text-transform:uppercase;margin-top:2px}
      .ec-copilot__title{font-weight:700;color:#3E2723;margin:0 0 4px;font-family:'Outfit',sans-serif}
      .ec-copilot__meta{font-size:.84rem;color:#5C5C5C}
      .ec-copilot__why{font-size:.85rem;color:#5C5C5C;margin-top:6px;font-style:italic}
      .ec-copilot__cta{background:#B97732;color:#fff;text-decoration:none;border-radius:999px;padding:8px 14px;font-weight:600;font-size:.88rem;white-space:nowrap}
      .ec-copilot__cta:hover{filter:brightness(1.05)}
      .ec-copilot__empty{padding:18px;text-align:center;color:#8A8A8A;font-size:.92rem}
      .ec-copilot__filters{display:flex;flex-wrap:wrap;gap:6px;margin-top:10px}
      .ec-copilot__filter{font-size:.75rem;background:#F7F5F0;border:1px solid #E5E5E0;padding:3px 10px;border-radius:999px;color:#5C5C5C}
    `;
    document.head.appendChild(s);
  }

  const form = mount.querySelector('form');
  const input = mount.querySelector('input');
  const button = mount.querySelector('button');
  const results = mount.querySelector('.ec-copilot__results');

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const q = input.value.trim();
    if (q.length < 4) return;

    button.disabled = true;
    button.querySelector('span').textContent = ' Thinking…';
    results.hidden = false;
    results.innerHTML = `<div class="ec-copilot__empty"><i class="fa-solid fa-spinner fa-spin"></i> Searching the marketplace and ranking matches…</div>`;

    if (window.ec) window.ec.track('copilot.query', { len: q.length });

    try {
      const headers = { 'Content-Type': 'application/json' };
      if (cfg.apiKey) headers['Authorization'] = 'Bearer ' + cfg.apiKey;

      // Need CSRF token for relay/fallback (not for direct API key auth)
      let csrfToken = null;
      if (!cfg.apiKey) {
        try {
          const t = await fetch('/api/_security.php?token=1', { credentials: 'include' }).then(r => r.json());
          csrfToken = t.token;
          if (csrfToken) headers['X-CSRF-Token'] = csrfToken;
        } catch (e) {}
      }

      // Try AI-powered relay first, then transparent fallback to free keyword search
      const tryUrl = async (url) => {
        const res = await fetch(url, {
          method: 'POST',
          credentials: 'include',
          headers,
          body: JSON.stringify({ query: q })
        });
        return { res, json: await res.json().catch(() => ({})) };
      };

      let { res, json } = cfg.apiKey
        ? await tryUrl(cfg.endpoint)
        : await tryUrl(cfg.relay);

      // If AI is disabled / quota / not configured, fall back to free keyword search
      const meta = json.meta || {};
      const needsFallback = !res.ok ||
                            meta.model === 'disabled' ||
                            (json.error && ['CONFIGURATION','QUOTA_EXCEEDED'].includes(json.error.code));
      if (needsFallback && cfg.fallback) {
        ({ res, json } = await tryUrl(cfg.fallback));
      }
      if (!res.ok || !json.ok) throw new Error(json.error?.message || json.message || 'Request failed');
      render(json);
    } catch (err) {
      results.innerHTML = `<div class="ec-copilot__empty"><i class="fa-solid fa-circle-exclamation"></i> ${escapeHtml(err.message || 'Something went wrong.')}</div>`;
    } finally {
      button.disabled = false;
      button.querySelector('span').textContent = ' Search';
    }
  });

  function render(data) {
    const matches = data.matches || [];
    const filters = data.filters || {};
    const filterChips = Object.entries(filters)
      .filter(([k, v]) => v !== null && v !== false && v !== '')
      .map(([k, v]) => `<span class="ec-copilot__filter">${escapeHtml(k)}: ${escapeHtml(String(v))}</span>`)
      .join('');

    if (!matches.length) {
      results.innerHTML = `
        <div class="ec-copilot__filters">${filterChips}</div>
        <div class="ec-copilot__empty"><i class="fa-solid fa-binoculars"></i> No matching lots right now. Save this search and we'll alert you when one appears.
        <br><br><a href="#" class="ec-copilot__cta" onclick="alert('Login required to save searches'); return false;">Save search</a></div>`;
      return;
    }

    const rows = matches.map(m => `
      <div class="ec-copilot__row" data-testid="copilot-match-${m.lot_id}">
        <div class="ec-copilot__fit">${m.fit_score}<small>fit</small></div>
        <div>
          <h4 class="ec-copilot__title">${escapeHtml(m.title || 'Lot #' + m.lot_id)}</h4>
          <div class="ec-copilot__meta">
            <i class="fa-solid fa-globe"></i> ${escapeHtml(m.origin || '—')}
            · ${escapeHtml(m.process || '—')}
            ${m.cupping_score ? '· <b>' + m.cupping_score + '</b> score' : ''}
            ${m.eudr_status ? '· EUDR ' + escapeHtml(m.eudr_status) : ''}
            ${m.sample_available ? '· <i class="fa-solid fa-flask"></i> Sample available' : ''}
          </div>
          <div class="ec-copilot__why">"${escapeHtml(m.reasoning)}"</div>
        </div>
        <a href="${m.url}" class="ec-copilot__cta" target="_blank" rel="noopener" data-ec-cta="copilot-open-lot">View lot <i class="fa-solid fa-arrow-up-right-from-square"></i></a>
      </div>
    `).join('');
    results.innerHTML = `<div class="ec-copilot__filters">${filterChips}</div>${rows}`;
  }

  function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  }
})();
