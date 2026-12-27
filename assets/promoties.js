(() => {
  const promotion = document.querySelector('[data-promotion-endpoint]');
  if (!promotion || !promotion.dataset.promotionEndpoint) return;
  const campaign = new URLSearchParams(location.search).get('promotie') || '';
  const record = (event) => {
    const body = JSON.stringify({ event, campaign: campaign.slice(0, 64) });
    const json = new Blob([body], { type: 'application/json' });
    if (navigator.sendBeacon && navigator.sendBeacon(promotion.dataset.promotionEndpoint, json)) return;
    fetch(promotion.dataset.promotionEndpoint, { method: 'POST', body: json, keepalive: true, credentials: 'omit' }).catch(() => {});
  };
  record('bezoek');
  for (const link of promotion.querySelectorAll('[data-promotion-click]')) {
    link.addEventListener('click', () => record(link.dataset.promotionClick));
    link.addEventListener('auxclick', (event) => {
      if (event.button === 1) record(link.dataset.promotionClick);
    });
  }
})();
