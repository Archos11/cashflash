/**
 * Pengorkestrasi Utama Aplikasi Frontend CashFlash (Application Orchestrator).
 * Fungsi: Menghubungkan modul inti (inti.js), tampilan user (user.js), pemantau (pemantau.js), dan admin (admin.js),
 * serta menangani dispatching event form dan tombol interaktif.
 * Terhubung dengan: public/app.php (halaman induk), inti.js, user.js, pemantau.js, admin.js.
 */

(() => {
  'use strict';

  const state = window.CashFlashState;
  const {
    $, $$, esc, idr, accountOptions, toast, api, reload, render,
    navigate, openModal, exportCsv, exportJson, transactionRows
  } = window.CashFlashInti;

  const root = document.getElementById('app-content');

  // Tangani pengiriman data dari seluruh formulir aplikasi
  async function submitForm(form) {
    const kind = form.dataset.form;
    const d = Object.fromEntries(new FormData(form).entries());
    const send = async (action, data = d) => api(action, { method: 'POST', data });

    try {
      // Simpan atau perbarui transaksi manual
      if (kind === 'transaction' || kind === 'transaction-edit') {
        if (d.type === 'transfer' && !d.destination_account_id) throw new Error('Pilih akun tujuan transfer.');
        const data = { ...d, amount: Number(d.amount) };
        if (kind === 'transaction-edit') {
          data.id = Number(form.dataset.id);
          await send('transactions.update', data);
        } else {
          await send('transactions.create', data);
        }
      }
      // Simpan pembaruan profil user
      if (kind === 'profile') await send('profile.update', { name: d.name.trim() });
      // Simpan atau edit akun kas/bank
      if (kind === 'account') await send('accounts.save', { ...d, balance: Number(d.balance || 0) });
      if (kind === 'account-edit') await send('accounts.save', { ...d, id: Number(form.dataset.id) });
      // Simpan anggaran bulanan
      if (kind === 'budget') await send('budgets.save', { ...d, month: d.month + '-01', limit_amount: Number(d.limit_amount) });
      // Simpan target tabungan, setor, atau cairkan dana tabungan
      if (kind === 'savings') await send('savings.save', { ...d, target_amount: Number(d.target_amount) });
      if (kind === 'saving-contribute') await send('savings.contribute', { id: Number(form.dataset.id), account_id: Number(d.account_id), amount: Number(d.amount) });
      if (kind === 'saving-withdraw') await send('savings.withdraw', { id: Number(form.dataset.id), account_id: Number(d.account_id), amount: Number(d.amount) });
      // Simpan hutang atau bayar cicilan/pelunasan
      if (kind === 'debt') await send('debts.save', { ...d, total_amount: Number(d.total_amount) });
      if (kind === 'debt-pay') await send('debts.payment', { ...d, id: Number(form.dataset.id), amount: Number(d.amount), account_id: Number(d.account_id) });
      // Hubungkan pemantau lewat kode undangan
      if (kind === 'connect-monitor') await send('monitor.connect', { code: d.code.toUpperCase() });
      // Ajukan laporan kejanggalan dari pemantau
      if (kind === 'monitor-report') await send('reports.create', { ...d, monitor_link_id: Number(state.selectedLinkId), transaction_id: d.transaction_id ? Number(d.transaction_id) : null });
      // Ekstraksi teks AI
      if (kind === 'ai-text') { await window.CashFlashUser.parseAI(d.text); return; }
      // Konfirmasi draft hasil analisis AI
      if (kind === 'ai-confirm') {
        if (d.type === 'transfer' && !d.destination_account_id) throw new Error('Pilih akun tujuan transfer.');
        await send('ai.confirm', {
          draft_id: Number(form.dataset.draftId),
          type: d.type,
          amount: Number(d.amount),
          category: d.category,
          occurred_at: d.occurred_at,
          description: d.description,
          account_id: Number(d.account_id),
          destination_account_id: d.destination_account_id ? Number(d.destination_account_id) : null
        });
        state.aiDraft = null;
      }
      // Simpan public wallet dan kepemilikan aset kripto
      if (kind === 'wallet') await send('crypto.wallet.save', d);
      if (kind === 'holding') await send('crypto.holding.save', { ...d, quantity: Number(d.quantity), average_buy_price_usd: Number(d.average_buy_price_usd), wallet_id: d.wallet_id ? Number(d.wallet_id) : null });
      if (kind === 'crypto-trade') await send('crypto.trade', {
        ...d,
        symbol: d.symbol || (d.asset_id ? (state.data.crypto_assets || []).find(a => Number(a.id) === Number(d.asset_id))?.symbol : 'BTC'),
        asset_id: d.asset_id ? Number(d.asset_id) : null,
        account_id: d.account_id ? Number(d.account_id) : null,
        amount_idr: d.amount_idr ? Number(d.amount_idr) : null,
        quantity: Number(d.quantity),
        price_usd: Number(d.price_usd),
        fee_usd: Number(d.fee_usd || 0)
      });
      // Catat transaksi entry saham IDX/BEI
      if (kind === 'stock-trade') {
        const symbol = (d.custom_symbol || d.symbol || '').toUpperCase().trim();
        await send('investments.trade', {
          asset_type: 'stock',
          symbol: symbol,
          side: d.side,
          lots: Number(d.lots),
          price_idr: Number(d.price_idr),
          fee_idr: Number(d.fee_idr || 0),
          account_id: Number(d.account_id),
          trade_date: d.trade_date || null,
          note: d.note || null
        });
      }
      // Unggah berkas bukti laporan
      if (kind === 'evidence') {
        const fd = new FormData(form);
        fd.append('report_id', form.dataset.id);
        await api('reports.evidence', { method: 'POST', formData: fd });
      }

      toast('Perubahan berhasil disimpan.');
      if (form.closest('.modal')) bootstrap.Modal.getInstance(form.closest('.modal'))?.hide();
      await reload();
    } catch (e) {
      toast(e.message, 'error');
    }
  }

  // Tangani seluruh tombol aksi interaktif (data-action)
  async function doAction(button) {
    const action = button.dataset.action;
    const id = Number(button.dataset.id);

    try {
      // Salin anggaran bulan lalu
      if (action === 'copy-budget-prev') {
        const month = (state.selectedBudgetMonth || window.CashFlashInti.monthNow().slice(0, 7)) + '-01';
        const result = await api('budgets.copy_previous', { method: 'POST', data: { month } });
        toast(result.message);
        await reload();
        state.page = 'budgets';
        window.CashFlashUser.renderBudgets();
      }
      // Beli target tabungan yang sudah tercapai
      if (action === 'buy-saving') {
        const saving = (state.data.savings || []).find(s => Number(s.id) === id);
        if (!saving) throw new Error('Target tabungan tidak ditemukan.');
        const current = Number(saving.current_amount || 0);
        const target = Number(saving.target_amount || 0);
        const remaining = Math.max(0, current - target);
        const confirmText = remaining > 0
          ? `Beli target "${saving.name}" sebesar ${idr(target)}? Sisa saldo ${idr(remaining)} akan tetap tersimpan di tabungan.`
          : `Beli target "${saving.name}" sebesar ${idr(target)}? Saldo tabungan akan menjadi Rp 0.`;
        if (!confirm(confirmText)) return;
        const result = await api('savings.purchase', { method: 'POST', data: { id } });
        toast(result.message || 'Target tabungan berhasil dibeli.');
        await reload();
      }
      // Batalkan transaksi
      if (action === 'delete-transaction') {
        if (!confirm('Batalkan transaksi ini? Saldo akun akan disesuaikan.')) return;
        await api('transactions.delete', { method: 'POST', data: { id } });
        toast('Transaksi dibatalkan.');
        await reload();
      }
      // Buka modal edit transaksi
      if (action === 'edit-transaction') {
        const tx = (state.data.transactions || []).find(t => Number(t.id) === id);
        if (!tx) throw new Error('Transaksi tidak ditemukan.');
        const catOpts = ['Makanan', 'Minuman', 'Transportasi', 'Belanja', 'Tagihan', 'Gaji', 'Investasi', 'Lainnya']
          .map(c => `<option value="${c}" ${c.toLowerCase() === String(tx.category).toLowerCase() ? 'selected' : ''}>${c}</option>`)
          .join('');
        openModal('Edit Transaksi', `<form data-form="transaction-edit" data-id="${id}">
          <div class="form-grid">
            <div class="form-field"><label class="form-label">Jenis</label><select class="form-select" name="type"><option value="income" ${tx.type === 'income' ? 'selected' : ''}>Pemasukan</option><option value="expense" ${tx.type === 'expense' ? 'selected' : ''}>Pengeluaran</option><option value="transfer" ${tx.type === 'transfer' ? 'selected' : ''}>Transfer</option></select></div>
            <div class="form-field"><label class="form-label">Nominal (Rp)</label><input class="form-control" name="amount" type="number" min="1" value="${tx.amount}" required></div>
            <div class="form-field"><label class="form-label">Kategori</label><select class="form-select" name="category" required>${catOpts}</select></div>
            <div class="form-field"><label class="form-label">Tanggal</label><input class="form-control" name="occurred_at" type="date" value="${String(tx.occurred_at).slice(0, 10)}" required></div>
            <div class="form-field"><label class="form-label">Akun Sumber / Tujuan</label><select class="form-select" name="account_id">${accountOptions(tx.account_id)}</select></div>
            <div class="form-field"><label class="form-label">Akun Tujuan Transfer</label><select class="form-select" name="destination_account_id"><option value="">Tidak digunakan</option>${accountOptions(tx.destination_account_id)}</select></div>
            <div class="form-field full"><label class="form-label">Keterangan</label><input class="form-control" name="description" value="${esc(tx.description || '')}"></div>
          </div>
          <div class="form-actions mt-3"><button class="btn-primary-soft">Simpan Perubahan</button></div>
        </form>`);
      }
      // Buka modal edit akun rekening
      if (action === 'edit-account') {
        const a = (state.data.accounts || []).find(x => Number(x.id) === id);
        if (!a) throw new Error('Akun tidak ditemukan.');
        openModal('Edit Akun', `<form data-form="account-edit" data-id="${id}">
          <div class="form-field mb-3"><label class="form-label">Nama Akun</label><input class="form-control" name="name" value="${esc(a.name)}" required></div>
          <div class="form-field mb-3"><label class="form-label">Jenis Akun</label><select class="form-select" name="account_type"><option value="bank" ${a.account_type === 'bank' ? 'selected' : ''}>Rekening Bank</option><option value="cash" ${a.account_type === 'cash' ? 'selected' : ''}>Tunai</option><option value="ewallet" ${a.account_type === 'ewallet' ? 'selected' : ''}>Dompet Digital</option><option value="other" ${a.account_type === 'other' ? 'selected' : ''}>Lainnya</option></select></div>
          <div class="form-field mb-3"><label class="form-label">Nomor Rekening</label><input class="form-control" name="account_number" value="${esc(a.account_number || '')}"></div>
          <div class="form-hint mb-3">Saldo dan mutasi masa lalu tidak terhapus.</div>
          <div class="form-actions"><button class="btn-primary-soft">Simpan Perubahan</button></div>
        </form>`);
      }
      // Cabut akses pemantau oleh pemilik
      if (action === 'unlink-monitor') {
        if (!confirm('Cabut izin pemantau ini dari akun Anda?')) return;
        await api('monitor.disconnect', { method: 'POST', data: { link_id: id } });
        toast('Izin pemantau telah dicabut.');
        await reload();
      }
      // Cabut paksa relasi pemantauan oleh admin
      if (action === 'admin-revoke-link') {
        if (!confirm('Cabut relasi pemantauan ini?')) return;
        await api('admin.link_revoke', { method: 'POST', data: { link_id: id } });
        toast('Relasi pemantauan dicabut.');
        await window.CashFlashAdmin.renderAdminLinks();
      }
      // Arsipkan akun tanpa riwayat
      if (action === 'archive-account') {
        if (!confirm('Arsipkan akun ini? Riwayat transaksi tidak akan dihapus.')) return;
        await api('accounts.archive', { method: 'POST', data: { id } });
        toast('Akun diarsipkan.');
        await reload();
      }
      // Buka modal catat pembayaran hutang/piutang
      if (action === 'pay-debt') {
        const remaining = button.dataset.remaining;
        openModal('Catat Pembayaran', `<form data-form="debt-pay" data-id="${id}">
          <div class="form-field mb-3"><label class="form-label">Nominal Pembayaran (Maksimal: ${idr(remaining)})</label><input class="form-control" name="amount" type="number" min="1" max="${remaining}" step="1" required></div>
          <div class="form-field mb-3"><label class="form-label">${button.dataset.kind === 'payable' ? 'Sumber Dana (Rekening/Kas)' : 'Rekening Penerimaan'}</label><select class="form-select" name="account_id">${accountOptions()}</select></div>
          <div class="form-actions"><button class="btn-primary-soft">Simpan Pembayaran</button></div>
        </form>`);
      }
      // Salin kode undangan ID Card pemantau ke clipboard
      if (action === 'copy-code') {
        await navigator.clipboard.writeText($('#invite-code')?.textContent || '');
        toast('Kode undangan berhasil disalin ke clipboard.');
      }
      // Buat kode undangan baru pemantau
      if (action === 'new-monitor-code') {
        if (confirm('Buat kode undangan baru?')) await window.CashFlashPemantau.newMonitorCode();
      }
      // Buka dashboard akun pemilik yang dipantau
      if (action === 'view-owner') {
        await window.CashFlashPemantau.viewOwner(id);
      }
      // Kembali ke ringkasan pemantau
      if (action === 'back-monitor') {
        state.selectedOwner = null;
        state.selectedLinkId = null;
        state.page = 'dashboard';
        render();
      }
      // Buka draft AI
      if (action === 'open-draft') {
        await window.CashFlashUser.openDraft(id);
      }
      // Batalkan draft transaksi AI
      if (action === 'cancel-ai') {
        await api('ai.cancel', { method: 'POST', data: { draft_id: id } });
        state.aiDraft = null;
        toast('Draft transaksi dibatalkan.');
        await reload();
      }
      // Ekspor data
      if (action === 'export-csv') exportCsv();
      if (action === 'export-json') exportJson();
      // Penangguhan akun oleh admin
      if (action === 'suspend-user') {
        if (!confirm('Tangguhkan pengguna ini selama tepat 1 hari?')) return;
        await api('admin.suspend', { method: 'POST', data: { user_id: id } });
        toast('Akun ditangguhkan satu hari.');
        await window.CashFlashAdmin.renderAdminUsers();
      }
      if (action === 'suspend-report-owner') {
        if (!confirm('Pemilik belum melampirkan bukti. Tangguhkan akun selama tepat 1 hari?')) return;
        await api('admin.suspend', { method: 'POST', data: { user_id: Number(button.dataset.userId), report_id: id } });
        toast('Akun pemilik ditangguhkan selama 1 hari.');
        await window.CashFlashAdmin.renderAdminReports();
      }
      // Audit keputusan laporan oleh admin
      if (action === 'audit-report') {
        const note = $(`[data-note-for="${id}"]`)?.value || '';
        const status = button.dataset.status;
        await api('admin.report_audit', { method: 'POST', data: { report_id: id, status, admin_note: note } });
        toast('Keputusan audit laporan disimpan.');
        await window.CashFlashAdmin.renderAdminReports();
      }
    } catch (e) {
      toast(e.message, 'error');
    }
  }

  // Delegasi event klik link navigasi dan tombol aksi
  document.addEventListener('click', async e => {
    const navEl = e.target.closest('[data-page]');
    if (navEl) {
      e.preventDefault();
      navigate(navEl.dataset.page);
      return;
    }
    const actionEl = e.target.closest('[data-action]');
    if (actionEl) {
      e.preventDefault();
      await doAction(actionEl);
      return;
    }
  });

  // Delegasi event submit form
  document.addEventListener('submit', e => {
    const form = e.target.closest('form[data-form]');
    if (form) {
      e.preventDefault();
      submitForm(form);
    }
  });

  // Delegasi filter dinamis tabel riwayat transaksi
  document.addEventListener('input', e => {
    if (['tx-filter', 'tx-search', 'tx-start-date', 'tx-end-date'].includes(e.target.id)) {
      const q = ($('#tx-search')?.value || '').toLowerCase();
      const type = $('#tx-filter')?.value || 'all';
      const from = $('#tx-start-date')?.value || '';
      const to = $('#tx-end-date')?.value || '';
      const rows = (state.data.transactions || []).filter(t => (type === 'all' || t.type === type) && ((t.category + ' ' + (t.description || '')).toLowerCase().includes(q)) && (!from || String(t.occurred_at) >= from) && (!to || String(t.occurred_at) <= to));
      const table = $('#tx-table');
      if (table) table.innerHTML = transactionRows(rows, true);
    }
  });

  // Toggle buka tutup navigasi sidebar di layar seluler
  const mobileMenu = $('#mobile-menu');
  const sidebar = $('#app-sidebar');
  const backdrop = $('#sidebar-backdrop');

  const setDrawer = (open) => {
    if (!sidebar || !backdrop) return;
    sidebar.classList.toggle('open', open);
    backdrop.classList.toggle('show', open);
    document.documentElement.classList.toggle('drawer-open', open);
    mobileMenu?.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open) {
      // Pindahkan fokus ke tautan navigasi pertama setelah drawer terbuka
      sidebar.querySelector('a.nav-link-app, button.nav-link-app')?.focus({ preventScroll: true });
    }
  };

  // Dipakai inti.js saat berpindah halaman agar scroll-lock tidak tertinggal
  window.CashFlashDrawer = { close: () => setDrawer(false) };

  // Tutup drawer jika layar berubah ke ukuran desktop saat drawer terbuka
  window.matchMedia('(max-width: 1040px)').addEventListener?.('change', (e) => {
    if (!e.matches) setDrawer(false);
  });

  mobileMenu?.addEventListener('click', () => {
    setDrawer(!sidebar?.classList.contains('open'));
  });

  backdrop?.addEventListener('click', () => {
    setDrawer(false);
    mobileMenu?.focus({ preventScroll: true });
  });

  document.addEventListener('keydown', (e) => {
    if (!sidebar?.classList.contains('open')) return;

    if (e.key === 'Escape') {
      setDrawer(false);
      mobileMenu?.focus({ preventScroll: true });
      return;
    }

    if (e.key !== 'Tab') return;
    const focusable = Array.from(sidebar.querySelectorAll('a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])'))
      .filter(el => el.offsetParent !== null);
    if (!focusable.length) return;

    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (e.shiftKey && document.activeElement === first) {
      e.preventDefault();
      last.focus();
    } else if (!e.shiftKey && document.activeElement === last) {
      e.preventDefault();
      first.focus();
    }
  });

  // Logout akun dan bersihkan sesi
  $('#logout-button')?.addEventListener('click', async () => {
    try {
      await api('auth.logout', { method: 'POST', data: {} });
      location.href = 'index.php';
    } catch (e) { toast(e.message, 'error'); }
  });

  // Sinkronisasi navigasi rute berbasis URL hash (#page)
  window.addEventListener('hashchange', () => {
    const page = location.hash.slice(1);
    if (page && window.CashFlashInti.titles[page]) navigate(page);
  });

  // Inisialisasi awal aplikasi saat dokumen dimuat
  async function init() {
    try {
      await reload();
      const initial = location.hash.slice(1);
      const navList = window.CashFlashInti.nav[state.role] || [];
      const pageBelongsToRole = navList.some(item => {
        if (item.items) return item.items.some(i => Array.isArray(i) ? i[0] === initial : i?.children?.some(c => c[0] === initial));
        if (item.page === initial || item.id === initial) return true;
        if (item.children) return item.children.some(c => c[0] === initial);
        return false;
      });
      if (initial && window.CashFlashInti.titles[initial] && pageBelongsToRole) {
        navigate(initial);
      }
    } catch (e) {
      if (/login|session/i.test(e.message)) {
        location.href = 'index.php';
      } else {
        root.innerHTML = `<div class="content-card"><div class="callout danger"><strong>Aplikasi belum dapat dimuat.</strong><div class="mt-2">${esc(e.message)}</div><div class="mt-3 muted-note">Periksa koneksi PostgreSQL, ekstensi PHP pdo_pgsql, dan skema database.</div></div></div>`;
      }
    }
  }

  init();

  // Polling kurs harga kripto dan saham setiap 30 detik
  setInterval(() => {
    if (state.page === 'crypto' && window.CashFlashUser) window.CashFlashUser.loadCryptoPrices();
    if (state.page === 'saham' && window.CashFlashUser) window.CashFlashUser.loadStockPrices();
  }, 30000);
})();
