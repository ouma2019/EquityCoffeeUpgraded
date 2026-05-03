/* /js/ec-analytics.js — drop-in event taxonomy for Equity Coffee.
 *
 * Configure POSTHOG_KEY + POSTHOG_HOST below or via window.EC_POSTHOG_*.
 * Then include this script with `defer` on every page (after common-auth.js).
 *
 * Auto-tracked events:
 *   • $pageview
 *   • lot.viewed              (on /lot/* pages, from window.EC_LOT)
 *   • offer.viewed            (on /offer/* pages, from window.EC_OFFER)
 *   • home.cta.clicked        (data-ec-cta="..." on links/buttons)
 *   • marketplace.filter.applied  (delegated to .pulse-filter, .filter-chip, etc.)
 *
 * Manual events:
 *   ec.track('rfq.submitted', { lot_id: 42 });
 *   ec.identify({ id, role, plan, country });
 */

(function () {
  const KEY  = (window.EC_POSTHOG_KEY  || 'phc_REPLACE_ME');
  const HOST = (window.EC_POSTHOG_HOST || 'https://eu.i.posthog.com'); // EU is GDPR-friendlier
  if (!KEY || KEY === 'phc_REPLACE_ME') {
    // No-op stub when not configured, so calls don't error.
    window.ec = window.ec || { track: () => {}, identify: () => {}, reset: () => {} };
    return;
  }

  // Lightweight PostHog snippet (official)
  !function(t,e){var o,n,p,r;e.__SV||(window.posthog=e,e._i=[],e.init=function(i,s,a){function g(t,e){var o=e.split(".");2==o.length&&(t=t[o[0]],e=o[1]),t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}}(p=t.createElement("script")).type="text/javascript",p.async=!0,p.src=s.api_host+"/static/array.js",(r=t.getElementsByTagName("script")[0]).parentNode.insertBefore(p,r);var u=e;for(void 0!==a?u=e[a]=[]:a="posthog",u.people=u.people||[],u.toString=function(t){var e="posthog";return"posthog"!==a&&(e+="."+a),t||(e+=" (stub)"),e},u.people.toString=function(){return u.toString(1)+".people (stub)"},o="capture identify alias people.set people.set_once set_config register register_once unregister opt_out_capturing has_opted_out_capturing opt_in_capturing reset isFeatureEnabled onFeatureFlags getFeatureFlag getFeatureFlagPayload reloadFeatureFlags group updateEarlyAccessFeatureEnrollment getEarlyAccessFeatures getActiveMatchingSurveys getSurveys".split(" "),n=0;n<o.length;n++)g(u,o[n]);e._i.push([i,s,a])},e.__SV=1)}(document,window.posthog||[]);

  posthog.init(KEY, {
    api_host: HOST,
    persistence: 'localStorage+cookie',
    autocapture: false,    // we control events explicitly
    capture_pageview: true,
    capture_pageleave: true,
    person_profiles: 'identified_only',
    disable_session_recording: false,
    session_recording: { maskAllInputs: true, maskTextSelector: '.ec-pii' }
  });

  const ec = {
    track(name, props = {}) { try { posthog.capture(name, props); } catch (e) {} },
    identify(user) {
      if (!user || !user.id) return;
      try {
        posthog.identify(String(user.id), {
          role: user.role, plan: user.plan, country: user.country,
          company_id: user.company_id, verified: !!user.verified
        });
      } catch (e) {}
    },
    reset() { try { posthog.reset(); } catch (e) {} },
  };
  window.ec = ec;

  // Auto-emit page-context events
  document.addEventListener('DOMContentLoaded', () => {
    if (window.EC_LOT && EC_LOT.id) ec.track('lot.viewed', {
      lot_id: EC_LOT.id, origin: EC_LOT.origin, score: EC_LOT.score, process: EC_LOT.process, supplier_id: EC_LOT.supplier_id
    });
    if (window.EC_OFFER && EC_OFFER.id) ec.track('offer.viewed', {
      offer_id: EC_OFFER.id, lot_id: EC_OFFER.lot_id, price: EC_OFFER.price
    });

    // CTA delegation
    document.body.addEventListener('click', (e) => {
      const t = e.target.closest('[data-ec-cta]');
      if (t) ec.track('cta.clicked', { id: t.dataset.ecCta, href: t.getAttribute('href') || null, page: location.pathname });
    });

    // Filter delegation
    document.body.addEventListener('click', (e) => {
      const f = e.target.closest('.filter-chip,[data-ec-filter]');
      if (f) ec.track('marketplace.filter.applied', {
        kind: f.dataset.ecFilter || f.dataset.filter || f.textContent.trim()
      });
    });
  });

  // If your app already exposes the current user, identify ASAP.
  if (window.EC_USER && EC_USER.id) ec.identify(EC_USER);
})();
