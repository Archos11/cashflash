/**
 * Modul View Berita Pasar CashFlash (Tools > Berita).
 * Fungsi: Merender daftar berita Yahoo Finance dengan filter kategori, filter portofolio,
 * status cache, dan penanda aset yang dimiliki pengguna.
 * Terhubung dengan: inti.js (state & helper), app.php (shell dashboard), api market.news.
 */

(() => {
  'use strict';

  const state = window.CashFlashState;
  const { $, esc, api, toast, empty, pageIntro, stat } = window.CashFlashInti;
  const root = document.getElementById('app-content');

  const CACHE_MS = 5 * 60 * 1000;
  const REFRESH_THROTTLE_MS = 30 * 1000;
  const memory = new Map();
  let lastForceAt = 0;

  const dict = () => window.i18n?.[state.lang] || window.i18n?.id || {};
  const label = (id, en) => (state.lang === 'en' ? en : id);
  const cacheKey = (category, portfolioOnly) => `${category}|${portfolioOnly ? 1 : 0}`;

  // Format waktu relatif berbasis bahasa aktif
  function relativeTime(value) {
    const ts = Date.parse(String(value || ''));
    if (!Number.isFinite(ts)) return '—';
    const minutes = Math.max(0, Math.floor((Date.now() - ts) / 60000));
    if (minutes < 1) return label('baru saja', 'just now');
    if (minutes < 60) return `${minutes} ${label('menit lalu', 'min ago')}`;
    const hours = Math.floor(minutes / 60);
    if (hours < 24) return `${hours} ${label('jam lalu', 'hours ago')}`;
    const days = Math.floor(hours / 24);
    if (days < 30) return `${days} ${label('hari lalu', 'days ago')}`;
    return new Date(ts).toLocaleDateString(dict().dateLocale || 'id-ID', {
      day: '2-digit', month: 'short', year: 'numeric'
    });
  }

  const categoryLabel = (category) => ({
    all: label('Semua', 'All'),
    crypto: label('Kripto', 'Crypto'),
    stock: label('Saham ID', 'ID Stocks')
  })[category] || label('Semua', 'All');

  const safeUrl = (value) => {
    const url = String(value || '').trim();
    return /^https?:\/\//i.test(url) ? url : '';
  };

  // Ambil data dari endpoint market.news (cache modul 5 menit, cache server 5 menit)
  async function fetchNews(force = false) {
    const ns = state.news;
    const key = cacheKey(ns.category, ns.portfolioOnly);
    const saved = memory.get(key);

    if (!force && saved && Date.now() - saved.at < CACHE_MS) {
      applyResult(saved.result);
      return;
    }

    ns.loading = true;
    ns.error = '';
    renderShell();

    try {
      const query = `&category=${encodeURIComponent(ns.category)}&portfolio=${ns.portfolioOnly ? 1 : 0}&limit=18${force ? '&force=1' : ''}`;
      const result = await api('market.news', { query });
      memory.set(key, { at: Date.now(), result });
      applyResult(result);
    } catch (err) {
      ns.error = err?.message || label('Berita gagal dimuat.', 'News could not be loaded.');
      ns.loading = false;
      renderShell();
    }
  }

  function applyResult(result) {
    const ns = state.news;
    ns.items = Array.isArray(result?.news) ? result.news : [];
    ns.fetchedAt = result?.fetched_at || null;
    ns.stale = Boolean(result?.stale);
    ns.loading = false;
    ns.error = '';
    renderShell();
  }

  // Skeleton saat memuat
  function skeleton() {
    return `<div class="news-list" aria-busy="true">${Array.from({ length: 4 }, () => `
      <article class="news-card news-skeleton">
        <div class="news-card-thumb"><i class="bi bi-newspaper" aria-hidden="true"></i></div>
        <div class="news-card-body"><div class="news-skeleton-line wide"></div><div class="news-skeleton-line"></div><div class="news-skeleton-line short"></div></div>
      </article>`).join('')}</div>`;
  }

  // Daftar kartu berita
  function newsList(items) {
    return `<div class="news-list">${items.map((item) => {
      const url = safeUrl(item.url);
      const thumb = safeUrl(item.thumbnail);
      const tags = Array.isArray(item.matched_assets) ? item.matched_assets.slice(0, 4) : [];
      const title = esc(item.title || '');
      const summary = esc(item.summary || '');
      const publisher = esc(item.publisher || 'Yahoo Finance');
      const isCrypto = item.category === 'crypto';
      return `<article class="news-card">
        <div class="news-card-thumb">
          <i class="bi bi-newspaper" aria-hidden="true"></i>
          ${thumb ? `<img src="${esc(thumb)}" alt="" loading="lazy" referrerpolicy="no-referrer">` : ''}
        </div>
        <div class="news-card-body">
          <div class="news-card-top">
            <span class="news-category ${isCrypto ? 'crypto' : 'stock'}">
              <i class="bi bi-${isCrypto ? 'coin' : 'bar-chart-line'}" aria-hidden="true"></i> ${esc(isCrypto ? label('Kripto', 'Crypto') : label('Saham ID', 'ID Stocks'))}
            </span>
            ${item.in_portfolio ? `<span class="status-pill warning"><i class="bi bi-briefcase" aria-hidden="true"></i> ${label('Di portofolio', 'In portfolio')}</span>` : ''}
          </div>
          ${url ? `<h4 class="news-card-title"><a href="${esc(url)}" target="_blank" rel="noopener noreferrer">${title}</a></h4>` : `<h4 class="news-card-title">${title}</h4>`}
          ${summary ? `<p class="news-card-summary">${summary}</p>` : ''}
          <div class="news-card-meta">
            <span><i class="bi bi-building" aria-hidden="true"></i> ${publisher}</span>
            <span><i class="bi bi-clock-history" aria-hidden="true"></i> ${esc(relativeTime(item.published_at))}</span>
            ${tags.length ? `<span class="news-tags">${tags.map((tag) => `<span class="news-tag">${esc(tag)}</span>`).join('')}</span>` : ''}
          </div>
        </div>
      </article>`;
    }).join('')}</div>`;
  }

  // Bangun seluruh halaman News memakai komponen yang sudah ada
  function renderShell() {
    if (state.role !== 'user' || !root) return;

    const ns = state.news;
    const items = Array.isArray(ns.items) ? ns.items : [];
    const portfolioCount = items.filter((item) => item.in_portfolio).length;
    const ownedCrypto = Array.isArray(state.data?.crypto_assets) ? state.data.crypto_assets.length : 0;
    const ownedStocks = Array.isArray(state.data?.stock_assets) ? state.data.stock_assets.length : 0;

    root.innerHTML = `${pageIntro(
      label('ANALISIS & LITERASI INVESTASI', 'ANALYSIS & INVESTMENT LITERACY'),
      label('Berita Pasar', 'Market News'),
      label('Berita kripto dan saham Indonesia dari Yahoo Finance sebagai bahan analisis dan literasi investasi Anda.', 'Crypto and Indonesian stock news from Yahoo Finance to support your analysis and investment literacy.'),
      `<button type="button" class="btn-primary-soft" data-news-action="refresh" ${ns.loading ? 'disabled' : ''}><i class="bi bi-arrow-clockwise" aria-hidden="true"></i> ${label('Perbarui', 'Refresh')}</button>`
    )}
      ${ns.stale ? `<div class="callout warning mb-3"><strong>${label('Mode data terakhir', 'Last saved data')}:</strong> ${label('Yahoo Finance sementara tidak dapat dihubungi; menampilkan berita tersimpan.', 'Yahoo Finance is temporarily unreachable; showing saved news.')}</div>` : ''}
      ${ns.error ? `<div class="callout danger mb-3"><strong>${label('Gagal memuat berita', 'Failed to load news')}:</strong> ${esc(ns.error)} <button type="button" class="btn-outline-soft btn-sm ms-2" data-news-action="refresh">${label('Coba lagi', 'Retry')}</button></div>` : ''}

      <div class="news-stat-grid">
        ${stat(label('Total Berita', 'Total News'), items.length, 'newspaper', label('Sumber: Yahoo Finance', 'Source: Yahoo Finance'), 'emas')}
        ${stat(label('Terkait Portofolio', 'In Portfolio'), portfolioCount, 'briefcase', label('Berita yang menyentuh aset Anda', 'News matching your assets'), 'hijau')}
        ${stat(label('Kategori Aktif', 'Active Category'), categoryLabel(ns.category), 'filter', label('Filter berita saat ini', 'Current news filter'), 'biru')}
        ${stat(label('Diperbarui', 'Updated'), ns.fetchedAt ? relativeTime(ns.fetchedAt) : '—', 'clock-history', label('Waktu ambil data', 'Data fetch time'), 'rose')}
      </div>

      <section class="panel news-panel">
        <div class="panel-head news-toolbar">
          <div>
            <h3 class="panel-title">${label('Ragam Berita', 'News Feed')}</h3>
            <div class="panel-subtitle">${label(`Aset terpantau: ${ownedCrypto} kripto · ${ownedStocks} saham`, `Tracked assets: ${ownedCrypto} crypto · ${ownedStocks} stocks`)}</div>
          </div>
          <div class="news-filters" role="group" aria-label="${label('Filter kategori berita', 'News category filter')}">
            ${['all', 'crypto', 'stock'].map((cat) => `
              <button type="button" class="news-filter-btn ${ns.category === cat ? 'active' : ''}" data-news-action="category" data-category="${cat}" aria-pressed="${ns.category === cat}">${esc(categoryLabel(cat))}</button>
            `).join('')}
            <button type="button" class="news-filter-btn portfolio ${ns.portfolioOnly ? 'active' : ''}" data-news-action="portfolio" aria-pressed="${ns.portfolioOnly}">
              <i class="bi bi-briefcase" aria-hidden="true"></i> ${label('Aset saya', 'My assets')}
            </button>
          </div>
        </div>
        ${ns.loading && !items.length ? skeleton() : (items.length ? newsList(items) : empty(
          label('Belum ada berita', 'No news available'),
          label('Coba ganti filter atau perbarui berita.', 'Try another filter or refresh the news.'),
          'bi-newspaper'
        ))}
      </section>

      <div class="callout mt-3">
        <strong>${label('Untuk literasi investasi', 'For investment literacy')}:</strong>
        ${label('Berita ini adalah bahan analisis, bukan nasihat investasi. Bandingkan dengan', 'This news is analysis material, not investment advice. Compare it with')}
        <a class="fw-bold" href="#crypto" data-page="crypto">${label('portofolio kripto', 'crypto portfolio')}</a> ${label('dan', 'and')}
        <a class="fw-bold" href="#saham" data-page="saham">${label('portofolio saham', 'stock portfolio')}</a> ${label('sebelum mengambil keputusan.', 'before making a decision.')}
      </div>`;

    bind();
  }

  // Delegasi event lokal khusus modul ini (tidak bentrok dengan data-action global)
  function bind() {
    root.querySelectorAll('[data-news-action]').forEach((button) => {
      button.addEventListener('click', async () => {
        const kind = button.dataset.newsAction;
        if (kind === 'category') await setCategory(button.dataset.category);
        if (kind === 'portfolio') await togglePortfolio();
        if (kind === 'refresh') await refresh();
      });
    });
  }

  async function setCategory(category) {
    if (!['all', 'crypto', 'stock'].includes(category)) return;
    if (state.news.category === category) return;
    state.news.category = category;
    state.news.items = [];
    await fetchNews();
  }

  async function togglePortfolio() {
    state.news.portfolioOnly = !state.news.portfolioOnly;
    state.news.items = [];
    await fetchNews();
  }

  async function refresh() {
    const now = Date.now();
    if (now - lastForceAt < REFRESH_THROTTLE_MS) {
      toast(label('Tunggu beberapa detik sebelum menyegarkan lagi.', 'Please wait a few seconds before refreshing again.'), 'info');
      return;
    }
    lastForceAt = now;
    await fetchNews(true);
  }

  // Renderer dipanggil oleh inti.js saat state.page === 'news'
  async function renderNews() {
    renderShell();
    await fetchNews();
  }

  window.CashFlashNews = { renderNews, setCategory, togglePortfolio, refresh };
})();
