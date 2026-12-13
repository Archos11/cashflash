/**
 * Modul Inti Antarmuka CashFlash (Core UI Framework).
 * Fungsi: Menyediakan state global terpusat, formatting mata uang & tanggal, pemanggil AJAX/fetch API, modal, toast, dan router navigasi role.
 * Terhubung dengan: public/app.php (halaman induk), user.js, pemantau.js, admin.js (view modul), app.js (orkestrator).
 */

(() => {
  'use strict';

  // Konfigurasi dan token keamanan CSRF dari meta tag
  const cfg = window.CASHFLASH || {};
  const csrf = cfg.csrf || document.querySelector('meta[name="csrf-token"]')?.content || '';
  const root = document.getElementById('app-content');
  const storageGet = (key, fallback = '') => {
    try { return window.localStorage.getItem(key) ?? fallback; } catch (_) { return fallback; }
  };
  const storageSet = (key, value) => {
    try { window.localStorage.setItem(key, value); } catch (_) { /* Storage may be disabled in private/embedded browsers. */ }
  };

  // State reaktif global untuk seluruh dashboard
  const state = {
    lang: storageGet('cashflash_lang', 'id') || 'id',
    user: null,
    role: null,
    data: {},
    summary: {},
    page: 'dashboard',
    admin: null,
    adminData: null,
    monitor: null,
    selectedOwner: null,
    selectedLinkId: null,
    ownerData: null,
    prices: null,
    pricesAt: null,
    chart: null,
    recorder: null,
    audioStream: null,
    audioBlob: null,
    audioMime: '',
    aiDraft: null,
    selectedBudgetMonth: '',
    userReports: [],
    myReportCount: 0,
    news: {
      category: 'all',
      portfolioOnly: false,
      items: [],
      fetchedAt: null,
      stale: false,
      loading: false,
      error: ''
    }
  };

  const roleLabels = { user: 'User', monitor: 'Pemantau', admin: 'Administrator' };

  // Kamus multibahasa ID / EN
  const i18n = {
    id: {
      lang: 'id',
      dateLocale: 'id-ID',
      greeting: 'Halo,',
      userFallback: 'Pengguna',
      spaceUser: 'RUANG KEUANGAN',
      spaceMonitor: 'RUANG PEMANTAU',
      spaceAdmin: 'ADMINISTRASI SISTEM',
      roles: { user: 'Pengguna', monitor: 'Pemantau', admin: 'Administrator' },
      titles: {
        dashboard: 'Dashboard',
        transactions: 'Transaksi',
        accounts: 'Akun & Kas',
        budgets: 'Budgeting',
        savings: 'Tabungan',
        debts: 'Hutang & Piutang',
        ai: 'Input dengan AI',
        crypto: 'Investasi Kripto',
        saham: 'Investasi Saham ID',
        news: 'Berita Pasar',
        reports: 'Laporan',
        settings: 'Pengaturan',
        monitor: 'Data Terhubung',
        users: 'Pengguna',
        links: 'Relasi Pemantauan',
        logs: 'Log Aktivitas'
      },
      nav: {
        overview: 'Ringkasan',
        dashboard: 'Dashboard',
        accounts: 'Akun & Kas',
        debit_credits: 'Debit & Kredit',
        transactions: 'Transaksi',
        debts: 'Hutang & Piutang',
        growth: 'Investasi',
        crypto: 'Kripto',
        saham: 'Saham ID',
        goals: 'Sasaran',
        savings: 'Tabungan',
        budgets: 'Budgeting',
        tools: 'Peralatan',
        news: 'Berita',
        reports: 'Laporan Pemantau',
        ai: 'Input AI',
        settings: 'Pengaturan',
        monitor: 'Pemantauan',
        users: 'Pengguna',
        links: 'Relasi',
        logs: 'Log Sistem'
      }
    },
    en: {
      lang: 'en',
      dateLocale: 'en-US',
      greeting: 'Hello,',
      userFallback: 'User',
      spaceUser: 'FINANCIAL SPACE',
      spaceMonitor: 'MONITOR SPACE',
      spaceAdmin: 'SYSTEM ADMINISTRATION',
      roles: { user: 'User', monitor: 'Monitor', admin: 'Administrator' },
      titles: {
        dashboard: 'Dashboard',
        transactions: 'Transactions',
        accounts: 'Accounts & Cash',
        budgets: 'Budgeting',
        savings: 'Savings',
        debts: 'Debts & Receivables',
        ai: 'AI Input',
        crypto: 'Crypto Investment',
        saham: 'ID Stocks',
        news: 'Market News',
        reports: 'Reports',
        settings: 'Settings',
        monitor: 'Connected Data',
        users: 'Users',
        links: 'Monitoring Relations',
        logs: 'Activity Logs'
      },
      nav: {
        overview: 'Overview',
        dashboard: 'Dashboard',
        accounts: 'Accounts & Cash',
        debit_credits: 'Debit&Credits',
        transactions: 'Transactions',
        debts: 'Debts & Loans',
        growth: 'Growth',
        crypto: 'Crypto',
        saham: 'ID Stocks',
        goals: 'Goals',
        savings: 'Savings',
        budgets: 'Budgeting',
        tools: 'Tools',
        news: 'News',
        reports: 'Monitor Reports',
        ai: 'AI Input',
        settings: 'Settings',
        monitor: 'Monitoring',
        users: 'Users',
        links: 'Relations',
        logs: 'System Logs'
      }
    }
  };

  // Struktur navigasi menu per peran pengguna (Dinamis sesuai bahasa)
  function getNavItems(role) {
    const t = (i18n[state.lang] || i18n.id).nav;
    if (role === 'user') {
      return [
        {
          id: 'overview',
          label: t.overview,
          icon: 'house-door',
          page: 'dashboard',
          children: [
            ['dashboard', 'grid-1x2', t.dashboard],
            ['accounts', 'wallet2', t.accounts]
          ]
        },
        {
          id: 'debit_credits',
          label: t.debit_credits,
          icon: 'credit-card-2-front',
          page: 'transactions',
          children: [
            ['transactions', 'arrow-left-right', t.transactions],
            ['debts', 'receipt', t.debts]
          ]
        },
        {
          id: 'growth',
          label: t.growth,
          icon: 'graph-up-arrow',
          page: 'crypto',
          children: [
            ['crypto', 'coin', t.crypto],
            ['saham', 'bar-chart-line', t.saham]
          ]
        },
        {
          id: 'goals',
          label: t.goals,
          icon: 'bullseye',
          page: 'savings',
          children: [
            ['savings', 'piggy-bank', t.savings],
            ['budgets', 'pie-chart', t.budgets]
          ]
        },
        {
          id: 'tools',
          label: t.tools,
          icon: 'sliders',
          page: 'reports',
          children: [
            ['news', 'newspaper', t.news],
            ['reports', 'shield-check', t.reports],
            ['ai', 'stars', t.ai],
            ['settings', 'gear', t.settings]
          ]
        }
      ];
    }
    if (role === 'monitor') {
      return [
        { id: 'dashboard', page: 'dashboard', icon: 'grid-1x2', label: t.overview },
        { id: 'monitor', page: 'monitor', icon: 'eye', label: t.monitor },
        { id: 'reports', page: 'reports', icon: 'flag', label: t.reports }
      ];
    }
    if (role === 'admin') {
      return [
        { id: 'dashboard', page: 'dashboard', icon: 'speedometer2', label: t.overview },
        { id: 'users', page: 'users', icon: 'people', label: t.users },
        { id: 'links', page: 'links', icon: 'diagram-3', label: t.links },
        { id: 'reports', page: 'reports', icon: 'clipboard2-check', label: 'Audit' },
        { id: 'logs', page: 'logs', icon: 'journal-text', label: t.logs }
      ];
    }
    return [];
  }

  const nav = {
    user: getNavItems('user'),
    monitor: getNavItems('monitor'),
    admin: getNavItems('admin')
  };

  // Judul halaman per rute
  const titles = {
    dashboard: 'Dashboard',
    transactions: 'Transaksi',
    accounts: 'Akun & Kas',
    budgets: 'Budgeting',
    savings: 'Tabungan',
    debts: 'Hutang & Piutang',
    ai: 'Input dengan AI',
    crypto: 'Investasi Kripto',
    saham: 'Investasi Saham ID',
    news: 'Berita Pasar',
    reports: 'Laporan',
    settings: 'Pengaturan',
    monitor: 'Data Terhubung',
    users: 'Pengguna',
    links: 'Relasi Pemantauan',
    logs: 'Log Aktivitas'
  };

  // Utilitas DOM dan formatting string/angka
  const $ = (s, p = document) => p.querySelector(s);
  const $$ = (s, p = document) => [...p.querySelectorAll(s)];
  const esc = (v) => String(v ?? '').replace(/[&<>'"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' }[c]));
  const n = (v) => Number(v || 0);
  const idr = (v) => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(n(v));
  const usd = (v) => new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD', maximumFractionDigits: 2 }).format(n(v));
  const date = (v) => v ? new Date(`${String(v).slice(0, 10)}T00:00:00`).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' }) : '—';
  const monthNow = () => { const d = new Date(); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-01`; };
  const initials = (name) => (String(name || 'K').trim().split(/\s+/).slice(0, 2).map(x => x[0]).join('') || 'K').toUpperCase();
  const roleName = () => (i18n[state.lang]?.roles || roleLabels)[state.role] || state.role;

  // Sinkronisasi status UI multibahasa
  function updateLangUI() {
    const lang = state.lang || 'id';
    const dict = i18n[lang] || i18n.id;
    const optId = $('#lang-opt-id');
    const optEn = $('#lang-opt-en');
    if (optId) optId.classList.toggle('active', lang === 'id');
    if (optEn) optEn.classList.toggle('active', lang === 'en');

    if ($('#today-label')) {
      try {
        $('#today-label').textContent = new Intl.DateTimeFormat(dict.dateLocale, { weekday: 'short', day: 'numeric', month: 'short' }).format(new Date());
      } catch (err) {
        $('#today-label').textContent = new Date().toDateString();
      }
    }

    const greetingWrap = $('.topbar-greeting-text');
    if (greetingWrap) {
      const uName = state.user?.name || dict.userFallback;
      greetingWrap.innerHTML = `${dict.greeting} <strong id="topbar-name">${esc(uName)}</strong>`;
    }
  }

  // Setel bahasa aktif (id / en) dan segarkan antarmuka
  function setLang(newLang) {
    state.lang = newLang === 'en' ? 'en' : 'id';
    storageSet('cashflash_lang', state.lang);
    updateLangUI();
    headerRender();
    if (typeof render === 'function') render();
  }

  // Bangun opsi dropdown HTML untuk akun rekening
  const accountOptions = (selected = '') => (state.data.accounts || []).map(a => `<option value="${a.id}" ${String(a.id) === String(selected) ? 'selected' : ''}>${esc(a.name)}</option>`).join('');

  // Tampilkan notifikasi toast mengambang
  const toast = (message, type = 'success') => {
    const el = document.createElement('div');
    el.className = `app-toast ${type === 'error' ? 'error' : type === 'info' ? 'info' : ''}`;
    el.textContent = message;
    $('#toast-stack')?.append(el);
    setTimeout(() => el.remove(), 4200);
  };

  // Pemanggil HTTP API terpusat dengan header CSRF otomatis
  async function api(action, { method = 'GET', data = null, body = null, formData = null, query = '', timeoutMs = 45000 } = {}) {
    const headers = { 'X-CSRF-Token': csrf };
    if (!formData) headers['Content-Type'] = 'application/json';
    const payload = data !== null ? data : body;
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), timeoutMs);
    try {
      const response = await fetch(`${cfg.api || 'api.php'}?action=${encodeURIComponent(action)}${query}`, {
        method,
        headers,
        credentials: 'same-origin',
        signal: controller.signal,
        body: method === 'GET' ? undefined : (formData || JSON.stringify(payload || {}))
      });
      const isJson = (response.headers.get('content-type') || '').includes('application/json');
      const result = isJson ? await response.json() : null;
      if (!response.ok || !result?.ok) {
        throw new Error(result?.message || `Permintaan gagal (HTTP ${response.status}).`);
      }
      return result;
    } catch (err) {
      if (err.name === 'AbortError') {
        throw new Error('Permintaan waktu habis (timeout). Coba lagi beberapa saat.');
      }
      throw err;
    } finally {
      clearTimeout(timer);
    }
  }

  // Komponen placeholder data kosong
  function empty(title, text, icon = 'bi-inbox') {
    return `<div class="empty-state"><i class="bi ${icon}"></i><strong>${esc(title)}</strong><span>${esc(text)}</span></div>`;
  }

  // Header intro setiap halaman
  function pageIntro(kicker, title, desc, action = '') {
    return `<div class="page-intro"><div><div class="eyebrow-line">${esc(kicker)}</div><h2>${esc(title)}</h2><p>${esc(desc)}</p></div>${action}</div>`;
  }

  // Kartu ringkasan angka statistik
  function stat(label, value, icon, note = '', tone = 'emas') {
    const rawVal = esc(String(value).replace(/<[^>]*>/g, ''));
    return `<article class="stat-card"><div class="stat-head"><span>${esc(label)}</span><span class="stat-icon ${tone}"><i class="bi bi-${icon}"></i></span></div><div class="stat-value" title="${rawVal}">${value}</div><div class="stat-note">${esc(note)}</div></article>`;
  }

  // Label pill status
  function pill(text, tone = 'neutral') {
    return `<span class="status-pill ${tone}">${esc(text)}</span>`;
  }

  // Warna aksen nominal mutasi
  function txTone(type) {
    return ['income', 'opening', 'unlock'].includes(type) ? 'positive' : ['expense', 'lock', 'purchase'].includes(type) ? 'negative' : 'neutral';
  }

  // Label teks untuk tipe mutasi
  function typeLabel(type) {
    return ({ income: 'Pemasukan', expense: 'Pengeluaran', transfer: 'Transfer', opening: 'Saldo awal', lock: 'Setoran tabungan', unlock: 'Pencairan tabungan', purchase: 'Pembelian tabungan' })[type] || type;
  }

  // Label teks untuk sumber input
  function methodLabel(source) {
    return ({ manual: 'Manual', ai_text: 'AI · Prompt', ai_voice: 'AI · Suara', import: 'Impor' })[source] || 'Manual';
  }

  // Render navigasi sidebar sesuai role pengguna (Gaya Referensi)
  function navRender() {
    const items = getNavItems(state.role);
    const dict = i18n[state.lang] || i18n.id;
    const navEl = $('#sidebar-nav');
    if (navEl) {
      state.expandedMenus = state.expandedMenus || {};
      navEl.innerHTML = items.map(item => {
        if (item.children) {
          const isChildActive = item.children.some(([cPage]) => state.page === cPage);
          const isDirectActive = state.page === item.page;
          const isParentActive = isDirectActive || isChildActive;
          const isExpanded = state.expandedMenus[item.id] !== undefined
            ? state.expandedMenus[item.id]
            : isChildActive;

          return `
            <div class="nav-item-expandable ${isExpanded ? 'open' : ''} ${isParentActive ? 'active-branch' : ''}">
              <div class="nav-pill-row" role="button" tabindex="0" title="${esc(item.label)}">
                <a class="nav-link-app ${isParentActive ? 'active' : ''}" href="#${item.page || item.children[0][0]}" data-page="${item.page || item.children[0][0]}" tabindex="-1">
                  <i class="bi bi-${esc(item.icon)}"></i>
                  <span>${esc(item.label)}</span>
                </a>
                <button type="button" class="nav-chevron-btn ${isExpanded ? 'rotated' : ''}" data-nav-toggle="${esc(item.id)}" aria-label="Toggle ${esc(item.label)}">
                  <i class="bi bi-chevron-down nav-chevron"></i>
                </button>
              </div>
              <div class="nav-submenu ${isExpanded ? 'show' : ''}">
                ${item.children.map(([cPage, cIcon, cLabel]) => `
                  <a class="nav-link-app nav-sublink ${state.page === cPage ? 'active' : ''}" href="#${cPage}" data-page="${cPage}">
                    <i class="bi bi-${cIcon}"></i>
                    <span>${esc(cLabel)}</span>
                  </a>
                `).join('')}
              </div>
            </div>`;
        }
        const page = item.page || item.id;
        return `
          <a class="nav-link-app ${state.page === page ? 'active' : ''}" href="#${page}" data-page="${page}">
            <i class="bi bi-${esc(item.icon)}"></i>
            <span>${esc(item.label)}</span>
          </a>`;
      }).join('');
    }
    // Navigasi cepat bawah (tampilan mobile). Tetap sinkron dengan peran pengguna.
    const bottomNavEl = $('#mobile-bottom-nav');
    if (bottomNavEl) {
      const quick = state.role === 'user'
        ? [
            ['dashboard', 'house-door', dict.nav.dashboard],
            ['transactions', 'arrow-left-right', dict.nav.transactions],
            ['budgets', 'pie-chart', dict.nav.budgets],
            ['accounts', 'wallet2', dict.nav.accounts]
          ]
        : state.role === 'monitor'
          ? [
              ['dashboard', 'grid-1x2', dict.nav.dashboard],
              ['monitor', 'eye', dict.nav.monitor],
              ['reports', 'flag', dict.nav.reports]
            ]
          : [
              ['dashboard', 'speedometer2', dict.nav.dashboard],
              ['users', 'people', dict.nav.users],
              ['reports', 'clipboard2-check', 'Audit'],
              ['logs', 'journal-text', dict.nav.logs]
            ];

      bottomNavEl.innerHTML = quick.map(([page, icon, label]) => `
        <a class="bottom-nav-item ${state.page === page ? 'active' : ''}" href="#${page}" data-page="${page}" ${state.page === page ? 'aria-current="page"' : ''}>
          <i class="bi bi-${esc(icon)}" aria-hidden="true"></i>
          <span>${esc(label)}</span>
        </a>`).join('');
    }

    if ($('#profile-name')) $('#profile-name').textContent = state.user?.name || dict.userFallback;
    if ($('#profile-role')) $('#profile-role').textContent = roleName();
    if ($('#profile-avatar')) $('#profile-avatar').textContent = initials(state.user?.name);
    if ($('#topbar-name')) $('#topbar-name').textContent = state.user?.name || dict.userFallback;
    if ($('#topbar-avatar')) $('#topbar-avatar').textContent = initials(state.user?.name);
    updateLangUI();
  }

  // Delegasi klik tombol toggle accordion menu sidebar & ganti bahasa
  document.addEventListener('click', (e) => {
    // 1. Tombol ganti bahasa (ID / EN)
    const langBtn = e.target.closest('#lang-switch-btn');
    if (langBtn) {
      e.preventDefault();
      setLang(state.lang === 'id' ? 'en' : 'id');
      return;
    }

    // 2. Klik pada baris parent menu ber-submenu: toggle buka / tutup langsung
    const pillRow = e.target.closest('.nav-item-expandable .nav-pill-row');
    if (pillRow) {
      e.preventDefault();
      e.stopPropagation();
      const parentEl = pillRow.closest('.nav-item-expandable');
      const toggleBtn = parentEl.querySelector('[data-nav-toggle]');
      const menuId = toggleBtn ? toggleBtn.dataset.navToggle : null;
      if (!menuId) return;

      state.expandedMenus = state.expandedMenus || {};
      const currentlyOpen = parentEl.classList.contains('open');
      state.expandedMenus[menuId] = !currentlyOpen;
      navRender();
      return;
    }
  });

  // Render bar judul dan breadcrumb atas
  function headerRender() {
    const dict = i18n[state.lang] || i18n.id;
    if ($('#page-heading')) $('#page-heading').textContent = dict.titles[state.page] || titles[state.page] || 'Dashboard';
    if ($('#breadcrumb-label')) $('#breadcrumb-label').textContent = state.role === 'user' ? dict.spaceUser : state.role === 'monitor' ? dict.spaceMonitor : dict.spaceAdmin;
    navRender();
  }

  // Render antarmuka utama sesuai halaman aktif dan sub-modul peran
  function render() {
    headerRender();
    const userMod = window.CashFlashUser;
    const monitorMod = window.CashFlashPemantau;
    const adminMod = window.CashFlashAdmin;

    if (state.role === 'user' && userMod) {
      const renderMap = {
        dashboard: userMod.renderUserDashboard,
        transactions: userMod.renderTransactions,
        accounts: userMod.renderAccounts,
        budgets: userMod.renderBudgets,
        savings: userMod.renderSavings,
        debts: userMod.renderDebts,
        ai: userMod.renderAI,
        crypto: userMod.renderCrypto,
        saham: userMod.renderSaham,
        news: window.CashFlashNews?.renderNews,
        reports: userMod.renderUserReports,
        settings: userMod.renderSettings
      };
      (renderMap[state.page] || userMod.renderUserDashboard)();
    } else if (state.role === 'monitor' && monitorMod) {
      const renderMap = {
        dashboard: monitorMod.renderMonitorDashboard,
        monitor: monitorMod.renderMonitor,
        reports: monitorMod.renderMonitorReports
      };
      (renderMap[state.page] || monitorMod.renderMonitorDashboard)();
    } else if (state.role === 'admin' && adminMod) {
      const renderMap = {
        dashboard: adminMod.renderAdminDashboard,
        users: adminMod.renderAdminUsers,
        links: adminMod.renderAdminLinks,
        reports: adminMod.renderAdminReports,
        logs: adminMod.renderAdminLogs
      };
      (renderMap[state.page] || adminMod.renderAdminDashboard)();
    }

    if (window.CashFlashDrawer?.close) {
      window.CashFlashDrawer.close();
    } else {
      $('#app-sidebar')?.classList.remove('open');
      $('#sidebar-backdrop')?.classList.remove('show');
      $('#mobile-menu')?.setAttribute('aria-expanded', 'false');
    }
  }

  // Muat ulang data terbaru dari backend lewat bootstrap API
  async function reload() {
    const b = await api('app.bootstrap');
    state.user = b.user;
    state.role = b.role;
    if (b.role === 'user') {
      state.data = b.data;
      state.summary = b.summary;
    } else if (b.role === 'monitor') {
      state.monitor = b;
    } else {
      state.admin = { counts: b.counts };
    }
    render();
  }

  // Pindah halaman pada Single Page App
  function navigate(page) {
    state.page = page;
    state.selectedOwner = null;
    state.selectedLinkId = null;
    if (location.hash !== `#${page}`) history.replaceState(null, '', `#${page}`);
    render();
  }

  // Bangun tabel HTML baris riwayat transaksi
  function transactionRows(rows, allowDelete = false) {
    if (!rows?.length) return empty('Belum ada transaksi', 'Transaksi yang kamu catat akan muncul di sini.', 'bi-arrow-left-right');

    const txMeta = tx => {
      const special = ['opening', 'lock', 'unlock', 'purchase'].includes(tx.type);
      const icon = tx.type === 'purchase'
        ? 'bag-check'
        : tx.type === 'income' || tx.type === 'unlock' || tx.type === 'opening'
          ? 'arrow-down-left'
          : tx.type === 'expense' || tx.type === 'lock'
            ? 'arrow-up-right'
            : 'arrow-left-right';
      const sign = ['income', 'opening', 'unlock'].includes(tx.type) ? '+' : ['expense', 'lock', 'purchase'].includes(tx.type) ? '-' : '';
      const accountText = tx.type === 'transfer'
        ? `${esc(tx.account_name || '—')} → ${esc(tx.destination_account_name || '—')}`
        : tx.type === 'purchase'
          ? esc(tx.savings_goal_name ? `Tabungan · ${tx.savings_goal_name}` : 'Dana Tabungan')
          : esc(tx.account_name || '—');
      const tone = txTone(tx.type);
      const amountClass = tone === 'positive' ? 'amount-positive' : tone === 'negative' ? 'amount-negative' : '';
      return { special, icon, sign, accountText, amountClass };
    };

    const tableRows = rows.map(tx => {
      const m = txMeta(tx);
      return `<tr><td><div class="d-flex align-items-center gap-2"><span class="list-item-icon" style="width:29px;height:29px"><i class="bi bi-${m.icon}"></i></span><div><div class="primary-cell">${esc(tx.description || tx.category)}</div><div class="secondary-cell">${typeLabel(tx.type)} · ${esc(tx.category)} · ${methodLabel(tx.source)}</div></div></div></td><td>${date(tx.occurred_at)}</td><td>${m.accountText}</td><td class="${m.amountClass}">${m.sign}${idr(tx.amount)}</td>${allowDelete ? `<td><div class="d-flex gap-1">${!m.special ? `<button class="action-icon" data-action="edit-transaction" data-id="${tx.id}" title="Edit transaksi"><i class="bi bi-pencil"></i></button>` : ''}<button class="action-icon" data-action="delete-transaction" data-id="${tx.id}" title="Batalkan transaksi"><i class="bi bi-trash3"></i></button></div></td>` : ''}</tr>`;
    }).join('');

    const cardItems = rows.map(tx => {
      const m = txMeta(tx);
      const actions = allowDelete ? `<div class="kf-tx-actions">${!m.special ? `<button class="action-icon" data-action="edit-transaction" data-id="${tx.id}" title="Edit transaksi"><i class="bi bi-pencil"></i></button>` : ''}<button class="action-icon" data-action="delete-transaction" data-id="${tx.id}" title="Batalkan transaksi"><i class="bi bi-trash3"></i></button></div>` : '';
      return `<article class="kf-tx-card">
        <span class="kf-tx-icon"><i class="bi bi-${m.icon}"></i></span>
        <div class="kf-tx-copy">
          <strong>${esc(tx.description || tx.category)}</strong>
          <span>${date(tx.occurred_at)} · ${esc(tx.category)}</span>
          <span>${m.accountText}</span>
        </div>
        <div class="kf-tx-right">
          <strong class="${m.amountClass}">${m.sign}${idr(tx.amount)}</strong>
          <span>${esc(typeLabel(tx.type))}</span>
          ${actions}
        </div>
      </article>`;
    }).join('');

    return `<div class="table-wrap kf-table-desktop"><table class="table"><thead><tr><th>Transaksi</th><th>Tanggal</th><th>Akun</th><th>Nominal</th>${allowDelete ? '<th>Aksi</th>' : ''}</tr></thead><tbody>${tableRows}</tbody></table></div>
      <div class="kf-card-list">${cardItems}</div>`;
  }

  // Buka modal dialog Bootstrap dengan judul dan konten dinamis
  function openModal(title, body) {
    const el = $('#app-modal');
    const modalContent = $('#app-modal-content');
    if (!el || !modalContent) return;
    modalContent.innerHTML = `<div class="modal-header"><h5 class="modal-title font-display">${esc(title)}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div><div class="modal-body">${body}</div>`;
    bootstrap.Modal.getOrCreateInstance(el).show();
  }

  // Unduh blob data sebagai berkas di browser
  function downloadBlob(blob, name) {
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = name;
    a.click();
    URL.revokeObjectURL(url);
  }

  // Ekspor mutasi transaksi ke file spreadsheet CSV
  function exportCsv() {
    const rows = state.data.transactions || [];
    const csv = [['Tanggal', 'Jenis', 'Kategori', 'Keterangan', 'Nominal', 'Akun', 'Sumber'], ...rows.map(t => [t.occurred_at, typeLabel(t.type), t.category, t.description || '', t.amount, t.account_name || '', methodLabel(t.source)])];
    const blob = new Blob(['\ufeff' + csv.map(row => row.map(v => '"' + String(v ?? '').replace(/"/g, '""') + '"').join(';')).join('\r\n')], { type: 'text/csv;charset=utf-8' });
    downloadBlob(blob, 'cashflash-transaksi.csv');
  }

  // Ekspor seluruh data keuangan ke cadangan JSON
  function exportJson() {
    const blob = new Blob([JSON.stringify({
      exported_at: new Date().toISOString(),
      user: state.user,
      accounts: state.data.accounts,
      transactions: state.data.transactions,
      budgets: state.data.budgets,
      savings: state.data.savings,
      debts: state.data.debts,
      wallets: state.data.wallets,
      crypto_assets: state.data.crypto_assets,
      crypto_trades: state.data.crypto_trades,
      stock_assets: state.data.stock_assets,
      stock_trades: state.data.stock_trades
    }, null, 2)], { type: 'application/json' });
    downloadBlob(blob, 'cashflash-backup.json');
  }

  // Ekspos objek ke global window
  window.CashFlashState = state;
  window.state = state;
  window.api = api;
  window.esc = esc;
  window.idr = idr;
  window.toast = toast;
  window.reload = reload;
  window.render = render;
  window.openModal = openModal;
  window.setLang = setLang;
  window.i18n = i18n;
  window.CashFlashInti = {
    $, $$, esc, n, idr, usd, date, monthNow, initials, roleName,
    accountOptions, toast, api, empty, pageIntro, stat, pill, txTone,
    typeLabel, methodLabel, navRender, headerRender, render, reload,
    navigate, transactionRows, openModal, downloadBlob, exportCsv, exportJson,
    root, titles, nav, i18n, setLang
  };
})();
