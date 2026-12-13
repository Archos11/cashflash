/**
 * Modul Pemantau (Monitor Dashboard).
 * Fungsi: Menyediakan ID Card Pengawas dengan kode unik 10-karakter, dashboard read-only akun terhubung, dan pelaporan kejanggalan.
 * Terhubung dengan: public/app.php (halaman induk), inti.js (state & helper UI), app.js (dispatcher event).
 */

(() => {
  'use strict';

  const state = window.CashFlashState;
  const {
    $, esc, n, idr, usd, date, monthNow, initials,
    toast, api, empty, pageIntro, stat, pill, render, transactionRows
  } = window.CashFlashInti;

  const root = document.getElementById('app-content');

  // Render dashboard utama pemantau, ID Card kode undangan, dan daftar pemilik terhubung
  function renderMonitorDashboard() {
    const links = state.monitor?.links || [];
    const active = links.filter(l => l.status === 'active');

    root.innerHTML = `${pageIntro('RUANG PENGAWAS KEUANGAN', 'Dashboard Pemantau', 'Akses read-only untuk mendampingi dan memantau akun keuangan yang terhubung dengan sadar.')}
      <div class="stat-grid">
        ${stat('Akun Terhubung', active.length, 'people', 'Pemilik yang mengizinkan pemantauan', 'hijau')}
        ${stat('Kode Undangan', state.monitor?.invite?.link_code ? 'Siap Digunakan' : '—', 'qr-code', 'Kode 10 karakter sekali pakai', 'emas')}
        ${stat('Laporan Kejanggalan', state.myReportCount || 0, 'flag', 'Laporan yang telah diajukan', 'rose')}
        ${stat('Status Izin', 'Hanya Baca', 'shield-lock', 'Data terlindungi dari perubahan', 'biru')}
      </div>
      <div class="grid-equal">
        <section class="id-card-pemantau">
          <div class="id-card-header">
            <div class="id-card-emblem"><i class="bi bi-shield-check fs-5 text-warning"></i> KARTU PENGAWAS RESMI</div>
            <span class="badge-emas">READ-ONLY</span>
          </div>
          <h3 class="font-display mb-1">${esc(state.user.name)}</h3>
          <small class="text-muted">${esc(state.user.email)}</small>
          
          <div class="id-card-kode-kotak">
            <div>
              <small class="text-white-50 d-block" style="font-size:10px">KODE UNDANGAN SEKALI PAKAI</small>
              <div class="id-card-kode-teks" id="invite-code">${esc(state.monitor?.invite?.link_code || '—')}</div>
            </div>
            <button class="btn-salin-kode" data-action="copy-code"><i class="bi bi-copy"></i> Salin</button>
          </div>
          <p class="small text-muted mb-0">Bagikan kode ini kepada pemilik akun yang ingin menghubungkanmu. Setelah terhubung, kode otomatis berganti baru.</p>
        </section>

        <section class="panel">
          <div class="panel-head">
            <div><h3 class="panel-title">Pedoman Etika Pemantauan</h3><div class="panel-subtitle">Batasan wewenang pemantau akun</div></div>
            <span class="stat-icon emas"><i class="bi bi-shield-shaded"></i></span>
          </div>
          <div class="item-list">
            <div class="list-item">
              <span class="stat-icon biru"><i class="bi bi-eye"></i></span>
              <div class="list-item-copy"><strong>Hanya Membaca Data</strong><small>Tidak dapat mengubah saldo, transaksi, maupun anggaran pemilik.</small></div>
            </div>
            <div class="list-item">
              <span class="stat-icon rose"><i class="bi bi-flag"></i></span>
              <div class="list-item-copy"><strong>Menandai Kejanggalan</strong><small>Jika ada pengeluaran janggal, buat laporan agar pemilik melampirkan struk.</small></div>
            </div>
            <div class="list-item">
              <span class="stat-icon hijau"><i class="bi bi-check2-circle"></i></span>
              <div class="list-item-copy"><strong>Audit Netral Admin</strong><small>Admin sistem bertindak sebagai penengah dan pemeriksa keabsahan bukti.</small></div>
            </div>
          </div>
        </section>
      </div>

      <section class="content-card mt-4">
        <div class="content-card-head">
          <div><h3>Daftar Pemilik Akun yang Terhubung</h3><p>Pilih akun di bawah untuk membuka dashboard keuangannya secara langsung.</p></div>
          <button class="btn-outline-soft" data-action="new-monitor-code"><i class="bi bi-arrow-clockwise"></i> Buat Kode Baru</button>
        </div>
        ${active.length ? active.map(l => `
          <div class="list-item border-bottom py-3">
            <span class="stat-icon hijau"><i class="bi bi-person-check-fill"></i></span>
            <div class="list-item-copy">
              <strong class="fs-6">${esc(l.owner_name)}</strong>
              <small class="text-muted">${esc(l.owner_email)} · Terhubung sejak ${date(l.linked_at)}</small>
            </div>
            <button class="btn-primary-soft" data-action="view-owner" data-id="${l.id}">Buka Dashboard <i class="bi bi-arrow-right ms-1"></i></button>
          </div>
        `).join('') : empty('Belum ada akun yang terhubung', 'Berikan kode undangan ID Card di atas kepada pemilik akun untuk memulai pemantauan.', 'bi-people')}
      </section>`;
  }

  // Buat kode undangan baru dan batalkan kode sebelumnya yang belum terpakai
  async function newMonitorCode() {
    try {
      await api('monitor.code.regenerate', { method: 'POST', data: {} });
      await window.CashFlashInti.reload();
      toast('Kode undangan baru siap digunakan.');
    } catch (e) { toast(e.message, 'error'); }
  }

  // Buka overview data milik pemilik akun yang dipilih
  async function viewOwner(linkId) {
    try {
      const result = await api('monitor.overview', { query: `&link_id=${encodeURIComponent(linkId)}` });
      state.selectedOwner = result.owner;
      state.selectedLinkId = linkId;
      state.ownerData = result.data;
      state.page = 'monitor';
      render();
    } catch (e) { toast(e.message, 'error'); }
  }

  // Render antarmuka dashboard read-only akun yang sedang dipantau
  function renderMonitor() {
    if (!state.selectedOwner) {
      renderMonitorDashboard();
      return;
    }
    const o = state.selectedOwner;
    const d = state.ownerData || {};
    const accounts = d.accounts || [];
    const tx = d.transactions || [];
    const budgets = d.budgets || [];
    const budgetSpend = d.budget_spend || [];
    const debts = d.debts || [];
    const assets = d.crypto_assets || [];
    const stockAssets = d.stock_assets || [];
    const wallets = d.wallets || [];
    const trades = d.crypto_trades || [];

    const budgetView = budgets.length ? budgets.map(b => {
      const spent = n(budgetSpend.find(x => String(x.month).slice(0, 7) === String(b.month).slice(0, 7) && String(x.category).toLowerCase() === String(b.category).toLowerCase())?.spent);
      const pct = Math.min(100, n(b.limit_amount) ? spent / n(b.limit_amount) * 100 : 0);
      return `<div class="mb-3">
        <div class="d-flex justify-content-between align-items-center mb-1">
          <div><strong class="small">${esc(b.category)}</strong><div class="secondary-cell">${idr(spent)} dari ${idr(b.limit_amount)}</div></div>
          ${pill(`${pct.toFixed(0)}%`, pct >= 100 ? 'danger' : pct >= 80 ? 'warning' : 'neutral')}
        </div>
        <div class="progress" style="height:7px"><div class="progress-bar bg-success" style="width:${pct}%"></div></div>
      </div>`;
    }).join('') : empty('Belum ada anggaran', 'Pemilik belum membuat anggaran bulan ini.');

    const debtView = debts.length ? `
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Pihak</th><th>Jenis</th><th>Jatuh Tempo</th><th>Sisa</th><th>Status</th></tr></thead>
        <tbody>
          ${debts.map(item => `
            <tr>
              <td><strong>${esc(item.person_name)}</strong><div class="secondary-cell">${esc(item.description || '—')}</div></td>
              <td>${item.debt_type === 'payable' ? 'Hutang' : 'Piutang'}</td>
              <td>${date(item.due_date)}</td>
              <td class="fw-bold">${idr(item.remaining_amount)}</td>
              <td>${pill(item.status === 'settled' ? 'Lunas' : item.status === 'overdue' ? 'Jatuh Tempo' : 'Aktif', item.status === 'overdue' ? 'danger' : 'neutral')}</td>
            </tr>
          `).join('')}
        </tbody>
      </table></div>` : empty('Tidak ada hutang/piutang', 'Pemilik belum memiliki catatan kewajiban.');

    const cryptoView = assets.length ? `
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Aset</th><th>Dompet</th><th>Jumlah</th><th>Harga Beli Rata-Rata</th></tr></thead>
        <tbody>
          ${assets.map(a => {
            const w = wallets.find(x => String(x.id) === String(a.wallet_id));
            const sym = String(a.symbol || '').toUpperCase();
            const ext = ['BTC', 'ETH', 'SOL', 'BNB'].includes(sym) ? 'svg' : 'png';
            return `<tr>
              <td>
                <div class="d-flex align-items-center gap-2">
                  <img src="assets/img/coins/${sym.toLowerCase()}.${ext}" alt="${esc(a.symbol)}" class="coin-svg-icon" width="22" height="22" style="object-fit:cover; border-radius:50%; background:#ffffff;">
                  <div>
                    <strong>${esc(a.name)}</strong>
                    <div class="secondary-cell">${esc(a.symbol)}</div>
                  </div>
                </div>
              </td>
              <td>${esc(w?.label || 'Portofolio Mandiri')}<div class="secondary-cell">${esc(w?.chain || '')}</div></td>
              <td>${n(a.quantity).toLocaleString('en-US', { maximumFractionDigits: 8 })}</td>
              <td>${usd(a.average_buy_price_usd)}</td>
            </tr>`;
          }).join('')}
        </tbody>
      </table></div>` : empty('Belum ada aset kripto', 'Pemilik belum mencatat portofolio kripto.');

    const stockView = stockAssets.length ? `
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Saham</th><th>Kuantitas</th><th>Harga Beli Rata-Rata</th><th>Total Modal</th></tr></thead>
        <tbody>
          ${stockAssets.map(s => {
            const lots = Math.floor(n(s.quantity) / 100);
            const totalCost = n(s.quantity) * n(s.average_buy_price);
            return `<tr>
              <td>
                <div class="d-flex align-items-center gap-2">
                  <span class="stock-badge">${esc((s.symbol || '').slice(0, 4))}</span>
                  <div>
                    <strong>${esc(s.name || s.symbol)}</strong>
                    <div class="secondary-cell">${esc(s.symbol)} · BEI</div>
                  </div>
                </div>
              </td>
              <td><strong>${lots.toLocaleString('id-ID')} lot</strong> <span class="secondary-cell">(${n(s.quantity).toLocaleString('id-ID')} lembar)</span></td>
              <td>${idr(s.average_buy_price)}</td>
              <td class="fw-bold">${idr(totalCost)}</td>
            </tr>`;
          }).join('')}
        </tbody>
      </table></div>` : empty('Belum ada saham BEI', 'Pemilik belum mencatat portofolio saham.');

    root.innerHTML = `${pageIntro('PEMANTAUAN KEUANGAN TRANSPARAN', `Keuangan: ${o.owner_name}`, 'Data di bawah disajikan secara langsung dalam mode read-only.')}
      <div class="banner-read-only">
        <i class="bi bi-shield-lock-fill"></i>
        <span><strong>MODE PEMANTAU AKTIF:</strong> Anda sedang meninjau keuangan akun <strong>${esc(o.owner_name)}</strong> (${esc(o.owner_email)}). Anda tidak dapat mengubah data.</span>
      </div>
      <div class="d-flex justify-content-between align-items-center mb-4">
        <button class="btn-outline-soft" data-action="back-monitor"><i class="bi bi-arrow-left"></i> Kembali ke Daftar Pemilik</button>
        <span class="badge-emas"><i class="bi bi-eye"></i> HANYA BACA</span>
      </div>
      <div class="stat-grid">
        ${stat('Total Saldo Pemilik', idr(accounts.reduce((sum, a) => sum + n(a.balance), 0)), 'coin', 'Aset kas & bank', 'emas')}
        ${stat('Pemasukan Bulan Ini', idr(tx.filter(t => t.type === 'income' && String(t.occurred_at).slice(0, 7) === monthNow().slice(0, 7)).reduce((sum, t) => sum + n(t.amount), 0)), 'graph-up-arrow', 'Pemasukan tercatat', 'hijau')}
        ${stat('Pengeluaran Bulan Ini', idr(tx.filter(t => t.type === 'expense' && String(t.occurred_at).slice(0, 7) === monthNow().slice(0, 7)).reduce((sum, t) => sum + n(t.amount), 0)), 'graph-down-arrow', 'Pengeluaran tercatat', 'rose')}
        ${stat('Portofolio Investasi', `${assets.length} Kripto · ${stockAssets.length} Saham`, 'stack', 'Aset digital & saham', 'biru')}
      </div>
      <div class="grid-equal">
        <section class="panel">
          <div class="panel-head"><div><h3 class="panel-title">Rekening & Saldo Pemilik</h3><div class="panel-subtitle">Posisi saldo kas</div></div></div>
          <div class="item-list">
            ${accounts.map(a => `
              <div class="list-item">
                <span class="stat-icon biru"><i class="bi bi-credit-card"></i></span>
                <div class="list-item-copy">
                  <strong>${esc(a.name)}</strong>
                  <small>${esc(a.account_type)} · Tersedia ${idr(n(a.balance) - n(a.reserved_balance))}</small>
                </div>
                <div class="fw-bold">${idr(a.balance)}</div>
              </div>
            `).join('')}
          </div>
        </section>
        <section class="panel">
          <div class="panel-head"><div><h3 class="panel-title">Target Tabungan</h3><div class="panel-subtitle">Pencapaian target yang dicatat</div></div></div>
          ${(d.savings || []).length ? (d.savings || []).map(s => `
            <div class="mb-3">
              <div class="d-flex justify-content-between mb-1 small">
                <strong>${esc(s.name)}</strong>
                <span>${Math.round(n(s.current_amount) / Math.max(1, n(s.target_amount)) * 100)}%</span>
              </div>
              <div class="progress" style="height:7px"><div class="progress-bar bg-warning" style="width:${Math.min(100, n(s.current_amount) / Math.max(1, n(s.target_amount)) * 100)}%"></div></div>
              <div class="secondary-cell mt-1">${idr(s.current_amount)} dari ${idr(s.target_amount)}</div>
            </div>
          `).join('') : empty('Belum ada target', 'Tidak ada target tabungan yang dicatat.')}
        </section>
      </div>
      <div class="grid-equal mt-3">
        <section class="panel"><div class="panel-head"><div><h3 class="panel-title">Batas Anggaran Bulanan</h3></div></div>${budgetView}</section>
        <section class="panel"><div class="panel-head"><div><h3 class="panel-title">Catatan Hutang & Piutang</h3></div></div>${debtView}</section>
      </div>
      <section class="content-card mt-3">
        <div class="content-card-head"><div><h3>Portofolio Kripto</h3><p>Catatan kepemilikan koin pemilik.</p></div></div>
        ${cryptoView}
      </section>
      <section class="content-card mt-3">
        <div class="content-card-head"><div><h3>Portofolio Saham ID (BEI)</h3><p>Catatan kepemilikan saham bursa efek Indonesia milik pengguna.</p></div></div>
        ${stockView}
      </section>
      <section class="content-card mt-3">
        <div class="content-card-head"><div><h3>Riwayat Transaksi Pemilik</h3><p>Seluruh aktivitas mutasi yang tercatat.</p></div></div>
        ${transactionRows(tx, false)}
      </section>
      <section class="content-card mt-4 border-warning">
        <div class="content-card-head">
          <div><h3 class="text-dark">Laporkan Kejanggalan Transaksi</h3><p>Kirimkan laporan resmi jika ada transaksi atau mutasi yang meragukan.</p></div>
          <span class="badge-emas"><i class="bi bi-flag-fill"></i> AUDIT</span>
        </div>
        <form data-form="monitor-report">
          <div class="form-grid">
            <div class="form-field">
              <label class="form-label">Pilih Transaksi Terkait (opsional)</label>
              <select class="form-select" name="transaction_id">
                <option value="">Tidak terkait transaksi tertentu (Umum)</option>
                ${tx.map(t => `<option value="${t.id}">#${t.id} · ${esc(t.category)} · ${idr(t.amount)} · ${date(t.occurred_at)}</option>`).join('')}
              </select>
            </div>
            <div class="form-field"><label class="form-label">Judul Laporan</label><input class="form-control" name="title" required placeholder="Contoh: Pengeluaran tunai belum jelas struknya"></div>
            <div class="form-field full"><label class="form-label">Penjelasan / Alasan Permintaan Bukti</label><textarea class="form-control" name="description" rows="3" required placeholder="Jelaskan alasan transaksi ini perlu diperiksa dan bukti apa yang diminta dari pemilik."></textarea></div>
          </div>
          <div class="form-actions mt-3"><button class="btn-primary-soft"><i class="bi bi-flag"></i> Kirim Laporan Kejanggalan</button></div>
        </form>
      </section>`;
  }

  // Render riwayat laporan kejanggalan yang diajukan pemantau ke pemilik
  async function renderMonitorReports() {
    let rows = [];
    try {
      const r = await api('monitor.reports.mine');
      rows = r.reports || [];
      state.myReportCount = rows.length;
    } catch (e) { toast(e.message, 'error'); }

    root.innerHTML = `${pageIntro('RIWAYAT PENGAWASAN', 'Laporan Kejanggalan Saya', 'Daftar seluruh laporan yang telah Anda ajukan kepada pemilik akun beserta hasil tindak lanjutnya.')}
      <section class="content-card">
        <div class="content-card-head"><div><h3>Status Laporan yang Dikirim</h3><p>Pantau respon pemilik dan validasi dari Administrator sistem.</p></div></div>
        ${rows.length ? rows.map(r => `
          <div class="list-item align-items-start border-bottom pb-3 mb-3">
            <span class="stat-icon rose"><i class="bi bi-flag-fill"></i></span>
            <div class="list-item-copy">
              <strong>${esc(r.title)}</strong>
              <small>Pemilik Terkait: ${esc(r.owner_name)} · Diajukan ${date(r.created_at)}</small>
              <div class="mt-2 text-muted">${esc(r.description)}</div>
              <div class="mt-2">${pill(({ awaiting_evidence: 'Menunggu Bukti Pemilik', under_review: 'Sedang Ditinjau Admin', resolved: 'Divalidasi & Selesai', rejected: 'Ditolak' })[r.status] || r.status, r.status === 'awaiting_evidence' ? 'warning' : r.status === 'rejected' ? 'danger' : 'neutral')}</div>
              ${r.admin_note ? `<div class="callout mt-2">Catatan Admin: ${esc(r.admin_note)}</div>` : ''}
            </div>
          </div>
        `).join('') : empty('Belum ada laporan', 'Anda belum pernah mengirim laporan kejanggalan.', 'bi-flag')}</section>`;
  }

  // Ekspos fungsi modul pemantau ke namespace global window
  window.CashFlashPemantau = {
    renderMonitorDashboard, newMonitorCode, viewOwner, renderMonitor, renderMonitorReports
  };
})();
