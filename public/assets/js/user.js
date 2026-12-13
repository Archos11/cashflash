/**
 * Modul Pengguna (User Dashboard).
 * Fungsi: Menangani tampilan transaksi, kartu rekening (ATM), anggaran, tabungan, hutang/piutang, integrasi AI, dan kripto.
 * Terhubung dengan: public/app.php (halaman induk), inti.js (state global & helper), app.js (dispatcher event).
 */

(() => {
  'use strict';

  const state = window.CashFlashState;
  const {
    $, $$, esc, n, idr, usd, date, monthNow, accountOptions,
    toast, api, empty, pageIntro, stat, pill, reload, render,
    transactionRows, openModal
  } = window.CashFlashInti;

  const root = document.getElementById('app-content');

  // Render overview utama dashboard pengguna
  function renderUserDashboard() {
    const txs = state.data.transactions || [];
    const accounts = state.data.accounts || [];
    const recent = txs.slice(0, 6);
    const expenses = txs.filter(t => t.type === 'expense');
    const categories = {};
    expenses.forEach(t => categories[t.category] = (categories[t.category] || 0) + n(t.amount));
    const top = Object.entries(categories).sort((a, b) => b[1] - a[1]).slice(0, 4);
    const totalTopExpense = top.reduce((sum, item) => sum + item[1], 0);
    const firstName = String(state.user?.name || 'Pengguna').split(' ')[0];
    const cashflowDelta = n(state.summary.income_month) - n(state.summary.expense_month);
    const growthPct = n(state.summary.income_month) > 0
      ? Math.round(Math.abs(cashflowDelta) / n(state.summary.income_month) * 100)
      : 0;

    const spendingDonut = top.length ? `
      <div class="spending-donut-container">
        <div class="spending-donut-box">
          <canvas id="spending-donut-chart" aria-label="Grafik lingkaran pengeluaran terbesar" role="img"></canvas>
          <div class="spending-donut-center">
            <small>Total</small>
            <strong>${idr(totalTopExpense)}</strong>
          </div>
        </div>
        <div class="spending-donut-legend">
          ${top.map(([cat, val], idx) => {
      const colors = ['#a8ef67', '#4ba422', '#215c2d', '#78d443'];
      const c = colors[idx % colors.length];
      const pct = totalTopExpense > 0 ? ((val / totalTopExpense) * 100).toFixed(0) : 0;
      return `<div class="spending-legend-item">
              <span class="legend-color-dot" style="background:${c}"></span>
              <span class="legend-cat-name">${esc(cat)}</span>
              <span class="legend-cat-val">${idr(val)} <small>(${pct}%)</small></span>
            </div>`;
    }).join('')}
        </div>
      </div>` : empty('Belum ada pengeluaran', 'Catat pengeluaran untuk melihat ringkasan.', 'pie-chart');

    root.innerHTML = `
      <section class="kf-mobile-hero">
        <div class="kf-mobile-hello">Halo, ${esc(firstName)}!</div>
        <div class="kf-mobile-sub">Kelola keuanganmu dengan lebih bijak </div>
        <div class="kf-balance-card">
          <div class="kf-balance-top">
            <span class="kf-balance-label">Saldo Total</span>
            <span class="kf-growth-pill ${cashflowDelta < 0 ? 'down' : ''}">
              <i class="bi bi-${cashflowDelta < 0 ? 'arrow-down-right' : 'arrow-up-right'}"></i>
              ${cashflowDelta < 0 ? '−' : '+'}${growthPct}%
            </span>
          </div>
          <div class="kf-balance-value">${idr(state.summary.balance)}</div>
          <div class="kf-balance-caption">Akumulasi seluruh kas & rekening aktif</div>
          <div class="kf-balance-actions">
            <a class="kf-balance-btn primary" href="#accounts" data-page="accounts"><i class="bi bi-eye"></i> Lihat Detail</a>
            <a class="kf-balance-btn ghost" href="#budgets" data-page="budgets"><i class="bi bi-bar-chart-line"></i> Atur Budget</a>
          </div>
        </div>
      </section>
      <div class="kf-desktop-only">
        ${pageIntro('OVERVIEW KEUANGAN', 'Keuanganmu Hari Ini', `Selamat datang, ${firstName}. Ini ringkasan kondisi aset dan mutasi keuanganmu.`, `<button class="btn-primary-soft" data-page="transactions"><i class="bi bi-plus-lg"></i> Catat transaksi</button>`)}
      </div>
      <div class="stat-grid kf-desktop-only">
        ${stat('Total Saldo Kas & Bank', idr(state.summary.balance), 'coin', 'Total dana dari seluruh akun', 'emas')}
        ${stat('Pemasukan Bulan Ini', idr(state.summary.income_month), 'graph-up-arrow', 'Akumulasi bulan berjalan', 'hijau')}
        ${stat('Pengeluaran Bulan Ini', idr(state.summary.expense_month), 'graph-down-arrow', 'Akumulasi bulan berjalan', 'rose')}
        ${stat('Jumlah Rekening & Kas', accounts.length, 'credit-card-2-front', 'Akun aktif siap pakai', 'biru')}
      </div>
      <div class="grid-main-side kf-desktop-only">
        <section class="panel">
          <div class="panel-head">
            <div><h3 class="panel-title">Arus Kas Bulan Ini</h3><div class="panel-subtitle">Perbandingan pemasukan vs pengeluaran</div></div>
            <span class="status-pill">${new Date().toLocaleDateString('id-ID', { month: 'long', year: 'numeric' })}</span>
          </div>
          <div class="chart-wrap"><canvas id="cashflow-chart" aria-label="Grafik arus kas" role="img"></canvas></div>
          <div class="legend-row mt-3">
            <span><i class="legend-dot" style="background:#1f5c3b"></i>Pemasukan</span>
            <span><i class="legend-dot" style="background:#bd6868"></i>Pengeluaran</span>
          </div>
        </section>
        <section class="panel">
          <div class="panel-head">
            <div><h3 class="panel-title">Kartu Rekening & Kas</h3><div class="panel-subtitle">Posisi saldo saat ini</div></div>
            <a class="panel-action" href="#accounts" data-page="accounts">Kelola</a>
          </div>
          <div class="item-list">
            ${accounts.slice(0, 5).map(a => {
      const themeIcon = a.account_type === 'cash' ? 'cash-stack' : a.account_type === 'bank' ? 'bank' : a.account_type === 'ewallet' ? 'wallet2' : 'credit-card';
      return `<div class="list-item">
                <span class="list-item-icon"><i class="bi bi-${themeIcon}"></i></span>
                <div class="list-item-copy">
                  <strong>${esc(a.name)}</strong>
                  <small>${({ cash: 'Tunai', bank: 'Rekening Bank', ewallet: 'Dompet Digital', other: 'Lainnya' })[a.account_type] || 'Akun'} ${a.account_number ? '· •••• ' + esc(String(a.account_number).slice(-4)) : ''}</small>
                </div>
                <div class="list-item-value text-end">
                  <div class="fw-bold">${idr(a.balance)}</div>
                  <small class="text-muted" style="font-size:10px">Tersedia ${idr(n(a.balance) - n(a.reserved_balance))}</small>
                </div>
              </div>`;
    }).join('') || empty('Belum ada akun', 'Tambahkan akun pertamamu.')}
          </div>
        </section>
      </div>
      <div class="kf-dashboard-lower">
        <section class="panel kf-spending-panel">
          <div class="panel-head">
            <div><h3 class="panel-title">Pengeluaran Bulanan</h3><div class="panel-subtitle">Berdasarkan kategori bulan berjalan</div></div>
            <span class="status-pill">Bulan Ini <i class="bi bi-chevron-down ms-1"></i></span>
          </div>
          ${spendingDonut}
        </section>
        <section class="panel kf-transactions-panel">
          <div class="panel-head">
            <div><h3 class="panel-title">Transaksi Terbaru</h3><div class="panel-subtitle">Aktivitas mutasi keuangan terakhir</div></div>
            <a class="panel-action" href="#transactions" data-page="transactions">Lihat Semua</a>
          </div>
          ${transactionRows(recent)}
        </section>
      </div>`;
    drawCashflow();
    drawSpendingDonut(top);
  }

  // Gambar diagram lingkaran pengeluaran kategori terbesar
  function drawSpendingDonut(top) {
    const canvas = $('#spending-donut-chart');
    if (!canvas || !window.Chart) return;
    if (state.spendingChart) {
      state.spendingChart.destroy();
      state.spendingChart = null;
    }
    if (!top || !top.length) return;

    const colors = ['#a8ef67', '#4ba422', '#215c2d', '#78d443'];
    state.spendingChart = new Chart(canvas, {
      type: 'doughnut',
      data: {
        labels: top.map(t => t[0]),
        datasets: [{
          data: top.map(t => t[1]),
          backgroundColor: colors.slice(0, top.length),
          borderWidth: 2,
          borderColor: '#ffffff',
          hoverOffset: 3
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '72%',
        plugins: {
          legend: { display: false },
          tooltip: {
            callbacks: {
              label: c => ` ${c.label}: ${idr(c.raw)}`
            }
          }
        }
      }
    });
  }

  // Gambar grafik perbandingan arus kas pemasukan dan pengeluaran
  function drawCashflow() {
    const canvas = $('#cashflow-chart');
    if (!canvas || !window.Chart) return;
    if (state.chart) {
      state.chart.destroy();
      state.chart = null;
    }
    // Kartu arus kas sengaja disembunyikan di layar kecil; jangan gambar kanvas tersembunyi.
    if (!canvas.offsetParent) return;
    const labels = ['1', '5', '10', '15', '20', '25', 'Akhir'];
    const start = new Date();
    start.setDate(1);
    const income = Array(7).fill(0);
    const expense = Array(7).fill(0);

    (state.data.transactions || []).forEach(t => {
      const d = new Date(`${String(t.occurred_at).slice(0, 10)}T00:00:00`);
      if (d.getMonth() !== start.getMonth() || d.getFullYear() !== start.getFullYear()) return;
      const idx = Math.min(6, Math.floor((d.getDate() - 1) / 5));
      if (t.type === 'income') income[idx] += n(t.amount);
      if (t.type === 'expense') expense[idx] += n(t.amount);
    });

    state.chart = new Chart(canvas, {
      type: 'bar',
      data: {
        labels,
        datasets: [
          { label: 'Pemasukan', data: income, backgroundColor: '#1f5c3b', borderRadius: 5, maxBarThickness: 18 },
          { label: 'Pengeluaran', data: expense, backgroundColor: '#bd6868', borderRadius: 5, maxBarThickness: 18 }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { display: false },
          tooltip: { callbacks: { label: c => `${c.dataset.label}: ${idr(c.parsed.y)}` } }
        },
        scales: {
          x: { grid: { display: false }, border: { display: false }, ticks: { color: '#88958b', font: { size: 10 } } },
          y: { grid: { color: '#edf2ec' }, border: { display: false }, ticks: { color: '#88958b', font: { size: 10 }, callback: v => new Intl.NumberFormat('id-ID', { notation: 'compact' }).format(v) } }
        }
      }
    });
  }

  // Render halaman pencatatan dan tabel filter riwayat transaksi
  function renderTransactions() {
    root.innerHTML = `${pageIntro('CATAT & TELUSURI', 'Transaksi', 'Catat pemasukan, pengeluaran, atau perpindahan saldo rekening dengan rapi.')}
      <section class="content-card">
        <div class="content-card-head">
          <div><h3>Tambah Transaksi Baru</h3><p>Perubahan saldo rekening akan dihitung dan disinkronkan otomatis.</p></div>
          <span class="badge-emas"><i class="bi bi-wallet2"></i> INPUT KEUANGAN</span>
        </div>
        <form data-form="transaction">
          <div class="form-grid">
            <div class="form-field"><label class="form-label">Jenis Transaksi</label><select class="form-select" name="type" required><option value="expense">Pengeluaran</option><option value="income">Pemasukan</option><option value="transfer">Transfer Antar Akun</option></select></div>
            <div class="form-field"><label class="form-label">Nominal (Rp)</label><input class="form-control" name="amount" type="number" min="1" step="1" required placeholder="150000"></div>
            <div class="form-field"><label class="form-label">Kategori</label><select class="form-select" name="category" required><option value="Makanan">Makanan</option><option value="Minuman">Minuman</option><option value="Transportasi">Transportasi</option><option value="Belanja">Belanja</option><option value="Tagihan">Tagihan</option><option value="Gaji">Gaji</option><option value="Investasi">Investasi</option><option value="Lainnya">Lainnya</option></select></div>
            <div class="form-field"><label class="form-label">Tanggal</label><input class="form-control" name="occurred_at" type="date" value="${new Date().toISOString().slice(0, 10)}" required></div>
            <div class="form-field"><label class="form-label">Akun Sumber / Tujuan</label><select class="form-select" name="account_id" required>${accountOptions()}</select></div>
            <div class="form-field" data-transfer-field hidden><label class="form-label">Akun Tujuan Transfer</label><select class="form-select" name="destination_account_id"><option value="">Pilih akun tujuan</option>${accountOptions()}</select></div>
            <div class="form-field full"><label class="form-label">Keterangan</label><input class="form-control" name="description" placeholder="Contoh: Makan siang bersama tim"></div>
          </div>
          <div class="form-actions"><button class="btn-primary-soft" type="submit"><i class="bi bi-check2"></i> Simpan Transaksi</button></div>
        </form>
      </section>
      <section class="content-card">
        <div class="content-card-head">
          <div><h3>Riwayat Transaksi</h3><p>Maksimal 150 transaksi terbaru ditampilkan.</p></div>
          <button class="btn-outline-soft" data-action="export-csv"><i class="bi bi-download"></i> Ekspor CSV</button>
        </div>
        <div class="filter-row">
          <input class="form-control" id="tx-search" placeholder="Cari kategori atau keterangan…">
          <select class="form-select" id="tx-filter" aria-label="Filter jenis transaksi">
            <option value="all">Semua jenis</option><option value="income">Pemasukan</option><option value="expense">Pengeluaran</option><option value="transfer">Transfer</option><option value="opening">Saldo awal</option><option value="lock">Setoran tabungan</option><option value="unlock">Pencairan tabungan</option><option value="purchase">Pembelian tabungan</option>
          </select>
          <input class="form-control" id="tx-start-date" type="date" aria-label="Tanggal mulai">
          <input class="form-control" id="tx-end-date" type="date" aria-label="Tanggal akhir">
        </div>
        <div id="tx-table">${transactionRows(state.data.transactions, true)}</div>
      </section>`;

    const form = $('form[data-form="transaction"]');
    form?.elements.type.addEventListener('change', () => {
      const isTransfer = form.elements.type.value === 'transfer';
      const destField = $('[data-transfer-field]', form);
      if (destField) destField.hidden = !isTransfer;
      form.elements.destination_account_id.required = isTransfer;
    });
  }

  // Render halaman rekening kas dan kartu ATM perbankan
  function renderAccounts() {
    const accounts = state.data.accounts || [];

    const kartuAtmHtml = accounts.map(a => {
      const temaClass = a.account_type === 'cash' ? 'tema-tunai' : a.account_type === 'bank' ? 'tema-bank' : a.account_type === 'ewallet' ? 'tema-ewallet' : 'tema-lain';
      const jenisTeks = ({ cash: 'UANG TUNAI', bank: 'KARTU DEBIT / BANK', ewallet: 'DOMPET DIGITAL', other: 'REKENING KEUANGAN' })[a.account_type] || 'AKUN KEUANGAN';
      const maskedNumber = a.account_number ? '•••• •••• •••• ' + esc(String(a.account_number).slice(-4)) : '•••• •••• KAS UTAMA';

      return `
        <div class="kartu-atm ${temaClass}">
          <div class="kartu-atm-atas">
            <div class="kartu-chip"></div>
            <div class="kartu-jenis">${jenisTeks}</div>
          </div>
          <div>
            <div class="kartu-saldo-label">SALDO AKUN</div>
            <div class="kartu-saldo-angka">${idr(a.balance)}</div>
            <div class="kartu-nomor">${maskedNumber}</div>
            <small style="font-size:10px;opacity:0.8">Tersedia: ${idr(n(a.balance) - n(a.reserved_balance))} · Terkunci: ${idr(a.reserved_balance)}</small>
          </div>
          <div class="kartu-bawah">
            <div class="kartu-nama">${esc(a.name)}</div>
            <div class="kartu-aksi">
              <button class="kartu-btn" data-action="edit-account" data-id="${a.id}" title="Edit Akun"><i class="bi bi-pencil"></i></button>
              <button class="kartu-btn" data-action="archive-account" data-id="${a.id}" title="Arsipkan Akun"><i class="bi bi-archive"></i></button>
            </div>
          </div>
        </div>
      `;
    }).join('');

    root.innerHTML = `${pageIntro('SUMBER DANA & REKENING', 'Akun & Kas Saya', 'Kelola rekening bank, uang tunai, dan dompet digital dalam visual kartu perbankan.')}
      <section class="content-card mb-4">
        <div class="content-card-head">
          <div><h3>Tambah Akun Baru</h3><p>Saldo awal akan langsung masuk ke total aset dan transaksi saldo awal.</p></div>
          <span class="badge-emas"><i class="bi bi-credit-card-2-front"></i> KARTU / KAS</span>
        </div>
        <form data-form="account">
          <div class="form-grid">
            <div class="form-field"><label class="form-label">Nama Akun</label><input class="form-control" name="name" required placeholder="Contoh: BCA Payroll / Dompet Tunai"></div>
            <div class="form-field"><label class="form-label">Jenis Akun</label><select class="form-select" name="account_type"><option value="bank">Rekening Bank</option><option value="cash">Tunai</option><option value="ewallet">Dompet Digital</option><option value="other">Lainnya</option></select></div>
            <div class="form-field"><label class="form-label">Saldo Awal (Rp)</label><input class="form-control" name="balance" type="number" min="0" step="1" value="0"></div>
            <div class="form-field"><label class="form-label">Nomor Rekening (opsional)</label><input class="form-control" name="account_number" maxlength="80" placeholder="Nomor rekening / nomor e-wallet"></div>
          </div>
          <div class="form-actions"><button class="btn-primary-soft" type="submit"><i class="bi bi-plus-lg"></i> Tambahkan Akun</button></div>
        </form>
      </section>

      <div class="stat-grid">
        ${stat('Total Seluruh Saldo', idr(state.summary.balance), 'coin', 'Aset aktif siap pakai', 'emas')}
        ${stat('Akun Terdaftar', accounts.length, 'credit-card-2-front', 'Rekening & dompet aktif', 'biru')}
        ${stat('Saldo Tunai Fisik', idr(accounts.filter(a => a.account_type === 'cash').reduce((s, a) => s + n(a.balance), 0)), 'cash-stack', 'Uang tunai di tangan', 'hijau')}
        ${stat('Bank & E-Wallet', idr(accounts.filter(a => ['bank', 'ewallet'].includes(a.account_type)).reduce((s, a) => s + n(a.balance), 0)), 'bank', 'Simpanan digital & perbankan', 'emas')}
      </div>

      <div class="mb-3 d-flex justify-content-between align-items-center">
        <h4 class="font-display m-0">Kartu Finansial Anda</h4>
        <small class="text-muted">Klik ikon pensil di kartu untuk mengubah nama atau jenis akun</small>
      </div>

      ${accounts.length ? `<div class="grid-kartu-atm">${kartuAtmHtml}</div>` : empty('Belum ada akun', 'Tambahkan akun pertamamu di atas untuk mulai mencatat keuangan.')}
    `;
  }

  // Render halaman batas anggaran bulanan per kategori
  function renderBudgets() {
    const month = state.selectedBudgetMonth || monthNow().slice(0, 7);
    const monthKey = month + '-01';
    const budgets = (state.data.budgets || []).filter(b => String(b.month).slice(0, 7) === month);
    const spend = state.data.budget_spend || [];

    root.innerHTML = `${pageIntro('KENDALIKAN PENGELUARAN', 'Budgeting & Anggaran', 'Atur batas maksimal per kategori belanja, pantau pemakaian, dan salin pengaturan bulan lalu.')}
      <section class="content-card">
        <div class="content-card-head">
          <div><h3>Atur Anggaran Kategori</h3><p>Anggaran disimpan per bulan kalender untuk evaluasi berkala.</p></div>
          <button class="btn-outline-soft" data-action="copy-budget-prev"><i class="bi bi-copy"></i> Salin Bulan Sebelumnya</button>
        </div>
        <form data-form="budget">
          <div class="form-grid">
            <div class="form-field"><label class="form-label">Kategori</label><select class="form-select" name="category" required><option value="Makanan">Makanan</option><option value="Minuman">Minuman</option><option value="Transportasi">Transportasi</option><option value="Belanja">Belanja</option><option value="Tagihan">Tagihan</option><option value="Investasi">Investasi</option><option value="Lainnya">Lainnya</option></select></div>
            <div class="form-field"><label class="form-label">Batas Anggaran (Rp)</label><input class="form-control" name="limit_amount" type="number" min="0" required placeholder="1500000"></div>
            <div class="form-field"><label class="form-label">Bulan Anggaran</label><input class="form-control" id="budget-month" name="month" type="month" value="${month}" required></div>
          </div>
          <div class="form-actions"><button class="btn-primary-soft"><i class="bi bi-save"></i> Simpan Anggaran</button></div>
        </form>
      </section>
      <section class="content-card">
        <div class="content-card-head">
          <div><h3>Pemakaian Anggaran Real-time</h3><p>Periode ${new Date(monthKey + 'T00:00:00').toLocaleDateString('id-ID', { month: 'long', year: 'numeric' })}.</p></div>
          <span class="badge-emas">${budgets.length} KATEGORI</span>
        </div>
        ${budgets.length ? budgets.map(b => {
      const spentRow = spend.find(x => String(x.month).slice(0, 7) === month && String(x.category).toLowerCase() === String(b.category).toLowerCase());
      const spent = n(spentRow?.spent);
      const limit = n(b.limit_amount);
      const pct = Math.min(100, limit ? spent / limit * 100 : 0);
      return `<div class="mb-4">
            <div class="d-flex justify-content-between align-items-center mb-2">
              <div><strong class="small">${esc(b.category)}</strong><div class="secondary-cell">${idr(spent)} dari batas ${idr(limit)}</div></div>
              ${pill(`${pct.toFixed(0)}%`, pct >= 100 ? 'danger' : pct >= 80 ? 'warning' : 'neutral')}
            </div>
            <div class="progress" style="height:9px"><div class="progress-bar" style="width:${pct}%;background:${pct >= 100 ? '#bc7770' : pct >= 80 ? '#c19b61' : '#1f5c3b'}"></div></div>
            <div class="d-flex justify-content-between mt-1 secondary-cell">
              <span>${spent > limit ? '<span class="text-danger fw-bold">Melebihi anggaran</span>' : 'Sisa anggaran: ' + idr(limit - spent)}</span>
              <span>${pct >= 100 ? 'Waspada' : 'Aman terkendali'}</span>
            </div>
          </div>`;
    }).join('') : empty('Belum ada anggaran untuk bulan ini', 'Pilih bulan lain atau buat kategori anggaran di atas.', 'bi-pie-chart')}
      </section>`;

    $('#budget-month')?.addEventListener('change', e => {
      state.selectedBudgetMonth = e.target.value || monthNow().slice(0, 7);
      renderBudgets();
    });
  }

  // Render halaman target tabungan dan mutasi setor/cairkan/beli dana
  function renderSavings() {
    const rows = state.data.savings || [];

    root.innerHTML = `${pageIntro('TUJUAN FINANSIAL', 'Tabungan & Dana Impian', 'Setoran tabungan langsung dipindahkan dari saldo akun agar terpisah dari pengeluaran harian, dan dapat dicairkan ke rekening pilihan kapan saja.')}
      <section class="content-card">
        <div class="content-card-head">
          <div><h3>Buat Target Tabungan Baru</h3><p>Tentukan tujuan dan nominal target secara terukur.</p></div>
          <span class="badge-emas"><i class="bi bi-piggy-bank"></i> GOALS</span>
        </div>
        <form data-form="savings">
          <div class="form-grid">
            <div class="form-field"><label class="form-label">Nama Target Tabungan</label><input class="form-control" name="name" required placeholder="Contoh: Dana Darurat 6 Bulan / Liburan"></div>
            <div class="form-field"><label class="form-label">Target Nominal (Rp)</label><input class="form-control" name="target_amount" type="number" min="1" required placeholder="10000000"></div>
            <div class="form-field"><label class="form-label">Target Tanggal Tercapai</label><input class="form-control" name="target_date" type="date"></div>
            <div class="form-field"><label class="form-label">Catatan</label><input class="form-control" name="notes" placeholder="Tujuan atau motivasi menabung"></div>
          </div>
          <div class="form-actions"><button class="btn-primary-soft"><i class="bi bi-plus-lg"></i> Buat Target Tabungan</button></div>
        </form>
      </section>
      <div class="grid-equal">
        ${rows.map(s => {
      const currentAmount = n(s.current_amount);
      const targetAmount = Math.max(n(s.target_amount), 1);
      const p = Math.min(100, currentAmount / targetAmount * 100);
      const reached = currentAmount >= targetAmount;
      const excessAmount = Math.max(0, currentAmount - targetAmount);
      return `
            <article class="panel">
              <div class="d-flex justify-content-between align-items-start mb-3">
                <span class="stat-icon ${reached ? 'hijau' : 'emas'}"><i class="bi bi-piggy-bank"></i></span>
                ${pill(s.status === 'completed' || reached ? 'Tercapai' : s.status === 'paused' ? 'Ditunda' : 'Berjalan', s.status === 'completed' || reached ? 'positive' : 'neutral')}
              </div>
              <h3 class="panel-title mb-1">${esc(s.name)}</h3>
              <div class="panel-subtitle mb-3">${s.target_date ? 'Target: ' + date(s.target_date) : 'Tanpa batas waktu'}</div>
              <div class="d-flex justify-content-between align-items-end mb-2">
                <strong class="fs-5">${idr(currentAmount)}</strong>
                <span class="small text-muted">Target: ${idr(targetAmount)}</span>
              </div>
              <div class="progress mb-3" style="height:9px"><div class="progress-bar ${reached ? '' : 'bg-warning'}" style="width:${p}%${reached ? ';background:#1f5c3b' : ''}"></div></div>
              <div class="muted-note mb-3">${p.toFixed(1)}% terkumpul · ${reached ? 'target siap dibeli.' : 'dana tersimpan terpisah dari saldo utama.'}</div>
              ${reached ? `
                <div class="saving-ready-box mb-3">
                  <div class="saving-ready-copy">
                    <strong><i class="bi bi-check-circle-fill"></i> Target tercapai!</strong>
                    <span>${excessAmount > 0
                      ? `Beli target sebesar ${idr(targetAmount)}. Sisa ${idr(excessAmount)} tetap tersimpan di tabungan.`
                      : `Saldo tabungan pas ${idr(targetAmount)} dan akan menjadi Rp 0 setelah dibeli.`}</span>
                  </div>
                  <button class="btn-saving-buy w-100 mt-2" type="button" data-action="buy-saving" data-id="${s.id}">
                    <i class="bi bi-bag-check-fill"></i> Beli (${idr(targetAmount)})
                  </button>
                </div>` : ''}
              <form class="d-grid gap-2" data-form="saving-contribute" data-id="${s.id}">
                <label class="form-label mb-0 small fw-bold">Setor Dari Rekening</label>
                <select class="form-select form-select-sm" name="account_id" required>${accountOptions()}</select>
                <div class="d-flex gap-2">
                  <input class="form-control form-control-sm" name="amount" type="number" min="1" step="1" required placeholder="Nominal setoran">
                  <button class="btn-primary-soft btn-sm" type="submit">Setor</button>
                </div>
              </form>
              ${currentAmount > 0 ? `
                <div class="border-top mt-3 pt-3">
                  <label class="form-label small fw-bold">Cairkan Kembali ke Rekening Pilihan</label>
                  <form class="d-grid gap-2" data-form="saving-withdraw" data-id="${s.id}">
                    <select class="form-select form-select-sm" name="account_id" required>${accountOptions()}</select>
                    <div class="d-flex gap-2">
                      <input class="form-control form-control-sm" name="amount" type="number" min="1" max="${currentAmount}" step="1" required placeholder="Nominal pencairan">
                      <button class="btn-outline-soft btn-sm" type="submit">Cairkan</button>
                    </div>
                  </form>
                </div>` : ''}
            </article>
          `;
    }).join('')}
      </div>`;
  }

  // Render halaman catatan hutang dan piutang beserta pelunasan
  function renderDebts() {
    const rows = state.data.debts || [];
    root.innerHTML = `${pageIntro('KEWAJIBAN & TAGIHAN', 'Hutang & Piutang', 'Catat pinjaman yang harus kamu bayar serta piutang yang dipinjam pihak lain.')}
      <section class="content-card">
        <div class="content-card-head">
          <div><h3>Catat Hutang / Piutang Baru</h3><p>Pilih tipe kewajiban dan masukkan nominal awal secara transparan.</p></div>
        </div>
        <form data-form="debt">
          <div class="form-grid">
            <div class="form-field"><label class="form-label">Jenis</label><select class="form-select" name="debt_type"><option value="payable">Hutang (Saya harus bayar ke orang lain)</option><option value="receivable">Piutang (Orang lain pinjam uang saya)</option></select></div>
            <div class="form-field"><label class="form-label">Nama Pihak / Teman</label><input class="form-control" name="person_name" required placeholder="Nama orang atau institusi"></div>
            <div class="form-field"><label class="form-label">Nominal (Rp)</label><input class="form-control" name="total_amount" type="number" min="1" required placeholder="500000"></div>
            <div class="form-field"><label class="form-label">Tanggal Jatuh Tempo</label><input class="form-control" name="due_date" type="date"></div>
            <div class="form-field full"><label class="form-label">Keterangan Tambahan</label><input class="form-control" name="description" placeholder="Keperluan pinjaman atau perjanjian singkat"></div>
          </div>
          <div class="form-actions"><button class="btn-primary-soft"><i class="bi bi-plus-lg"></i> Simpan Catatan</button></div>
        </form>
      </section>
      <section class="content-card">
        <div class="content-card-head">
          <div><h3>Daftar Kewajiban & Pelunasan</h3><p>Sisa nilai kewajiban yang belum diselesaikan.</p></div>
        </div>
        ${rows.length ? `
          <div class="table-wrap kf-table-desktop"><table class="table">
            <thead><tr><th>Pihak / Keterangan</th><th>Jenis</th><th>Jatuh Tempo</th><th>Sisa Nilai</th><th>Status</th><th>Aksi</th></tr></thead>
            <tbody>
              ${rows.map(d => `
                <tr>
                  <td><div class="primary-cell">${esc(d.person_name)}</div><div class="secondary-cell">${esc(d.description || '—')} · Total ${idr(d.total_amount)}</div></td>
                  <td><span class="badge ${d.debt_type === 'payable' ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-success'} p-1 px-2">${d.debt_type === 'payable' ? 'Hutang' : 'Piutang'}</span></td>
                  <td>${date(d.due_date)}</td>
                  <td class="fw-bold">${idr(d.remaining_amount)}</td>
                  <td>${pill(d.status === 'settled' ? 'Lunas' : d.status === 'overdue' ? 'Jatuh Tempo' : 'Aktif', d.status === 'settled' ? 'positive' : d.status === 'overdue' ? 'danger' : 'warning')}</td>
                  <td>${d.status === 'settled' ? '<span class="muted-note">Selesai</span>' : `<button class="btn-outline-soft" data-action="pay-debt" data-id="${d.id}" data-remaining="${d.remaining_amount}" data-kind="${d.debt_type}">Catat Bayar</button>`}</td>
                </tr>
              `).join('')}
            </tbody>
          </table></div>
          <div class="kf-card-list">
            ${rows.map(d => `
              <article class="kf-kv-card">
                <div class="kf-kv-head">
                  <span class="badge ${d.debt_type === 'payable' ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-success'}">${d.debt_type === 'payable' ? 'Hutang' : 'Piutang'}</span>
                  ${pill(d.status === 'settled' ? 'Lunas' : d.status === 'overdue' ? 'Jatuh Tempo' : 'Aktif', d.status === 'settled' ? 'positive' : d.status === 'overdue' ? 'danger' : 'warning')}
                </div>
                <strong class="kf-kv-name">${esc(d.person_name)}</strong>
                <span class="kf-kv-note">${esc(d.description || '—')} · Total ${idr(d.total_amount)}</span>
                <div class="kf-kv-bottom">
                  <div class="kf-kv-amount">
                    <small>Sisa nilai</small>
                    <strong>${idr(d.remaining_amount)}</strong>
                    <small>Jatuh tempo ${date(d.due_date)}</small>
                  </div>
                  ${d.status === 'settled' ? '<span class="muted-note">Selesai</span>' : `<button class="btn-outline-soft" data-action="pay-debt" data-id="${d.id}" data-remaining="${d.remaining_amount}" data-kind="${d.debt_type}">Catat Bayar</button>`}
                </div>
              </article>
            `).join('')}
          </div>` : empty('Belum ada catatan hutang/piutang', 'Catatan pinjaman atau uang yang dipinjamkan akan muncul di sini.')}
      </section>`;
  }

  // Setel status proses AI pada halaman input pintar
  function togglePageAIState(disabled, message = '') {
    state.isAIBusy = disabled;
    const loadingBox = $('#ai-page-loading');
    const loadingText = $('#ai-page-loading-text');
    const textForm = $('form[data-form="ai-text"]');
    const textArea = textForm ? $('textarea[name="text"]', textForm) : null;
    const submitBtn = $('#btn-submit-ai-page') || (textForm ? $('button', textForm) : null);
    const recordStart = $('#record-start');
    const recordStop = $('#record-stop');
    const recordStatus = $('#record-status');

    if (loadingBox) {
      loadingBox.style.display = disabled ? 'flex' : 'none';
      if (disabled) loadingBox.setAttribute('aria-busy', 'true');
      else loadingBox.removeAttribute('aria-busy');
    }
    if (loadingText && message) loadingText.textContent = message;

    if (textArea) {
      textArea.disabled = disabled;
      if (disabled) {
        if (!textArea.dataset.prevPlaceholder) textArea.dataset.prevPlaceholder = textArea.placeholder;
        textArea.placeholder = 'AI Gemini sedang memproses, input dikunci sementara…';
      } else if (textArea.dataset.prevPlaceholder) {
        textArea.placeholder = textArea.dataset.prevPlaceholder;
      }
    }

    if (submitBtn) {
      submitBtn.disabled = disabled;
      if (disabled) {
        if (!submitBtn.dataset.originalHtml) submitBtn.dataset.originalHtml = submitBtn.innerHTML;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Menganalisis…';
      } else if (submitBtn.dataset.originalHtml) {
        submitBtn.innerHTML = submitBtn.dataset.originalHtml;
      }
    }

    if (recordStart) {
      recordStart.disabled = disabled;
    }
    if (recordStop && disabled) {
      recordStop.disabled = true;
    }

    if (recordStatus) {
      if (disabled) {
        recordStatus.innerHTML = `<span class="spinner-border spinner-border-sm text-warning me-1" role="status"></span> ${message || 'Sedang memproses AI…'}`;
      } else {
        recordStatus.textContent = 'Siap merekam';
      }
    }
  }

  // Render antarmuka AI Gemini untuk prompt teks dan voice note
  function renderAI() {
    root.innerHTML = `${pageIntro('INPUT PINTAR DENGAN AI', 'Catat dengan Suara atau Teks', 'Ceritakan transaksi keuanganmu dengan bahasa Indonesia santai. AI Gemini akan menyusun draft transaksi otomatis.')}
      <div id="ai-page-loading" class="ai-processing-box mb-3" style="display:none;">
        <span class="spinner-border spinner-border-sm text-warning" role="status"></span>
        <span class="fw-semibold text-dark" id="ai-page-loading-text">AI Gemini sedang memproses…</span>
      </div>
      <div class="grid-equal">
        <section class="panel">
          <div class="panel-head">
            <div><h3 class="panel-title">Tulis Kalimat Transaksi</h3><div class="panel-subtitle">Gunakan bahasa Indonesia sehari-hari</div></div>
            <span class="badge-emas"><i class="bi bi-stars"></i> AI GEMINI</span>
          </div>
          <form data-form="ai-text">
            <label class="form-label">Ceritakan transaksimu</label>
            <textarea class="form-control mb-3" name="text" rows="3" required placeholder="Contoh: Tadi siang beli kopi dan cemilan 45 ribu bayar pakai Tunai."></textarea>
            <div class="form-actions"><button class="btn-primary-soft" id="btn-submit-ai-page"><i class="bi bi-stars"></i> Buat Draft Transaksi</button></div>
          </form>
          <div class="muted-note mt-3">Transaksi tidak akan langsung disimpan ke database sebelum Anda memeriksa dan menyetujuinya.</div>
        </section>
        <section class="panel">
          <div class="panel-head">
            <div><h3 class="panel-title">Rekam Voice Note</h3><div class="panel-subtitle">Ucapkan transaksi, lalu kirim rekaman suara</div></div>
            <span class="stat-icon emas"><i class="bi bi-mic"></i></span>
          </div>
          <div class="d-flex align-items-center gap-3 flex-wrap">
            <button class="btn-outline-soft" id="record-start"><i class="bi bi-record-circle text-danger"></i> Mulai Rekam</button>
            <button class="btn-primary-soft" id="record-stop" disabled><i class="bi bi-stop-circle"></i> Selesai & Analisis</button>
            <span class="voice-status" id="record-status">Siap merekam</span>
          </div>
          <div class="form-hint mt-3">Peramban akan meminta izin mikrofon. Rekaman suara Anda diproses privat oleh AI Gemini.</div>
          <audio id="audio-preview" controls class="w-100 mt-3" hidden></audio>
        </section>
      </div>
      <section class="content-card">
        <div class="content-card-head">
          <div><h3>Draft Transaksi AI Menunggu Persetujuan</h3><p>Periksa draft di bawah ini sebelum dimasukkan ke saldo akun.</p></div>
        </div>
        ${(state.data.ai_drafts || []).length ? (state.data.ai_drafts || []).map(d => `
          <button class="list-item w-100 text-start bg-white border-0" data-action="open-draft" data-id="${d.id}">
            <span class="list-item-icon"><i class="bi bi-${d.source_type === 'voice' ? 'mic' : 'chat-left-text'}"></i></span>
            <span class="list-item-copy">
              <strong>Draft ${d.source_type === 'voice' ? 'Voice Note' : 'Prompt'} #${d.id}</strong>
              <small>${date(d.created_at)} · ${Array.isArray(d.missing_fields) ? d.missing_fields.length : 0} bagian perlu diperiksa</small>
            </span>
            ${pill('Menunggu Konfirmasi', 'warning')}
            <i class="bi bi-chevron-right ms-2 text-muted"></i>
          </button>
        `).join('') : empty('Belum ada draft AI', 'Draft hasil prompt dan rekaman suara akan muncul di sini.', 'bi-stars')}
        <div id="ai-draft-preview"></div>
      </section>`;

    $('#record-start')?.addEventListener('click', startRecording);
    $('#record-stop')?.addEventListener('click', stopRecording);
  }

  // Mulai perekaman mikrofon audio melalui MediaRecorder
  async function startRecording() {
    if (state.isAIBusy) return;
    if (!navigator.mediaDevices?.getUserMedia || !window.MediaRecorder) return toast('Browser belum mendukung perekaman audio.', 'error');
    try {
      state.audioStream = await navigator.mediaDevices.getUserMedia({ audio: true });
      const preferredMime = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg'].find(t => window.MediaRecorder.isTypeSupported?.(t));
      state.recorder = preferredMime ? new MediaRecorder(state.audioStream, { mimeType: preferredMime }) : new MediaRecorder(state.audioStream);
      const chunks = [];
      state.recorder.ondataavailable = e => { if (e.data.size) chunks.push(e.data); };
      state.recorder.onstop = async () => {
        const mime = state.recorder.mimeType || 'audio/webm';
        const blob = new Blob(chunks, { type: mime });
        const preview = $('#audio-preview');
        if (preview) { preview.src = URL.createObjectURL(blob); preview.hidden = false; }
        state.audioBlob = blob;
        state.audioMime = mime;
        state.audioStream?.getTracks().forEach(t => t.stop());
        state.audioStream = null;
        if ($('#record-start')) $('#record-start').disabled = true;
        if ($('#record-stop')) $('#record-stop').disabled = true;
        await parseAI(null, blob);
      };
      state.recorder.start();
      if ($('#record-start')) $('#record-start').disabled = true;
      if ($('#record-stop')) $('#record-stop').disabled = false;
      if ($('#record-status')) $('#record-status').innerHTML = '<span class="recording-dot"></span> Sedang merekam…';
    } catch (e) { toast('Izin mikrofon tidak tersedia: ' + e.message, 'error'); }
  }

  // Hentikan rekaman audio yang sedang aktif
  function stopRecording() {
    if (state.recorder?.state === 'recording') state.recorder.stop();
  }

  // Kirim data prompt teks atau berkas suara rekaman ke backend parser AI
  async function parseAI(text, audioBlob = null) {
    if (state.isAIBusy) return;
    const msg = audioBlob
      ? 'AI Gemini sedang menganalisis rekaman suara…'
      : 'AI Gemini sedang membaca instruksi transaksi…';
    togglePageAIState(true, msg);
    toast(msg, 'info');

    const fd = new FormData();
    fd.append('source_type', audioBlob ? 'voice' : 'text');
    fd.append('context', 'auto');
    if (text) fd.append('text', text);
    if (audioBlob) {
      const ext = audioBlob.type?.includes('mp4') ? 'm4a' : (audioBlob.type?.includes('ogg') ? 'ogg' : (audioBlob.type?.includes('wav') ? 'wav' : 'webm'));
      fd.append('audio', audioBlob, `voice-note.${ext}`);
    }
    try {
      const result = await api('ai.parse', { method: 'POST', formData: fd });
      state.aiDraft = { id: result.draft_id, payload: result.payload };
      await reload();
      state.page = 'ai';
      renderAI();
      showAIPreview();
      toast(result.message || 'Draft transaksi berhasil dibuat.');
    } catch (e) {
      togglePageAIState(false);
      toast(e.message || 'Gagal menganalisis dengan AI.', 'error');
    }
  }

  // Tampilkan form peninjauan draft transaksi hasil ekstraksi AI
  function showAIPreview(draft = null, id = null) {
    if (draft) state.aiDraft = { id, payload: draft };
    const target = $('#ai-draft-preview');
    if (!target || !state.aiDraft) return;
    const p = state.aiDraft.payload;
    const inferred = (name) => (state.data.accounts || []).find(a => a.name.toLowerCase() === String(name || '').toLowerCase())?.id || '';
    const missing = p.missing_fields || [];
    const transfer = p.type === 'transfer';
    const curCat = p.category || 'Makanan';
    const catOpts = ['Makanan', 'Minuman', 'Transportasi', 'Belanja', 'Tagihan', 'Gaji', 'Investasi', 'Lainnya']
      .map(c => `<option value="${c}" ${c.toLowerCase() === String(curCat).toLowerCase() ? 'selected' : ''}>${c}</option>`)
      .join('');

    target.innerHTML = `<div class="ai-draft mt-4 p-3 border rounded bg-white">
      <div class="d-flex justify-content-between align-items-start mb-3">
        <div><div class="eyebrow-line">DRAFT AI #${state.aiDraft.id}</div><h4 class="m-0">Periksa Hasil Analisis Transaksi</h4></div>
        ${pill(`Keyakinan ${Math.round(n(p.confidence) * 100)}%`, n(p.confidence) >= 0.8 ? 'positive' : 'warning')}
      </div>
      ${missing.length ? `<div class="callout warning mb-3"><strong>Perlu dilengkapi:</strong> AI belum yakin pada sebagian informasi. Lengkapi form sebelum menyimpan.</div>` : '<div class="callout mb-3">Informasi inti sudah lengkap terbaca. Periksa nominal dan akun rekening sebelum konfirmasi.</div>'}
      <form data-form="ai-confirm" data-draft-id="${state.aiDraft.id}">
        <div class="form-grid">
          <div class="form-field"><label class="form-label">Jenis Transaksi</label><select class="form-select" name="type" required><option value="expense" ${p.type === 'expense' ? 'selected' : ''}>Pengeluaran</option><option value="income" ${p.type === 'income' ? 'selected' : ''}>Pemasukan</option><option value="transfer" ${transfer ? 'selected' : ''}>Transfer</option></select></div>
          <div class="form-field"><label class="form-label">Nominal (Rp)</label><input class="form-control" name="amount" type="number" min="1" step="1" value="${esc(p.amount ?? '')}" required></div>
          <div class="form-field"><label class="form-label">Kategori</label><select class="form-select" name="category" required>${catOpts}</select></div>
          <div class="form-field"><label class="form-label">Tanggal</label><input class="form-control" name="occurred_at" type="date" value="${esc(p.date ?? new Date().toISOString().slice(0, 10))}" required></div>
          <div class="form-field"><label class="form-label">Akun Sumber / Tujuan</label><select class="form-select" name="account_id" required><option value="">Pilih akun</option>${accountOptions(inferred(p.account_name))}</select></div>
          <div class="form-field" data-ai-destination ${transfer ? '' : 'hidden'}><label class="form-label">Akun Tujuan Transfer</label><select class="form-select" name="destination_account_id"><option value="">Pilih akun tujuan</option>${accountOptions(inferred(p.destination_account_name))}</select></div>
          <div class="form-field full"><label class="form-label">Keterangan</label><input class="form-control" name="description" value="${esc(p.description ?? '')}" placeholder="Keterangan transaksi"></div>
        </div>
        <div class="form-actions mt-3">
          <button type="button" class="btn-outline-soft" data-action="cancel-ai" data-id="${state.aiDraft.id}">Batalkan Draft</button>
          <button class="btn-primary-soft"><i class="bi bi-check2-circle"></i> Konfirmasi & Simpan Transaksi</button>
        </div>
      </form>
    </div>`;

    const form = $('form[data-form="ai-confirm"]', target);
    form?.elements.type.addEventListener('change', () => {
      const isTransfer = form.elements.type.value === 'transfer';
      const destField = $('[data-ai-destination]', form);
      if (destField) destField.hidden = !isTransfer;
      form.elements.destination_account_id.required = isTransfer;
    });
  }

  // Buka draft AI dari daftar riwayat draft yang tersimpan
  async function openDraft(id) {
    try {
      const d = (state.data.ai_drafts || []).find(x => String(x.id) === String(id));
      if (!d) throw new Error('Draft tidak ditemukan.');
      showAIPreview(typeof d.payload === 'string' ? JSON.parse(d.payload) : d.payload, d.id);
      $('#ai-draft-preview')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    } catch (e) { toast(e.message, 'error'); }
  }

  // State internal untuk modul kripto
  let cryptoChart = null;
  let currentCryptoSymbol = 'BINANCE:BTCUSDT';
  let currentCryptoInterval = 'D';

  const cryptoCoinList = [
    { id: 'bitcoin', symbol: 'BTC', name: 'Bitcoin', pair: 'BINANCE:BTCUSDT', badge: 'btc', narrative: 'Digital Gold, Store of Value, Institutional Adoption.' },
    { id: 'ethereum', symbol: 'ETH', name: 'Ethereum', pair: 'BINANCE:ETHUSDT', badge: 'eth', narrative: 'Smart Contract, DeFi, RWA, Tokenization.' },
    { id: 'solana', symbol: 'SOL', name: 'Solana', pair: 'BINANCE:SOLUSDT', badge: 'sol', narrative: 'High-Performance Blockchain, Payments, DeFi.' },
    { id: 'binancecoin', symbol: 'BNB', name: 'BNB', pair: 'BINANCE:BNBUSDT', badge: 'bnb', narrative: 'Exchange Ecosystem, DeFi, On-chain Economy.' },
    { id: 'sui', symbol: 'SUI', name: 'Sui', pair: 'BINANCE:SUIUSDT', badge: 'sui', narrative: 'Move Language, Object-Centric Blockchain, Consumer Applications.' },
    { id: 'chainlink', symbol: 'LINK', name: 'Chainlink', pair: 'BINANCE:LINKUSDT', badge: 'link', narrative: 'Oracle, RWA, Cross-chain Interoperability.' },
    { id: 'avalanche-2', symbol: 'AVAX', name: 'Avalanche', pair: 'BINANCE:AVAXUSDT', badge: 'avax', narrative: 'Institutional Blockchain, Custom Networks, RWA.' },
    { id: 'near', symbol: 'NEAR', name: 'NEAR Protocol', pair: 'BINANCE:NEARUSDT', badge: 'near', narrative: 'Chain Abstraction, AI, User Experience.' },
    { id: 'quant-network', symbol: 'QNT', name: 'Quant Network', pair: 'BINANCE:QNTUSDT', badge: 'qnt', narrative: 'Enterprise Blockchain Interoperability, Overledger, Institutional Finance.' },
    { id: 'optimism', symbol: 'OP', name: 'Optimism', pair: 'BINANCE:OPUSDT', badge: 'op', narrative: 'Superchain, Modular Blockchain, Ethereum Layer 2.' },
    { id: 'aave', symbol: 'AAVE', name: 'Aave', pair: 'BINANCE:AAVEUSDT', badge: 'aave', narrative: 'Decentralized Lending, On-chain Credit.' },
    { id: 'ondo-finance', symbol: 'ONDO', name: 'Ondo Finance', pair: 'BYBIT:ONDOUSDT', badge: 'ondo', narrative: 'Real World Assets (RWA), Tokenized Treasury.' },
    { id: 'hyperliquid', symbol: 'HYPE', name: 'Hyperliquid', pair: 'BYBIT:HYPEUSDT', badge: 'hype', narrative: 'Decentralized Exchange, On-chain Trading, Perpetual Markets.' },
    { id: 'uniswap', symbol: 'UNI', name: 'Uniswap', pair: 'BINANCE:UNIUSDT', badge: 'uni', narrative: 'Decentralized Exchange, Liquidity Infrastructure.' },
    { id: 'morpho', symbol: 'MORPHO', name: 'Morpho', pair: 'BYBIT:MORPHOUSDT', badge: 'morpho', narrative: 'DeFi Lending Infrastructure, Capital Efficiency.' },
    { id: 'bittensor', symbol: 'TAO', name: 'Bittensor', pair: 'BINANCE:TAOUSDT', badge: 'tao', narrative: 'Decentralized AI, Machine Intelligence.' },
    { id: 'render-token', symbol: 'RENDER', name: 'Render Network', pair: 'BINANCE:RENDERUSDT', badge: 'render', narrative: 'Decentralized GPU, AI Compute, 3D Rendering.' },
    { id: 'akash-network', symbol: 'AKT', name: 'Akash Network', pair: 'GATEIO:AKTUSDT', badge: 'akt', narrative: 'Decentralized Cloud Computing, GPU Marketplace.' },
    { id: 'filecoin', symbol: 'FIL', name: 'Filecoin', pair: 'BINANCE:FILUSDT', badge: 'fil', narrative: 'Decentralized Storage, Data Infrastructure.' },
    { id: 'zcash', symbol: 'ZEC', name: 'Zcash', pair: 'BINANCE:ZECUSDT', badge: 'zec', narrative: 'Privacy, Zero-Knowledge Cryptography.' }
  ];

  function renderCoinIcon(symbol, size = 22) {
    const sym = String(symbol || '').toUpperCase();
    const lower = sym.toLowerCase();
    const ext = ['BTC', 'ETH', 'SOL', 'BNB'].includes(sym) ? 'svg' : 'png';
    return `<img src="assets/img/coins/${lower}.${ext}" alt="${esc(sym)}" class="coin-svg-icon" width="${size}" height="${size}" style="object-fit:cover; border-radius:50%; background:#ffffff;">`;
  }

  // Render halaman portofolio aset kripto dan integrasi harga pasar
  async function renderCrypto() {
    const assets = state.data.crypto_assets || [];
    const wallets = state.data.wallets || [];
    const trades = state.data.crypto_trades || [];
    const accounts = state.data.accounts || [];

    // Hitung ringkasan histori transaksi entry
    let totalEntryBuyUsd = 0;
    let totalEntrySellUsd = 0;
    trades.forEach(t => {
      const val = (n(t.quantity) * n(t.price_usd)) + n(t.fee_usd);
      if (t.side === 'buy') totalEntryBuyUsd += val;
      else totalEntrySellUsd += val;
    });

    root.innerHTML = `${pageIntro('PORTOFOLIO DIGITAL &amp; ANALISIS', 'Investasi', 'Pantau harga real-time 20 koin unggulan dengan narasi fundamental, analisis PnL, import on-chain wallet, serta chart TradingView interaktif.', '<button class="btn-primary-soft" id="btn-quick-trade"><i class="bi bi-plus-circle" aria-hidden="true"></i> Catat Entry Baru</button>')}
      
      <!-- Baris 1: Hero Stat Grid Proposional -->
      <div class="crypto-hero-grid">
        <div id="crypto-total-value" class="crypto-hero-card highlight">
          <div class="crypto-hero-head">
            <span>Total Nilai Portofolio</span>
            <span class="live-pulse-dot" title="Data diperbarui otomatis" aria-hidden="true"></span>
          </div>
          <div class="crypto-hero-val">—</div>
          <div class="crypto-hero-sub" id="crypto-total-idr">Memuat kurs…</div>
        </div>
        
        <div id="crypto-total-pnl" class="crypto-hero-card">
          <div class="crypto-hero-head">
            <span>Unrealized PnL</span>
            <span class="stat-icon hijau"><i class="bi bi-graph-up-arrow" aria-hidden="true"></i></span>
          </div>
          <div class="crypto-hero-val">—</div>
          <div class="crypto-hero-sub" id="crypto-pnl-percent">Selisih nilai pasar vs modal</div>
        </div>

        <div id="crypto-total-cost" class="crypto-hero-card">
          <div class="crypto-hero-head">
            <span>Total Modal Entry</span>
            <span class="stat-icon emas"><i class="bi bi-cash-stack" aria-hidden="true"></i></span>
          </div>
          <div class="crypto-hero-val">—</div>
          <div class="crypto-hero-sub">Akumulasi modal beli (cost basis)</div>
        </div>

        <div class="crypto-hero-card">
          <div class="crypto-hero-head">
            <span>Aset &amp; Status</span>
            <span class="stat-icon biru"><i class="bi bi-stack" aria-hidden="true"></i></span>
          </div>
          <div class="crypto-hero-val">${assets.length} <small class="fs-6 fw-normal text-muted">Aset</small></div>
          <div class="crypto-hero-sub" id="prices-updated"><i class="bi bi-clock-history" aria-hidden="true"></i> Menghubungkan…</div>
        </div>
      </div>

      <!-- Baris 2: Compact Coin Tickers Bar (20 Koin) -->
      <div class="crypto-tickers-bar" id="crypto-tickers-bar">
        ${cryptoCoinList.map(c => `
          <div class="coin-ticker-item ${c.pair === currentCryptoSymbol ? 'active' : ''}" data-pair="${c.pair}" data-coin="${c.name}" role="button" tabindex="0" aria-label="Tampilkan chart ${c.name}" title="${esc(c.name)}: ${esc(c.narrative)}">
            <div class="coin-ticker-left">
              <span class="coin-badge ${c.badge}">${renderCoinIcon(c.symbol, 22)}</span>
              <div>
                <div class="coin-ticker-name">${c.name}</div>
                <div class="coin-ticker-pair">${c.symbol}/USD</div>
                <div class="crypto-narrative text-truncate" style="font-size: 10px; max-width: 110px;" title="${esc(c.narrative)}">${esc(c.narrative)}</div>
              </div>
            </div>
            <div class="coin-ticker-right">
              <div class="coin-ticker-price" id="ticker-price-${c.id}">—</div>
              <span class="coin-ticker-pill pill-up" id="ticker-change-${c.id}">LIVE</span>
            </div>
          </div>
        `).join('')}
      </div>

      <!-- Baris 3: TradingView Real-Time Chart -->
      <section class="tv-chart-wrapper">
        <div class="tv-chart-toolbar">
          <div class="d-flex align-items-center gap-2">
            <span class="badge-emas"><i class="bi bi-activity" aria-hidden="true"></i> TRADINGVIEW LIVE</span>
            <strong id="tv-active-title" class="small text-dark">Bitcoin (BTC/USDT) <span class="crypto-narrative d-block fw-normal" style="font-size:11px;">Digital Gold, Store of Value, Institutional Adoption.</span></strong>
          </div>
          <div class="d-flex align-items-center gap-2 flex-wrap">
            <div class="tv-symbol-selector" role="group" aria-label="Pilih Aset Chart">
              ${cryptoCoinList.map(c => `
                <button type="button" class="tv-symbol-btn ${c.pair === currentCryptoSymbol ? 'active' : ''}" data-pair="${c.pair}" data-name="${c.name}">
                  ${renderCoinIcon(c.symbol, 16)} ${c.symbol}
                </button>
              `).join('')}
            </div>
            <div class="btn-group btn-group-sm" role="group" aria-label="Pilih Interval Waktu">
              <button type="button" class="btn btn-outline-secondary btn-sm tv-interval-btn ${currentCryptoInterval === '60' ? 'active' : ''}" data-interval="60">1H</button>
              <button type="button" class="btn btn-outline-secondary btn-sm tv-interval-btn ${currentCryptoInterval === '240' ? 'active' : ''}" data-interval="240">4H</button>
              <button type="button" class="btn btn-outline-secondary btn-sm tv-interval-btn ${currentCryptoInterval === 'D' ? 'active' : ''}" data-interval="D">1D</button>
              <button type="button" class="btn btn-outline-secondary btn-sm tv-interval-btn ${currentCryptoInterval === 'W' ? 'active' : ''}" data-interval="W">1W</button>
            </div>
            <button class="btn btn-sm btn-outline-secondary" id="refresh-prices" title="Perbarui harga pasar CoinGecko" aria-label="Perbarui harga"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i></button>
          </div>
        </div>
        <div id="tv-chart-container" class="tv-chart-frame-box">
          <div class="d-flex align-items-center justify-content-center h-100 text-muted">
            <span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span> Memuat TradingView Chart…
          </div>
        </div>
      </section>

      <!-- Baris 4: Analisis PnL & Form Aksi Cepat -->
      <div class="grid-main-side mb-4">
        <!-- Grafik Analisis PnL Portofolio -->
        <section class="panel">
          <div class="panel-head">
            <div>
              <h3 class="panel-title">Analisis Nilai Pasar vs Modal Entry</h3>
              <div class="panel-subtitle">Perbandingan modal beli awal dengan estimasi pasar saat ini per aset</div>
            </div>
            <span class="badge-emas"><i class="bi bi-bar-chart-line" aria-hidden="true"></i> Analisis</span>
          </div>
          <div class="chart-frame-mobile" style="height: 250px; position: relative;">
            <canvas id="crypto-pnl-chart" aria-label="Grafik Analisis Modal vs Nilai Pasar Kripto" role="img"></canvas>
          </div>
          <div class="legend-row mt-3">
            <span><i class="legend-dot" style="background:#14243b"></i>Modal Entry Beli</span>
            <span><i class="legend-dot" style="background:#059669"></i>Estimasi Nilai Pasar</span>
          </div>
        </section>

        <!-- Form Aksi Cepat: Catat Entry Transaksi / Import Dompet -->
        <section class="panel" id="panel-crypto-actions">
          <div class="panel-head">
            <div>
              <h3 class="panel-title">Kelola &amp; Catat Entry</h3>
              <div class="panel-subtitle">Catat jual/beli aset atau import dompet blockchain</div>
            </div>
          </div>
          
          <ul class="nav nav-tabs nav-fill mb-3" id="cryptoActionTabs" role="tablist">
            <li class="nav-item" role="presentation">
              <button class="nav-link active small py-2" id="tab-trade-btn" data-bs-toggle="tab" data-bs-target="#tab-trade" type="button" role="tab"><i class="bi bi-pencil-square me-1"></i> Catat Entry</button>
            </li>
            <li class="nav-item" role="presentation">
              <button class="nav-link small py-2" id="tab-wallet-btn" data-bs-toggle="tab" data-bs-target="#tab-wallet" type="button" role="tab"><i class="bi bi-wallet2 me-1"></i> Import Dompet</button>
            </li>
          </ul>

          <div class="tab-content">
            <!-- Tab 1: Catat Transaksi Entry (Buy/Sell) -->
            <div class="tab-pane fade show active" id="tab-trade" role="tabpanel">
              <form data-form="crypto-trade">
                <div class="form-grid">
                  <div class="form-field full">
                    <label class="form-label" for="trade-symbol">Pilih Koin</label>
                    <select class="form-select" id="trade-symbol" name="symbol" required>
                      ${cryptoCoinList.map(c => `<option value="${c.symbol}">${c.name} (${c.symbol})</option>`).join('')}
                    </select>
                    <div class="form-hint text-primary mt-1" id="trade-narrative-hint" style="font-size:12px;"></div>
                  </div>
                  <div class="form-field">
                    <label class="form-label" for="trade-side">Jenis Transaksi</label>
                    <select class="form-select" id="trade-side" name="side" required>
                      <option value="buy">Beli (Entry / Akumulasi)</option>
                      <option value="sell">Jual (Take Profit / Exit)</option>
                    </select>
                  </div>
                  <div class="form-field">
                    <label class="form-label" for="trade-qty">Jumlah Koin</label>
                    <input class="form-control" id="trade-qty" name="quantity" type="number" min="0.00000001" step="any" required placeholder="Contoh: 0.05">
                  </div>
                  <div class="form-field">
                    <label class="form-label" for="trade-price">Harga Entry/Exit (USD)</label>
                    <input class="form-control" id="trade-price" name="price_usd" type="number" min="0.0001" step="any" required placeholder="Contoh: 65000">
                  </div>
                  <div class="form-field">
                    <label class="form-label" for="trade-fee">Biaya / Fee (USD)</label>
                    <input class="form-control" id="trade-fee" name="fee_usd" type="number" min="0" step="any" value="0" placeholder="0">
                  </div>
                  <div class="form-field">
                    <label class="form-label" id="trade-account-label" for="trade-account-id">Rekening Sumber Dana (Beli)</label>
                    <select class="form-select" id="trade-account-id" name="account_id" required>
                      <option value="">-- Pilih Rekening / Kas --</option>
                      ${accounts.map(a => `<option value="${a.id}">${esc(a.name)} (Saldo: ${idr(a.balance)})</option>`).join('')}
                    </select>
                  </div>
                  <div class="form-field">
                    <label class="form-label" for="trade-amount-idr">Estimasi Nominal (IDR)</label>
                    <input class="form-control" id="trade-amount-idr" name="amount_idr" type="number" step="any" min="1" readonly placeholder="Otomatis dihitung">
                    <div class="form-hint" id="trade-idr-hint">Otomatis terhitung dari kurs pasar terkini</div>
                  </div>
                  <div class="form-field">
                    <label class="form-label" for="trade-note">Catatan Entry</label>
                    <input class="form-control" id="trade-note" name="note" maxlength="160" placeholder="Contoh: DCA mingguan / Take profit 50%">
                  </div>
                </div>
                <div class="form-actions mt-3">
                  <button class="btn-primary-soft w-100" type="submit" id="btn-submit-trade">
                    <i class="bi bi-check2-circle" aria-hidden="true"></i> Simpan Transaksi Entry
                  </button>
                </div>
              </form>
            </div>

            <!-- Tab 2: Import Public Wallet -->
            <div class="tab-pane fade" id="tab-wallet" role="tabpanel">
              <form data-form="wallet">
                <div class="form-grid">
                  <div class="form-field">
                    <label class="form-label" for="wallet-chain">Jaringan Blockchain</label>
                    <select class="form-select" id="wallet-chain" name="chain">
                      <option value="Bitcoin">Bitcoin (BTC)</option>
                      <option value="Ethereum">Ethereum (ETH)</option>
                      <option value="Solana">Solana (SOL)</option>
                      <option value="Sui">Sui (SUI)</option>
                    </select>
                  </div>
                  <div class="form-field">
                    <label class="form-label" for="wallet-label">Label Dompet</label>
                    <input class="form-control" id="wallet-label" name="label" value="Dompet Utama">
                  </div>
                  <div class="form-field full">
                    <label class="form-label" for="wallet-address">Alamat Publik (Watch-only)</label>
                    <input class="form-control" id="wallet-address" name="address" required maxlength="180" placeholder="Alamat publik, jangan pernah masukkan private key">
                    <div class="form-hint text-success mt-1"><i class="bi bi-shield-check"></i> Saldo on-chain (BTC, ETH, SOL, SUI) otomatis ditarik dan dimasukkan ke portofolio aset &amp; kas akun.</div>
                  </div>
                </div>
                <div class="form-actions mt-3">
                  <button class="btn-primary-soft w-100" type="submit">
                    <i class="bi bi-wallet2" aria-hidden="true"></i> Import Alamat Dompet
                  </button>
                </div>
              </form>
            </div>
          </div>
        </section>
      </div>

      <!-- Baris 5: Tabel Portofolio Aset Kripto -->
      <section class="content-card mb-4">
        <div class="content-card-head">
          <div>
            <h3>Portofolio Aset Kripto Saya</h3>
            <p>Rincian kuantitas koin, harga beli rata-rata, nilai pasar terkini, dan profit/loss berjalan.</p>
          </div>
        </div>
        <div id="crypto-holdings">
          ${assets.length ? `
            <div class="table-wrap kf-table-desktop"><table class="table">
              <thead>
                <tr>
                  <th>Aset</th>
                  <th>Jumlah Koin</th>
                  <th>Harga Beli Rata-Rata</th>
                  <th>Harga Sekarang</th>
                  <th>Nilai Pasar</th>
                  <th>Unrealized PnL</th>
                </tr>
              </thead>
              <tbody>
                ${assets.map(a => {
      const coinMeta = cryptoCoinList.find(c => c.symbol === a.symbol);
      return `
                  <tr data-asset="${a.id}" data-coin-id="${esc(a.coingecko_id)}">
                    <td>
                      <div class="primary-cell d-flex align-items-center gap-2">
                        <span class="coin-badge ${a.symbol.toLowerCase()}">${renderCoinIcon(a.symbol, 22)}</span>
                        <div>
                          <strong>${esc(a.name)}</strong>
                          <div class="secondary-cell">${esc(a.symbol)}</div>
                          ${coinMeta ? `<div class="crypto-narrative mt-1" style="font-size:11px;"><i class="bi bi-tag me-1"></i>${esc(coinMeta.narrative)}</div>` : ''}
                        </div>
                      </div>
                    </td>
                    <td class="fw-semibold">${n(a.quantity).toLocaleString('en-US', { maximumFractionDigits: 8 })}</td>
                    <td>${usd(a.average_buy_price_usd)}</td>
                    <td class="live-price">—</td>
                    <td class="market-value fw-bold">—</td>
                    <td class="live-pnl">—</td>
                  </tr>`;
    }).join('')}
              </tbody>
            </table></div>
            <div class="kf-card-list">
              ${assets.map(a => {
      const coinMeta = cryptoCoinList.find(c => c.symbol === a.symbol);
      return `<article class="kf-invest-card" data-asset="${a.id}" data-coin-id="${esc(a.coingecko_id)}">
                  <div class="kf-invest-head">
                    <span class="coin-badge ${a.symbol.toLowerCase()}">${renderCoinIcon(a.symbol, 22)}</span>
                    <div class="kf-invest-title">
                      <strong>${esc(a.name)}</strong>
                      <span>${esc(a.symbol)}${coinMeta ? ' · ' + esc(coinMeta.narrative) : ''}</span>
                    </div>
                  </div>
                  <div class="kf-invest-grid">
                    <span><small>Jumlah Koin</small><strong>${n(a.quantity).toLocaleString('en-US', { maximumFractionDigits: 8 })}</strong></span>
                    <span><small>Harga Beli</small><strong>${usd(a.average_buy_price_usd)}</strong></span>
                    <span><small>Harga Sekarang</small><strong class="live-price">—</strong></span>
                    <span><small>Nilai Pasar</small><strong class="market-value">—</strong></span>
                  </div>
                  <div class="kf-invest-pnl"><small>Unrealized PnL</small><span class="live-pnl">—</span></div>
                </article>`;
    }).join('')}
            </div>` : empty('Belum ada kepemilikan aset kripto', 'Masukkan aset pertama kamu melalui form di atas untuk memulai pemantauan.')}
        </div>
      </section>

      <!-- Baris 6: Tabel Riwayat Data Histori Entry & Transaksi -->
      <section class="content-card">
        <div class="content-card-head">
          <div>
            <h3>Data Histori Entry &amp; Transaksi</h3>
            <p>Riwayat harga entry, jumlah koin yang dibeli atau dijual, dan total nilai transaksi.</p>
          </div>
          <div class="d-flex gap-2">
            <span class="badge-trade-buy"><i class="bi bi-arrow-down-left" aria-hidden="true"></i> Total Beli: ${usd(totalEntryBuyUsd)}</span>
            <span class="badge-trade-sell"><i class="bi bi-arrow-up-right" aria-hidden="true"></i> Total Jual: ${usd(totalEntrySellUsd)}</span>
          </div>
        </div>
        <div id="crypto-trades-history">
          ${trades.length ? `
            <div class="table-wrap kf-table-desktop"><table class="table">
              <thead>
                <tr>
                  <th>Waktu Entry</th>
                  <th>Aset</th>
                  <th>Jenis</th>
                  <th>Jumlah Koin</th>
                  <th>Harga Entry (USD)</th>
                  <th>Total Transaksi</th>
                  <th>Fee</th>
                  <th>Catatan</th>
                </tr>
              </thead>
              <tbody>
                ${trades.map(t => {
      const totalTrade = (n(t.quantity) * n(t.price_usd)) + n(t.fee_usd);
      const isBuy = t.side === 'buy';
      return `<tr>
                    <td>${date(t.traded_at)}</td>
                    <td>
                      <div class="d-flex align-items-center gap-2">
                        <span class="coin-badge ${(t.symbol || '').toLowerCase()}">${renderCoinIcon(t.symbol, 18)}</span>
                        <div>
                          <div class="primary-cell">${esc(t.name || t.symbol)}</div>
                          <div class="secondary-cell">${esc(t.symbol)}</div>
                        </div>
                      </div>
                    </td>
                    <td><span class="${isBuy ? 'badge-trade-buy' : 'badge-trade-sell'}">${isBuy ? 'BELI (ENTRY)' : 'JUAL (EXIT)'}</span></td>
                    <td class="fw-semibold">${n(t.quantity).toLocaleString('en-US', { maximumFractionDigits: 8 })}</td>
                    <td class="fw-bold">${usd(t.price_usd)}</td>
                    <td class="fw-bold">${usd(totalTrade)}</td>
                    <td>${n(t.fee_usd) > 0 ? usd(t.fee_usd) : '—'}</td>
                    <td><small class="text-muted">${esc(t.note || '—')}</small></td>
                  </tr>`;
    }).join('')}
              </tbody>
            </table></div>
            <div class="kf-card-list">
              ${trades.map(t => {
      const totalTrade = (n(t.quantity) * n(t.price_usd)) + n(t.fee_usd);
      const isBuy = t.side === 'buy';
      return `<article class="kf-invest-card">
                  <div class="kf-invest-head">
                    <span class="coin-badge ${(t.symbol || '').toLowerCase()}">${renderCoinIcon(t.symbol, 18)}</span>
                    <div class="kf-invest-title">
                      <strong>${esc(t.name || t.symbol)}</strong>
                      <span>${date(t.traded_at)} · ${esc(t.symbol)}</span>
                    </div>
                    <span class="${isBuy ? 'badge-trade-buy' : 'badge-trade-sell'}">${isBuy ? 'BELI' : 'JUAL'}</span>
                  </div>
                  <div class="kf-invest-grid">
                    <span><small>Jumlah Koin</small><strong>${n(t.quantity).toLocaleString('en-US', { maximumFractionDigits: 8 })}</strong></span>
                    <span><small>Harga Entry</small><strong>${usd(t.price_usd)}</strong></span>
                    <span><small>Total Transaksi</small><strong>${usd(totalTrade)}</strong></span>
                    <span><small>Fee</small><strong>${n(t.fee_usd) > 0 ? usd(t.fee_usd) : '—'}</strong></span>
                  </div>
                  <div class="kf-invest-note">${esc(t.note || '—')}</div>
                </article>`;
    }).join('')}
            </div>` : empty('Belum ada riwayat transaksi entry', 'Catat transaksi entry beli atau jual pertamamu pada panel di atas.')}
        </div>
      </section>`;

    // Event listeners
    $('#refresh-prices')?.addEventListener('click', () => loadCryptoPrices(true));
    $('#btn-quick-trade')?.addEventListener('click', () => {
      $('#panel-crypto-actions')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
      $('#trade-qty')?.focus();
    });

    // Event listener interaktif transaksi entry (Beli/Jual & kalkulasi nominal IDR)
    const tradeSideEl = $('#trade-side');
    const tradeAccountLabel = $('#trade-account-label');
    const tradeSymbolEl = $('#trade-symbol');
    const tradeQtyEl = $('#trade-qty');
    const tradePriceEl = $('#trade-price');
    const tradeFeeEl = $('#trade-fee');
    const tradeAmountIdrEl = $('#trade-amount-idr');
    const tradeIdrHint = $('#trade-idr-hint');

    function updateTradeIdrCalc() {
      const side = tradeSideEl?.value || 'buy';
      if (tradeAccountLabel) {
        tradeAccountLabel.textContent = side === 'buy'
          ? 'Rekening Sumber Dana (Beli: saldo berkurang)'
          : 'Rekening Penerimaan Dana (Jual: saldo bertambah)';
      }
      const qty = n(tradeQtyEl?.value);
      const price = n(tradePriceEl?.value);
      const fee = n(tradeFeeEl?.value);

      let btcPriceIdr = state.prices?.['bitcoin']?.idr || 0;
      let btcPriceUsd = state.prices?.['bitcoin']?.usd || 1;
      let usdToIdrRate = btcPriceIdr > 0 && btcPriceUsd > 0 ? (btcPriceIdr / btcPriceUsd) : 16000;

      if (qty > 0 && price > 0) {
        const totalUsd = (qty * price) + (side === 'buy' ? fee : -fee);
        const totalIdr = Math.max(1, Math.round(totalUsd * usdToIdrRate));
        if (tradeAmountIdrEl) tradeAmountIdrEl.value = totalIdr;
        if (tradeIdrHint) tradeIdrHint.textContent = `Estimasi: ${usd(totalUsd)} ≈ ${idr(totalIdr)} (Kurs: 1 USD ≈ ${idr(Math.round(usdToIdrRate))})`;
      } else {
        if (tradeAmountIdrEl) tradeAmountIdrEl.value = '';
        if (tradeIdrHint) tradeIdrHint.textContent = 'Otomatis terhitung dari kurs pasar terkini';
      }
    }

    tradeSideEl?.addEventListener('change', updateTradeIdrCalc);
    tradeQtyEl?.addEventListener('input', updateTradeIdrCalc);
    tradePriceEl?.addEventListener('input', updateTradeIdrCalc);
    tradeFeeEl?.addEventListener('input', updateTradeIdrCalc);

    function fillLivePrice(symbol) {
      const coin = cryptoCoinList.find(c => c.symbol === symbol);
      const coinId = coin ? coin.id : 'bitcoin';
      const liveP = state.prices?.[coinId]?.usd;
      if (liveP && tradePriceEl && (!tradePriceEl.value || tradePriceEl.dataset.autofilled === 'true')) {
        tradePriceEl.value = liveP;
        tradePriceEl.dataset.autofilled = 'true';
        updateTradeIdrCalc();
      }
      const hint = $('#trade-narrative-hint');
      if (hint && coin) {
        hint.innerHTML = `<i class="bi bi-info-circle me-1"></i><span class="text-muted">Narasi:</span> <strong class="crypto-narrative">${esc(coin.narrative)}</strong>`;
      }
    }

    tradeSymbolEl?.addEventListener('change', () => {
      fillLivePrice(tradeSymbolEl.value);
    });

    tradePriceEl?.addEventListener('input', () => {
      tradePriceEl.dataset.autofilled = 'false';
    });

    if (tradeSymbolEl) fillLivePrice(tradeSymbolEl.value);

    // Event listeners untuk pemilih simbol TradingView di toolbar
    $$('.tv-symbol-btn').forEach(btn => {
      btn.addEventListener('click', () => {
        const pair = btn.dataset.pair;
        const name = btn.dataset.name;
        changeTradingViewSymbol(pair, name);
      });
    });

    // Event listeners untuk coin ticker items di atas chart
    $$('.coin-ticker-item').forEach(item => {
      item.addEventListener('click', () => {
        const pair = item.dataset.pair;
        const name = item.dataset.coin;
        changeTradingViewSymbol(pair, name);
      });
      item.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          const pair = item.dataset.pair;
          const name = item.dataset.coin;
          changeTradingViewSymbol(pair, name);
        }
      });
    });

    // Event listeners untuk interval waktu TradingView
    $$('.tv-interval-btn').forEach(btn => {
      btn.addEventListener('click', () => {
        const intv = btn.dataset.interval;
        changeTradingViewInterval(intv);
      });
    });

    // Inisialisasi TradingView widget & chart analisis
    initTradingViewChart(currentCryptoSymbol, currentCryptoInterval);
    drawCryptoPnlChart();
    loadCryptoPrices();
  }

  // Ganti simbol TradingView secara real-time tanpa refresh halaman
  function changeTradingViewSymbol(pair, name) {
    if (!pair) return;
    currentCryptoSymbol = pair;

    // Update active class pada selector
    $$('.tv-symbol-btn').forEach(b => b.classList.toggle('active', b.dataset.pair === pair));
    $$('.coin-ticker-item').forEach(c => c.classList.toggle('active', c.dataset.pair === pair));

    const coin = cryptoCoinList.find(c => c.pair === pair);
    const titleEl = $('#tv-active-title');
    if (titleEl && name) {
      titleEl.innerHTML = `${esc(name)} (${pair.split(':')[1] || pair}) ${coin ? `<span class="crypto-narrative d-block fw-normal mt-1" style="font-size:11px;">${esc(coin.narrative)}</span>` : ''}`;
    }

    const sym = coin ? coin.symbol : '';
    const tradeSymbolEl = $('#trade-symbol');
    if (sym && tradeSymbolEl && tradeSymbolEl.value !== sym) {
      tradeSymbolEl.value = sym;
      tradeSymbolEl.dispatchEvent(new Event('change'));
    }

    initTradingViewChart(currentCryptoSymbol, currentCryptoInterval);
  }

  // Ganti interval TradingView secara real-time
  function changeTradingViewInterval(interval) {
    if (!interval) return;
    currentCryptoInterval = interval;
    $$('.tv-interval-btn').forEach(b => b.classList.toggle('active', b.dataset.interval === interval));
    initTradingViewChart(currentCryptoSymbol, currentCryptoInterval);
  }

  // Inisialisasi widget TradingView Advanced Real-Time Chart
  function initTradingViewChart(symbol, interval) {
    const container = $('#tv-chart-container');
    if (!container) return;

    // Bersihkan container lama
    container.innerHTML = '<div id="tv-inner-widget" style="width:100%;height:100%;"></div>';

    // Periksa apakah library TradingView sudah siap
    if (window.TradingView && window.TradingView.widget) {
      try {
        new window.TradingView.widget({
          autosize: true,
          symbol: symbol,
          interval: interval,
          timezone: 'Asia/Jakarta',
          theme: 'light',
          style: '1',
          locale: 'id',
          toolbar_bg: '#ffffff',
          enable_publishing: false,
          hide_side_toolbar: false,
          allow_symbol_change: true,
          save_image: false,
          container_id: 'tv-inner-widget'
        });
        return;
      } catch (err) {
        console.warn('TradingView constructor retry', err);
      }
    }

    // Fallback iframe responsif TradingView jika script tv.js masih dalam proses memuat
    const safeSymbol = encodeURIComponent(symbol);
    const safeInterval = encodeURIComponent(interval);
    container.innerHTML = `
      <iframe src="https://s.tradingview.com/widgetembed/?frameElementId=tv-iframe&symbol=${safeSymbol}&interval=${safeInterval}&symboledit=1&saveimage=0&toolbarbg=f1f3f6&studies=%5B%5D&theme=light&style=1&timezone=Asia%2FJakarta&studies_overrides=%7B%7D&overrides=%7B%7D&enabled_features=%5B%5D&disabled_features=%5B%5D&locale=id&utm_source=localhost&utm_medium=widget&utm_campaign=chart&utm_term=${safeSymbol}"
        style="width:100%;height:100%;border:0;"
        title="TradingView Real-Time Chart"
        loading="lazy"
        allowtransparency="true"
        scrolling="no">
      </iframe>`;
  }

  // Gambar grafik Chart.js: Modal Entry vs Estimasi Nilai Pasar per koin
  function drawCryptoPnlChart() {
    const canvas = $('#crypto-pnl-chart');
    if (!canvas || !window.Chart) return;
    if (cryptoChart) {
      cryptoChart.destroy();
      cryptoChart = null;
    }

    const assets = state.data.crypto_assets || [];
    if (!assets.length) {
      const parent = canvas.parentElement;
      if (parent) {
        parent.innerHTML = '<div class="d-flex align-items-center justify-content-center h-100 text-muted small"><i class="bi bi-info-circle me-1" aria-hidden="true"></i> Catat aset terlebih dahulu untuk melihat grafik perbandingan modal vs nilai pasar.</div>';
      }
      return;
    }

    const labels = [];
    const costData = [];
    const marketData = [];

    assets.forEach(a => {
      const price = n(state.prices?.[a.coingecko_id]?.usd);
      const qty = n(a.quantity);
      const avg = n(a.average_buy_price_usd);
      const cost = avg * qty;
      const market = price * qty;

      labels.push(a.symbol);
      costData.push(cost);
      marketData.push(market);
    });

    cryptoChart = new Chart(canvas, {
      type: 'bar',
      data: {
        labels,
        datasets: [
          {
            label: 'Modal Entry (USD)',
            data: costData,
            backgroundColor: '#14243b',
            borderRadius: 6,
            maxBarThickness: 28
          },
          {
            label: 'Nilai Pasar (USD)',
            data: marketData,
            backgroundColor: '#059669',
            borderRadius: 6,
            maxBarThickness: 28
          }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { display: false },
          tooltip: {
            callbacks: {
              label: c => `${c.dataset.label}: ${usd(c.parsed.y)}`
            }
          }
        },
        scales: {
          x: {
            grid: { display: false },
            border: { display: false },
            ticks: { color: '#64748b', font: { size: 11, weight: 'bold' } }
          },
          y: {
            grid: { color: '#e2e8f0' },
            border: { display: false },
            ticks: {
              color: '#64748b',
              font: { size: 10 },
              callback: v => '$' + new Intl.NumberFormat('en-US', { notation: 'compact' }).format(v)
            }
          }
        }
      }
    });
  }

  // Muat harga kurs kripto BTC/ETH/SOL/BNB dari endpoint CoinGecko
  async function loadCryptoPrices(force = false) {
    if (state.page !== 'crypto' && !force) return;
    try {
      const result = await api('crypto.prices');
      state.prices = result.prices;
      state.pricesAt = new Date();

      // Perbarui compact coin tickers bar
      cryptoCoinList.forEach(c => {
        const p = state.prices[c.id] || {};
        const priceEl = $(`#ticker-price-${c.id}`);
        const changeEl = $(`#ticker-change-${c.id}`);

        if (priceEl && p.usd != null) {
          priceEl.textContent = usd(p.usd);
        }

        if (changeEl) {
          const chg = n(p.usd_24h_change);
          const isUp = chg >= 0;
          changeEl.textContent = `${isUp ? '+' : ''}${chg.toFixed(2)}%`;
          changeEl.className = `coin-ticker-pill ${isUp ? 'pill-up' : 'pill-down'}`;
        }
      });

      const updated = $('#prices-updated');
      if (updated) {
        updated.innerHTML = `<i class="bi bi-check2-circle text-success" aria-hidden="true"></i> Live ${state.pricesAt.toLocaleTimeString('id-ID')} · CoinGecko`;
      }

      updatePortfolioValues();
    } catch (e) {
      const updated = $('#prices-updated');
      if (updated) {
        updated.innerHTML = `<span class="text-danger"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> Gagal memuat kurs terkini</span>`;
      }
    }
  }

  // Kalkulasi estimasi nilai pasar portofolio dan Unrealized PnL secara reaktif & seamless
  function updatePortfolioValues() {
    if (!state.prices) return;
    let totalMarketVal = 0;
    let totalCostVal = 0;
    let btcPriceIdr = state.prices['bitcoin']?.idr || 0;
    let btcPriceUsd = state.prices['bitcoin']?.usd || 1;
    let usdToIdrRate = btcPriceIdr > 0 && btcPriceUsd > 0 ? (btcPriceIdr / btcPriceUsd) : 16000;

    const assets = state.data.crypto_assets || [];
    assets.forEach(a => {
      const price = n(state.prices[a.coingecko_id]?.usd);
      const qty = n(a.quantity);
      const avg = n(a.average_buy_price_usd);
      const market = price * qty;
      const basis = avg * qty;
      const pnl = market - basis;
      const pnlPercent = basis > 0 ? ((pnl / basis) * 100) : 0;

      totalMarketVal += market;
      totalCostVal += basis;

      // Perbarui baris tabel desktop dan kartu mobile dengan data yang sama.
      $$(`[data-asset="${a.id}"]`).forEach(row => {
        const livePrice = $('.live-price', row);
        const marketValue = $('.market-value', row);
        const livePnl = $('.live-pnl', row);

        if (livePrice) livePrice.textContent = price ? usd(price) : '—';
        if (marketValue) marketValue.textContent = usd(market);
        if (livePnl) {
          const isProf = pnl >= 0;
          livePnl.innerHTML = `<span class="${isProf ? 'pnl-positive' : 'pnl-negative'}">${isProf ? '+' : ''}${usd(pnl)} <small>(${isProf ? '+' : ''}${pnlPercent.toFixed(2)}%)</small></span>`;
        }
      });
    });

    const netPnl = totalMarketVal - totalCostVal;
    const netPnlPercent = totalCostVal > 0 ? ((netPnl / totalCostVal) * 100) : 0;
    const isTotalProf = netPnl >= 0;

    // Perbarui Hero Card 1 (Total Nilai Portofolio)
    const totalValEl = $('#crypto-total-value .crypto-hero-val');
    const totalIdrEl = $('#crypto-total-idr');
    if (totalValEl) totalValEl.textContent = usd(totalMarketVal);
    if (totalIdrEl) totalIdrEl.textContent = `≈ ${idr(totalMarketVal * usdToIdrRate)} (est. IDR)`;

    // Perbarui Hero Card 2 (Unrealized PnL)
    const pnlValEl = $('#crypto-total-pnl .crypto-hero-val');
    const pnlSubEl = $('#crypto-pnl-percent');
    if (pnlValEl) {
      pnlValEl.textContent = `${isTotalProf ? '+' : ''}${usd(netPnl)}`;
      pnlValEl.className = `crypto-hero-val ${isTotalProf ? 'pnl-positive' : 'pnl-negative'}`;
    }
    if (pnlSubEl) {
      pnlSubEl.innerHTML = `<span class="${isTotalProf ? 'badge-trade-buy' : 'badge-trade-sell'}">${isTotalProf ? '+' : ''}${netPnlPercent.toFixed(2)}% Return</span> vs Modal Entry`;
    }

    // Perbarui Hero Card 3 (Total Modal Entry)
    const costValEl = $('#crypto-total-cost .crypto-hero-val');
    if (costValEl) costValEl.textContent = usd(totalCostVal);

    // Update grafik Chart.js secara in-place jika chart ada
    if (cryptoChart && assets.length) {
      const costData = [];
      const marketData = [];
      assets.forEach(a => {
        const price = n(state.prices[a.coingecko_id]?.usd);
        const qty = n(a.quantity);
        const avg = n(a.average_buy_price_usd);
        costData.push(avg * qty);
        marketData.push(price * qty);
      });
      cryptoChart.data.datasets[0].data = costData;
      cryptoChart.data.datasets[1].data = marketData;
      cryptoChart.update('none'); // Update halus tanpa animasi mengganggu
    }
  }

  // State internal untuk modul Saham ID (BEI)
  let stockChart = null;
  let currentStockTicker = 'BBCA';
  let currentStockInterval = 'D';

  const defaultStockWatchlist = [
    { ticker: 'BBCA', name: 'Bank Central Asia', tv: 'IDX:BBCA' },
    { ticker: 'BBRI', name: 'Bank Rakyat Indonesia', tv: 'IDX:BBRI' },
    { ticker: 'TLKM', name: 'Telkom Indonesia', tv: 'IDX:TLKM' },
    { ticker: 'ASII', name: 'Astra International', tv: 'IDX:ASII' },
    { ticker: 'GOTO', name: 'GoTo Gojek Tokopedia', tv: 'IDX:GOTO' }
  ];

  function getStockWatchlist() {
    const list = [...defaultStockWatchlist];
    const owned = state.data.stock_assets || [];
    owned.forEach(a => {
      const sym = (a.symbol || '').toUpperCase().trim();
      if (sym && !list.some(item => item.ticker === sym)) {
        list.push({ ticker: sym, name: a.name || sym, tv: `IDX:${sym}` });
      }
    });
    return list;
  }

  // Render halaman portofolio Saham ID (BEI) & analisis pasar
  async function renderSaham() {
    const assets = state.data.stock_assets || [];
    const trades = state.data.stock_trades || [];
    const accounts = state.data.accounts || [];
    const watchlist = getStockWatchlist();

    // Hitung akumulasi histori transaksi saham
    let totalEntryBuyIdr = 0;
    let totalEntrySellIdr = 0;
    trades.forEach(t => {
      const val = (n(t.quantity) * n(t.price)) + (t.side === 'buy' ? n(t.fee) : -n(t.fee));
      if (t.side === 'buy') totalEntryBuyIdr += val;
      else totalEntrySellIdr += val;
    });

    const activeStock = watchlist.find(w => w.ticker === currentStockTicker) || { ticker: currentStockTicker, name: currentStockTicker };

    root.innerHTML = `${pageIntro('PORTOFOLIO SAHAM BEI &amp; ANALISIS', 'Investasi Saham ID', 'Pantau saham Bursa Efek Indonesia (IDX) real-time, grafik TradingView, analisis PnL per saham, dan data histori entry transaksi.', '<button class="btn-primary-soft" id="btn-quick-stock-trade"><i class="bi bi-plus-circle" aria-hidden="true"></i> Catat Transaksi Saham</button>')}

      <!-- Baris 1: Hero Stat Grid Proposional Saham -->
      <div class="crypto-hero-grid">
        <div id="stock-total-value" class="crypto-hero-card highlight">
          <div class="crypto-hero-head">
            <span>Total Nilai Portofolio</span>
            <span class="live-pulse-dot" title="Data diperbarui otomatis" aria-hidden="true"></span>
          </div>
          <div class="crypto-hero-val">—</div>
          <div class="crypto-hero-sub">Estimasi nilai pasar seluruh saham</div>
        </div>

        <div id="stock-total-pnl" class="crypto-hero-card">
          <div class="crypto-hero-head">
            <span>Unrealized PnL</span>
            <span class="stat-icon hijau"><i class="bi bi-graph-up-arrow" aria-hidden="true"></i></span>
          </div>
          <div class="crypto-hero-val">—</div>
          <div class="crypto-hero-sub" id="stock-pnl-percent">Selisih nilai pasar vs modal beli</div>
        </div>

        <div id="stock-total-cost" class="crypto-hero-card">
          <div class="crypto-hero-head">
            <span>Total Modal Beli</span>
            <span class="stat-icon emas"><i class="bi bi-cash-stack" aria-hidden="true"></i></span>
          </div>
          <div class="crypto-hero-val">—</div>
          <div class="crypto-hero-sub">Akumulasi modal beli (cost basis)</div>
        </div>

        <div class="crypto-hero-card">
          <div class="crypto-hero-head">
            <span>Saham &amp; Status</span>
            <span class="stat-icon biru"><i class="bi bi-stack" aria-hidden="true"></i></span>
          </div>
          <div class="crypto-hero-val">${assets.length} <small class="fs-6 fw-normal text-muted">Emiten</small></div>
          <div class="crypto-hero-sub" id="stock-prices-updated"><i class="bi bi-clock-history" aria-hidden="true"></i> Menghubungkan…</div>
        </div>
      </div>

      <!-- Baris 2: Compact Watchlist Tickers Bar (BBCA, BBRI, TLKM, ASII, GOTO + Dimiliki) -->
      <div class="crypto-tickers-bar" id="stock-tickers-bar">
        ${watchlist.map(s => `
          <div class="coin-ticker-item ${s.ticker === currentStockTicker ? 'active' : ''}" data-ticker="${s.ticker}" data-name="${esc(s.name)}" role="button" tabindex="0" aria-label="Tampilkan chart ${s.ticker}">
            <div class="coin-ticker-left">
              <span class="stock-badge">${s.ticker}</span>
              <div>
                <div class="coin-ticker-name">${esc(s.name)}</div>
                <div class="coin-ticker-pair">${s.ticker} · BEI</div>
              </div>
            </div>
            <div class="coin-ticker-right">
              <div class="coin-ticker-price" id="stock-ticker-price-${s.ticker}">—</div>
              <span class="coin-ticker-pill pill-up" id="stock-ticker-change-${s.ticker}">IDX</span>
            </div>
          </div>
        `).join('')}
      </div>

      <!-- Baris 3: TradingView Real-Time Chart Saham BEI -->
      <section class="tv-chart-wrapper">
        <div class="tv-chart-toolbar">
          <div class="d-flex align-items-center gap-2">
            <span class="badge-emas"><i class="bi bi-activity" aria-hidden="true"></i> TRADINGVIEW IDX</span>
            <strong id="tv-stock-active-title" class="small text-dark">${activeStock.ticker} - ${esc(activeStock.name)} (IDX:${activeStock.ticker})</strong>
          </div>
          <div class="d-flex align-items-center gap-2 flex-wrap">
            <div class="tv-symbol-selector" role="group" aria-label="Pilih Saham Chart">
              ${watchlist.slice(0, 6).map(s => `
                <button type="button" class="tv-symbol-btn ${s.ticker === currentStockTicker ? 'active' : ''}" data-ticker="${s.ticker}" data-name="${esc(s.name)}">
                  ${s.ticker}
                </button>
              `).join('')}
            </div>
            <div class="btn-group btn-group-sm" role="group" aria-label="Pilih Interval Waktu">
              <button type="button" class="btn btn-outline-secondary btn-sm tv-stock-interval-btn ${currentStockInterval === '60' ? 'active' : ''}" data-interval="60">1H</button>
              <button type="button" class="btn btn-outline-secondary btn-sm tv-stock-interval-btn ${currentStockInterval === 'D' ? 'active' : ''}" data-interval="D">1D</button>
              <button type="button" class="btn btn-outline-secondary btn-sm tv-stock-interval-btn ${currentStockInterval === 'W' ? 'active' : ''}" data-interval="W">1W</button>
              <button type="button" class="btn btn-outline-secondary btn-sm tv-stock-interval-btn ${currentStockInterval === 'M' ? 'active' : ''}" data-interval="M">1M</button>
            </div>
            <button class="btn btn-sm btn-outline-secondary" id="refresh-stock-prices" title="Perbarui harga pasar Yahoo Finance" aria-label="Perbarui harga"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i></button>
          </div>
        </div>
        <div id="tv-stock-chart-container" class="tv-chart-frame-box">
          <div class="d-flex align-items-center justify-content-center h-100 text-muted">
            <span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span> Memuat TradingView Chart IDX…
          </div>
        </div>
      </section>

      <!-- Baris 4: Analisis PnL & Form Aksi Cepat Saham -->
      <div class="grid-main-side mb-4">
        <!-- Grafik Analisis PnL Saham -->
        <section class="panel">
          <div class="panel-head">
            <div>
              <h3 class="panel-title">Analisis Nilai Pasar vs Modal Beli</h3>
              <div class="panel-subtitle">Perbandingan modal beli awal dengan estimasi pasar saat ini per emiten</div>
            </div>
            <span class="badge-emas"><i class="bi bi-bar-chart-line" aria-hidden="true"></i> Saham BEI</span>
          </div>
          <div class="chart-frame-mobile" style="height: 250px; position: relative;">
            <canvas id="stock-pnl-chart" aria-label="Grafik Analisis Modal vs Nilai Pasar Saham" role="img"></canvas>
          </div>
          <div class="legend-row mt-3">
            <span><i class="legend-dot" style="background:#14243b"></i>Modal Beli (Cost Basis)</span>
            <span><i class="legend-dot" style="background:#059669"></i>Estimasi Nilai Pasar</span>
          </div>
        </section>

        <!-- Form Aksi Cepat: Catat Transaksi Saham Manual -->
        <section class="panel" id="panel-stock-actions">
          <div class="panel-head">
            <div>
              <h3 class="panel-title">Catat Transaksi Saham</h3>
              <div class="panel-subtitle">Input manual transaksi beli atau jual saham ID</div>
            </div>
          </div>

          <form data-form="stock-trade">
            <div class="form-grid">
              <div class="form-field">
                <label class="form-label" for="stock-trade-symbol">Pilih Emiten Saham</label>
                <select class="form-select" id="stock-trade-symbol" name="symbol" required>
                  ${watchlist.map(s => `<option value="${s.ticker}">${s.ticker} - ${esc(s.name)}</option>`).join('')}
                  <option value="CUSTOM">+ Ticker Lainnya...</option>
                </select>
              </div>

              <div class="form-field" id="stock-custom-wrap" style="display: none;">
                <label class="form-label" for="stock-custom-symbol">Ticker BEI (4-5 Huruf)</label>
                <input class="form-control text-uppercase" id="stock-custom-symbol" name="custom_symbol" maxlength="6" placeholder="Contoh: UNTR">
              </div>

              <div class="form-field">
                <label class="form-label" for="stock-trade-side">Jenis Transaksi</label>
                <select class="form-select" id="stock-trade-side" name="side" required>
                  <option value="buy">Beli (Entry / Akumulasi)</option>
                  <option value="sell">Jual (Exit / Take Profit)</option>
                </select>
              </div>

              <div class="form-field">
                <label class="form-label" for="stock-trade-lots">Jumlah Lot (1 lot = 100 lbr)</label>
                <input class="form-control" id="stock-trade-lots" name="lots" type="number" min="1" step="1" required placeholder="Contoh: 10">
              </div>

              <div class="form-field">
                <label class="form-label" for="stock-trade-price">Harga per Lembar (IDR)</label>
                <input class="form-control" id="stock-trade-price" name="price_idr" type="number" min="1" step="1" required placeholder="Contoh: 10200">
              </div>

              <div class="form-field">
                <label class="form-label" for="stock-trade-fee">Biaya Broker / Fee (IDR)</label>
                <input class="form-control" id="stock-trade-fee" name="fee_idr" type="number" min="0" step="any" value="0" placeholder="0">
              </div>

              <div class="form-field">
                <label class="form-label" id="stock-trade-account-label" for="stock-trade-account">Rekening Sumber Dana (Beli)</label>
                <select class="form-select" id="stock-trade-account" name="account_id" required>
                  <option value="">-- Pilih Rekening / Kas --</option>
                  ${accounts.map(a => `<option value="${a.id}">${esc(a.name)} (Saldo: ${idr(a.balance)})</option>`).join('')}
                </select>
              </div>

              <div class="form-field">
                <label class="form-label" for="stock-trade-date">Tanggal Transaksi</label>
                <input class="form-control" id="stock-trade-date" name="trade_date" type="date" value="${new Date().toISOString().slice(0, 10)}" required>
              </div>

              <div class="form-field full">
                <label class="form-label" for="stock-trade-note">Catatan Transaksi</label>
                <input class="form-control" id="stock-trade-note" name="note" maxlength="160" placeholder="Contoh: Swing break resistance / Dividen reinvest">
              </div>
            </div>

            <!-- Ringkasan Kalkulasi Real-time -->
            <div class="p-3 bg-light rounded mt-3 border">
              <div class="d-flex justify-content-between small text-muted">
                <span>Kuantitas Lembar:</span>
                <strong class="text-dark" id="stock-calc-shares">0 lembar</strong>
              </div>
              <div class="d-flex justify-content-between small text-muted mt-1">
                <span id="stock-calc-label">Total Transaksi Beli (Kas Berkurang):</span>
                <strong class="text-success fs-6" id="stock-calc-total">Rp 0</strong>
              </div>
            </div>

            <div class="form-actions mt-3">
              <button class="btn-primary-soft w-100" type="submit" id="btn-submit-stock-trade">
                <i class="bi bi-check2-circle" aria-hidden="true"></i> Simpan Transaksi Saham
              </button>
            </div>
          </form>
        </section>
      </div>

      <!-- Baris 5: Tabel Portofolio Saham BEI -->
      <section class="content-card mb-4">
        <div class="content-card-head">
          <div>
            <h3>Portofolio Saham BEI Saya</h3>
            <p>Rincian kuantitas lot/lembar, harga beli rata-rata, harga pasar terkini, nilai pasar, dan profit/loss berjalan.</p>
          </div>
        </div>
        <div id="stock-holdings">
          ${assets.length ? `
            <div class="table-wrap kf-table-desktop"><table class="table">
              <thead>
                <tr>
                  <th>Emiten Saham</th>
                  <th>Kuantitas</th>
                  <th>Modal Rata-Rata</th>
                  <th>Harga Terkini</th>
                  <th>Nilai Pasar</th>
                  <th>Unrealized PnL</th>
                </tr>
              </thead>
              <tbody>
                ${assets.map(a => {
      const lots = Math.floor(n(a.quantity) / 100);
      return `
                    <tr data-stock-asset="${a.id}" data-ticker="${esc(a.symbol)}">
                      <td>
                        <div class="primary-cell d-flex align-items-center gap-2">
                          <span class="stock-badge">${esc((a.symbol || '').slice(0, 4))}</span>
                          <div>
                            <strong>${esc(a.name || a.symbol)}</strong>
                            <div class="secondary-cell">${esc(a.symbol)} · BEI</div>
                          </div>
                        </div>
                      </td>
                      <td><strong>${lots.toLocaleString('id-ID')} lot</strong> <span class="secondary-cell">(${n(a.quantity).toLocaleString('id-ID')} lembar)</span></td>
                      <td>${idr(a.average_buy_price)}</td>
                      <td class="stock-live-price">—</td>
                      <td class="stock-market-value fw-bold">—</td>
                      <td class="stock-live-pnl">—</td>
                    </tr>`;
    }).join('')}
              </tbody>
            </table></div>
            <div class="kf-card-list">
              ${assets.map(a => {
      const lots = Math.floor(n(a.quantity) / 100);
      return `<article class="kf-invest-card" data-stock-asset="${a.id}">
                  <div class="kf-invest-head">
                    <span class="stock-badge">${esc((a.symbol || '').slice(0, 4))}</span>
                    <div class="kf-invest-title">
                      <strong>${esc(a.name || a.symbol)}</strong>
                      <span>${esc(a.symbol)} · BEI</span>
                    </div>
                  </div>
                  <div class="kf-invest-grid">
                    <span><small>Kuantitas</small><strong>${lots.toLocaleString('id-ID')} lot</strong></span>
                    <span><small>Lembar</small><strong>${n(a.quantity).toLocaleString('id-ID')}</strong></span>
                    <span><small>Modal Rata-Rata</small><strong>${idr(a.average_buy_price)}</strong></span>
                    <span><small>Harga Terkini</small><strong class="stock-live-price">—</strong></span>
                    <span><small>Nilai Pasar</small><strong class="stock-market-value">—</strong></span>
                  </div>
                  <div class="kf-invest-pnl"><small>Unrealized PnL</small><span class="stock-live-pnl">—</span></div>
                </article>`;
    }).join('')}
            </div>` : empty('Belum ada kepemilikan saham BEI', 'Catat pembelian saham pertamamu melalui form di atas untuk memulai pemantauan.')}
        </div>
      </section>

      <!-- Baris 6: Tabel Riwayat Data Histori Entry Saham -->
      <section class="content-card">
        <div class="content-card-head">
          <div>
            <h3>Data Histori Entry &amp; Transaksi Saham</h3>
            <p>Riwayat harga entry beli atau jual saham, jumlah lot/lembar, dan total mutasi dana rekening.</p>
          </div>
          <div class="d-flex gap-2">
            <span class="badge-trade-buy"><i class="bi bi-arrow-down-left" aria-hidden="true"></i> Total Beli: ${idr(totalEntryBuyIdr)}</span>
            <span class="badge-trade-sell"><i class="bi bi-arrow-up-right" aria-hidden="true"></i> Total Jual: ${idr(totalEntrySellIdr)}</span>
          </div>
        </div>
        <div id="stock-trades-history">
          ${trades.length ? `
            <div class="table-wrap kf-table-desktop"><table class="table">
              <thead>
                <tr>
                  <th>Waktu Entry</th>
                  <th>Emiten</th>
                  <th>Jenis</th>
                  <th>Jumlah Lot</th>
                  <th>Jumlah Lembar</th>
                  <th>Harga / Lembar</th>
                  <th>Total Transaksi</th>
                  <th>Fee</th>
                  <th>Catatan</th>
                </tr>
              </thead>
              <tbody>
                ${trades.map(t => {
      const isBuy = t.side === 'buy';
      const lots = Math.floor(n(t.quantity) / 100);
      const totalTrade = (n(t.quantity) * n(t.price)) + (isBuy ? n(t.fee) : -n(t.fee));
      return `<tr>
                    <td>${date(t.traded_at)}</td>
                    <td>
                      <div class="d-flex align-items-center gap-2">
                        <span class="stock-badge" style="width:26px;height:26px;font-size:9.5px;">${esc((t.symbol || '').slice(0, 4))}</span>
                        <div>
                          <div class="primary-cell">${esc(t.name || t.symbol)}</div>
                          <div class="secondary-cell">${esc(t.symbol)}</div>
                        </div>
                      </div>
                    </td>
                    <td><span class="${isBuy ? 'badge-trade-buy' : 'badge-trade-sell'}">${isBuy ? 'BELI' : 'JUAL'}</span></td>
                    <td class="fw-semibold">${lots.toLocaleString('id-ID')} lot</td>
                    <td>${n(t.quantity).toLocaleString('id-ID')}</td>
                    <td class="fw-bold">${idr(t.price)}</td>
                    <td class="fw-bold">${idr(totalTrade)}</td>
                    <td>${n(t.fee) > 0 ? idr(t.fee) : '—'}</td>
                    <td><small class="text-muted">${esc(t.note || '—')}</small></td>
                  </tr>`;
    }).join('')}
              </tbody>
            </table></div>
            <div class="kf-card-list">
              ${trades.map(t => {
      const isBuy = t.side === 'buy';
      const lots = Math.floor(n(t.quantity) / 100);
      const totalTrade = (n(t.quantity) * n(t.price)) + (isBuy ? n(t.fee) : -n(t.fee));
      return `<article class="kf-invest-card">
                  <div class="kf-invest-head">
                    <span class="stock-badge">${esc((t.symbol || '').slice(0, 4))}</span>
                    <div class="kf-invest-title">
                      <strong>${esc(t.name || t.symbol)}</strong>
                      <span>${date(t.traded_at)} · ${esc(t.symbol)}</span>
                    </div>
                    <span class="${isBuy ? 'badge-trade-buy' : 'badge-trade-sell'}">${isBuy ? 'BELI' : 'JUAL'}</span>
                  </div>
                  <div class="kf-invest-grid">
                    <span><small>Jumlah Lot</small><strong>${lots.toLocaleString('id-ID')} lot</strong></span>
                    <span><small>Jumlah Lembar</small><strong>${n(t.quantity).toLocaleString('id-ID')}</strong></span>
                    <span><small>Harga / Lembar</small><strong>${idr(t.price)}</strong></span>
                    <span><small>Total Transaksi</small><strong>${idr(totalTrade)}</strong></span>
                    <span><small>Fee</small><strong>${n(t.fee) > 0 ? idr(t.fee) : '—'}</strong></span>
                  </div>
                  <div class="kf-invest-note">${esc(t.note || '—')}</div>
                </article>`;
    }).join('')}
            </div>` : empty('Belum ada riwayat transaksi saham', 'Catat transaksi beli atau jual saham pertamamu pada panel di atas.')}
        </div>
      </section>`;

    // Event listeners
    $('#refresh-stock-prices')?.addEventListener('click', () => loadStockPrices(true));
    $('#btn-quick-stock-trade')?.addEventListener('click', () => {
      $('#panel-stock-actions')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
      $('#stock-trade-lots')?.focus();
    });

    // Event listener kalkulasi interaktif transaksi saham
    const stockSideEl = $('#stock-trade-side');
    const stockAccountLabel = $('#stock-trade-account-label');
    const stockSymbolEl = $('#stock-trade-symbol');
    const stockCustomWrap = $('#stock-custom-wrap');
    const stockCustomSymbolEl = $('#stock-custom-symbol');
    const stockLotsEl = $('#stock-trade-lots');
    const stockPriceEl = $('#stock-trade-price');
    const stockFeeEl = $('#stock-trade-fee');
    const stockCalcShares = $('#stock-calc-shares');
    const stockCalcTotal = $('#stock-calc-total');
    const stockCalcLabel = $('#stock-calc-label');

    function updateStockCalc() {
      const side = stockSideEl?.value || 'buy';
      if (stockAccountLabel) {
        stockAccountLabel.textContent = side === 'buy'
          ? 'Rekening Sumber Dana (Beli: saldo berkurang)'
          : 'Rekening Penerimaan Dana (Jual: saldo bertambah)';
      }
      if (stockCalcLabel) {
        stockCalcLabel.textContent = side === 'buy'
          ? 'Total Transaksi Beli (Kas Berkurang):'
          : 'Total Transaksi Jual (Kas Bertambah):';
      }

      const lots = n(stockLotsEl?.value);
      const shares = lots * 100;
      const price = n(stockPriceEl?.value);
      const fee = n(stockFeeEl?.value);

      if (stockCalcShares) stockCalcShares.textContent = `${shares.toLocaleString('id-ID')} lembar`;

      if (shares > 0 && price > 0) {
        const total = (shares * price) + (side === 'buy' ? fee : -fee);
        if (stockCalcTotal) stockCalcTotal.textContent = idr(Math.max(0, total));
      } else {
        if (stockCalcTotal) stockCalcTotal.textContent = 'Rp 0';
      }
    }

    stockSideEl?.addEventListener('change', updateStockCalc);
    stockLotsEl?.addEventListener('input', updateStockCalc);
    stockPriceEl?.addEventListener('input', updateStockCalc);
    stockFeeEl?.addEventListener('input', updateStockCalc);

    function fillStockLivePrice(ticker) {
      if (!ticker || ticker === 'CUSTOM') return;
      const q = state.stockQuotes?.[ticker];
      if (q && q.price && stockPriceEl && (!stockPriceEl.value || stockPriceEl.dataset.autofilled === 'true')) {
        stockPriceEl.value = Math.round(q.price);
        stockPriceEl.dataset.autofilled = 'true';
        updateStockCalc();
      }
    }

    stockSymbolEl?.addEventListener('change', () => {
      const val = stockSymbolEl.value;
      if (val === 'CUSTOM') {
        stockCustomWrap.style.display = 'block';
        stockCustomSymbolEl?.focus();
      } else {
        stockCustomWrap.style.display = 'none';
        fillStockLivePrice(val);
        const wItem = watchlist.find(x => x.ticker === val);
        if (wItem) changeStockTradingViewSymbol(wItem.ticker, wItem.name);
      }
    });

    stockCustomSymbolEl?.addEventListener('input', () => {
      const sym = (stockCustomSymbolEl.value || '').toUpperCase().trim();
      if (sym.length >= 4) {
        fillStockLivePrice(sym);
        changeStockTradingViewSymbol(sym, sym);
      }
    });

    stockPriceEl?.addEventListener('input', () => {
      stockPriceEl.dataset.autofilled = 'false';
    });

    if (stockSymbolEl && stockSymbolEl.value !== 'CUSTOM') {
      fillStockLivePrice(stockSymbolEl.value);
    }

    // Event listeners tombol selector simbol TradingView
    $$('.tv-symbol-btn', $('#tv-stock-chart-container')?.closest('.tv-chart-wrapper')).forEach(btn => {
      btn.addEventListener('click', () => {
        const ticker = btn.dataset.ticker;
        const name = btn.dataset.name;
        changeStockTradingViewSymbol(ticker, name);
      });
    });

    // Event listeners ticker items watchlist
    $$('.coin-ticker-item', $('#stock-tickers-bar')).forEach(item => {
      item.addEventListener('click', () => {
        const ticker = item.dataset.ticker;
        const name = item.dataset.name;
        changeStockTradingViewSymbol(ticker, name);
      });
      item.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          const ticker = item.dataset.ticker;
          const name = item.dataset.name;
          changeStockTradingViewSymbol(ticker, name);
        }
      });
    });

    // Event listeners interval chart
    $$('.tv-stock-interval-btn').forEach(btn => {
      btn.addEventListener('click', () => {
        const intv = btn.dataset.interval;
        changeStockTradingViewInterval(intv);
      });
    });

    // Inisialisasi TradingView chart, grafik analisis PnL, dan kurs harga
    initStockTradingViewChart(currentStockTicker, currentStockInterval);
    drawStockPnlChart();
    loadStockPrices();
  }

  // Ganti simbol TradingView IDX secara real-time
  function changeStockTradingViewSymbol(ticker, name) {
    if (!ticker) return;
    currentStockTicker = ticker.toUpperCase();

    $$('.tv-symbol-btn', $('#tv-stock-chart-container')?.closest('.tv-chart-wrapper')).forEach(b => b.classList.toggle('active', b.dataset.ticker === currentStockTicker));
    $$('.coin-ticker-item', $('#stock-tickers-bar')).forEach(b => b.classList.toggle('active', b.dataset.ticker === currentStockTicker));

    const titleEl = $('#tv-stock-active-title');
    if (titleEl) {
      titleEl.textContent = `${currentStockTicker} - ${name || currentStockTicker} (IDX:${currentStockTicker})`;
    }

    initStockTradingViewChart(currentStockTicker, currentStockInterval);

    // Sinkronkan pilihan ticker di form entry jika ada
    const symSelect = $('#stock-trade-symbol');
    if (symSelect) {
      const hasOption = [...symSelect.options].some(o => o.value === currentStockTicker);
      if (hasOption) {
        symSelect.value = currentStockTicker;
        $('#stock-custom-wrap')?.style.setProperty('display', 'none');
      } else {
        symSelect.value = 'CUSTOM';
        const customInput = $('#stock-custom-symbol');
        if (customInput) customInput.value = currentStockTicker;
        $('#stock-custom-wrap')?.style.setProperty('display', 'block');
      }
      const q = state.stockQuotes?.[currentStockTicker];
      const priceEl = $('#stock-trade-price');
      if (q && q.price && priceEl && (!priceEl.value || priceEl.dataset.autofilled === 'true')) {
        priceEl.value = Math.round(q.price);
        priceEl.dataset.autofilled = 'true';
      }
    }
  }

  // Ganti interval waktu TradingView chart saham
  function changeStockTradingViewInterval(interval) {
    currentStockInterval = interval;
    $$('.tv-stock-interval-btn').forEach(b => b.classList.toggle('active', b.dataset.interval === interval));
    initStockTradingViewChart(currentStockTicker, currentStockInterval);
  }

  // Inisialisasi widget TradingView Saham IDX
  function initStockTradingViewChart(ticker, interval) {
    const container = $('#tv-stock-chart-container');
    if (!container) return;

    const tvSymbol = ticker.startsWith('IDX:') ? ticker : `IDX:${ticker}`;
    container.innerHTML = '<div id="tv-stock-inner-widget" style="width:100%;height:100%;"></div>';

    if (window.TradingView && window.TradingView.widget) {
      try {
        new window.TradingView.widget({
          autosize: true,
          symbol: tvSymbol,
          interval: interval,
          timezone: 'Asia/Jakarta',
          theme: 'light',
          style: '1',
          locale: 'id',
          toolbar_bg: '#ffffff',
          enable_publishing: false,
          hide_side_toolbar: false,
          allow_symbol_change: true,
          save_image: false,
          container_id: 'tv-stock-inner-widget'
        });
        return;
      } catch (err) {
        console.warn('TradingView stock constructor retry', err);
      }
    }

    const safeSymbol = encodeURIComponent(tvSymbol);
    const safeInterval = encodeURIComponent(interval);
    container.innerHTML = `
      <iframe src="https://s.tradingview.com/widgetembed/?frameElementId=tv-stock-iframe&symbol=${safeSymbol}&interval=${safeInterval}&symboledit=1&saveimage=0&toolbarbg=f1f3f6&studies=%5B%5D&theme=light&style=1&timezone=Asia%2FJakarta&studies_overrides=%7B%7D&overrides=%7B%7D&enabled_features=%5B%5D&disabled_features=%5B%5D&locale=id&utm_source=localhost&utm_medium=widget&utm_campaign=chart&utm_term=${safeSymbol}"
        style="width:100%;height:100%;border:0;"
        title="TradingView Saham BEI Chart"
        loading="lazy"
        allowtransparency="true"
        scrolling="no">
      </iframe>`;
  }

  // Gambar grafik perbandingan modal beli vs estimasi pasar saham
  function drawStockPnlChart() {
    const canvas = document.getElementById('stock-pnl-chart');
    if (!canvas) return;
    if (stockChart) {
      stockChart.destroy();
      stockChart = null;
    }
    const assets = state.data.stock_assets || [];
    if (!assets.length) {
      const parent = canvas.parentElement;
      if (parent) {
        parent.innerHTML = '<div class="d-flex align-items-center justify-content-center h-100 text-muted"><small>Belum ada aset saham untuk dianalisis</small></div>';
      }
      return;
    }

    const labels = assets.map(a => a.symbol);
    const quotes = state.stockQuotes || {};
    const costData = assets.map(a => n(a.quantity) * n(a.average_buy_price));
    const marketData = assets.map(a => {
      const sym = (a.symbol || '').toUpperCase();
      const p = quotes[sym] ? n(quotes[sym].price) : n(a.average_buy_price);
      return n(a.quantity) * p;
    });

    const ctx = canvas.getContext('2d');
    stockChart = new Chart(ctx, {
      type: 'bar',
      data: {
        labels: labels,
        datasets: [
          {
            label: 'Modal Beli',
            data: costData,
            backgroundColor: '#14243b',
            borderRadius: 6,
            maxBarThickness: 28
          },
          {
            label: 'Nilai Pasar',
            data: marketData,
            backgroundColor: '#059669',
            borderRadius: 6,
            maxBarThickness: 28
          }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { display: false },
          tooltip: {
            callbacks: {
              label: c => `${c.dataset.label}: ${idr(c.parsed.y)}`
            }
          }
        },
        scales: {
          x: {
            grid: { display: false },
            border: { display: false },
            ticks: { color: '#64748b', font: { size: 11, weight: 'bold' } }
          },
          y: {
            grid: { color: '#e2e8f0' },
            border: { display: false },
            ticks: {
              color: '#64748b',
              font: { size: 10 },
              callback: v => 'Rp ' + new Intl.NumberFormat('id-ID', { notation: 'compact' }).format(v)
            }
          }
        }
      }
    });
  }

  // Muat harga kurs saham dari endpoint Yahoo Finance BEI
  async function loadStockPrices(force = false) {
    if (state.page !== 'saham' && !force) return;
    try {
      const watchlist = getStockWatchlist();
      const tickers = watchlist.map(w => w.ticker);
      const res = await api('market.stock.quotes', { data: { tickers } });
      state.stockQuotes = res.quotes || {};
      state.stockPricesAt = new Date();

      watchlist.forEach(s => {
        const q = state.stockQuotes[s.ticker];
        const priceEl = $(`#stock-ticker-price-${s.ticker}`);
        const changeEl = $(`#stock-ticker-change-${s.ticker}`);
        if (priceEl && q) {
          priceEl.textContent = idr(q.price);
        }
        if (changeEl && q) {
          const chg = n(q.change_percent);
          const isUp = chg >= 0;
          changeEl.textContent = `${isUp ? '+' : ''}${chg.toFixed(2)}%`;
          changeEl.className = `coin-ticker-pill ${isUp ? 'pill-up' : 'pill-down'}`;
        }
      });

      const updated = $('#stock-prices-updated');
      if (updated) {
        updated.innerHTML = `<i class="bi bi-check2-circle text-success" aria-hidden="true"></i> Yahoo Finance BEI (${new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })})`;
      }

      updateStockPortfolioValues();
    } catch (e) {
      const updated = $('#stock-prices-updated');
      if (updated) {
        updated.innerHTML = `<span class="text-danger"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> Gagal memuat harga saham</span>`;
      }
    }
  }

  // Kalkulasi estimasi nilai pasar portofolio saham dan Unrealized PnL secara reaktif
  function updateStockPortfolioValues() {
    let totalMarketVal = 0;
    let totalCostVal = 0;
    const assets = state.data.stock_assets || [];
    const quotes = state.stockQuotes || {};

    assets.forEach(a => {
      const sym = (a.symbol || '').toUpperCase();
      const q = quotes[sym];
      const price = q ? n(q.price) : n(a.average_buy_price);
      const qty = n(a.quantity);
      const avg = n(a.average_buy_price);
      const market = price * qty;
      const basis = avg * qty;
      const pnl = market - basis;
      const pnlPercent = basis > 0 ? ((pnl / basis) * 100) : 0;

      totalMarketVal += market;
      totalCostVal += basis;

      // Perbarui baris tabel desktop dan kartu mobile dengan data yang sama.
      $$(`[data-stock-asset="${a.id}"]`).forEach(row => {
        const livePrice = $('.stock-live-price', row);
        const marketValue = $('.stock-market-value', row);
        const livePnl = $('.stock-live-pnl', row);

        if (livePrice) livePrice.textContent = price ? idr(price) : '—';
        if (marketValue) marketValue.textContent = idr(market);
        if (livePnl) {
          const isProf = pnl >= 0;
          livePnl.innerHTML = `<span class="${isProf ? 'pnl-positive' : 'pnl-negative'}">${isProf ? '+' : ''}${idr(pnl)} <small>(${isProf ? '+' : ''}${pnlPercent.toFixed(2)}%)</small></span>`;
        }
      });
    });

    const netPnl = totalMarketVal - totalCostVal;
    const netPnlPercent = totalCostVal > 0 ? ((netPnl / totalCostVal) * 100) : 0;
    const isTotalProf = netPnl >= 0;

    // Perbarui Hero Card 1 (Total Nilai Portofolio)
    const totalValEl = $('#stock-total-value .crypto-hero-val');
    if (totalValEl) totalValEl.textContent = idr(totalMarketVal);

    // Perbarui Hero Card 2 (Unrealized PnL)
    const pnlValEl = $('#stock-total-pnl .crypto-hero-val');
    const pnlSubEl = $('#stock-pnl-percent');
    if (pnlValEl) {
      pnlValEl.textContent = `${isTotalProf ? '+' : ''}${idr(netPnl)}`;
      pnlValEl.className = `crypto-hero-val ${isTotalProf ? 'pnl-positive' : 'pnl-negative'}`;
    }
    if (pnlSubEl) {
      pnlSubEl.innerHTML = `<span class="${isTotalProf ? 'badge-trade-buy' : 'badge-trade-sell'}">${isTotalProf ? '+' : ''}${netPnlPercent.toFixed(2)}% Return</span> vs Modal Beli`;
    }

    // Perbarui Hero Card 3 (Total Modal Beli)
    const costValEl = $('#stock-total-cost .crypto-hero-val');
    if (costValEl) costValEl.textContent = idr(totalCostVal);

    // Update grafik Chart.js secara in-place jika chart ada
    if (stockChart && assets.length) {
      const costData = [];
      const marketData = [];
      assets.forEach(a => {
        const sym = (a.symbol || '').toUpperCase();
        const q = quotes[sym];
        const price = q ? n(q.price) : n(a.average_buy_price);
        const qty = n(a.quantity);
        const avg = n(a.average_buy_price);
        costData.push(avg * qty);
        marketData.push(price * qty);
      });
      stockChart.data.datasets[0].data = costData;
      stockChart.data.datasets[1].data = marketData;
      stockChart.update('none');
    }
  }

  // Render daftar laporan kejanggalan masuk dari pemantau serta form upload bukti
  async function renderUserReports() {
    try {
      const result = await api('reports.mine');
      state.userReports = result.reports;
    } catch (e) { state.userReports = []; }
    const rows = state.userReports || [];

    root.innerHTML = `${pageIntro('AKSES PEMANTAU', 'Laporan Pemantau', 'Tinjau catatan kejanggalan dari pemantau akun dan unggah struk/bukti pendukung.')}
      <div class="callout mb-3"><strong>Alur Transparansi:</strong> Pemantau akun Anda dapat menandai transaksi tertentu. Anda dapat mengunggah foto struk/bukti transaksi untuk diaudit oleh Administrator.</div>
      <section class="content-card">
        <div class="content-card-head"><div><h3>Daftar Laporan Masuk</h3><p>${rows.length} laporan diajukan oleh pemantau.</p></div></div>
        ${rows.length ? rows.map(r => `
          <div class="list-item align-items-start border-bottom pb-3 mb-3">
            <span class="stat-icon emas"><i class="bi bi-flag"></i></span>
            <div class="list-item-copy">
              <strong>${esc(r.title)}</strong>
              <small>Pemantau: ${esc(r.reporter_name)} · ${date(r.created_at)}</small>
              <div class="mt-2 text-muted">${esc(r.description)}</div>
              <div class="mt-2">${pill(({ awaiting_evidence: 'Menunggu Bukti', under_review: 'Sedang Ditinjau Admin', resolved: 'Selesai / Terverifikasi', rejected: 'Ditolak' })[r.status] || r.status, r.status === 'awaiting_evidence' ? 'warning' : r.status === 'rejected' ? 'danger' : 'neutral')}</div>
              ${r.admin_note ? `<div class="callout mt-2">Catatan Admin: ${esc(r.admin_note)}</div>` : ''}
              <div class="secondary-cell mt-2">File bukti terlampir: ${r.evidence_count || 0}</div>
              ${r.status === 'awaiting_evidence' ? `
                <form class="mt-3 p-3 bg-light rounded" data-form="evidence" data-id="${r.id}">
                  <div class="form-grid">
                    <div class="form-field"><label class="form-label">Pilih Foto Struk / Dokumen Bukti</label><input class="form-control" type="file" name="evidence" accept="image/jpeg,image/png,image/webp,application/pdf" required></div>
                    <div class="form-field"><label class="form-label">Keterangan Bukti</label><input class="form-control" name="note" placeholder="Jelaskan bukti ini"></div>
                  </div>
                  <div class="form-actions mt-2"><button class="btn-primary-soft"><i class="bi bi-upload"></i> Unggah Bukti</button></div>
                </form>` : ''}
            </div>
          </div>
        `).join('') : empty('Tidak ada laporan kejanggalan', 'Semua transaksi Anda berjalan rapi tanpa catatan kejanggalan dari pemantau.', 'bi-shield-check')}
      </section>`;
  }

  // Render halaman pengaturan akun, profil, koneksi pemantau, dan ekspor data
  function renderSettings() {
    root.innerHTML = `${pageIntro('PREFERENSI AKUN', 'Pengaturan & Keamanan', 'Kelola relasi pemantauan, nama profil, dan ekspor salinan cadangan data.')}
      <div class="grid-equal">
        <section class="panel">
          <div class="panel-head">
            <div><h3 class="panel-title">Hubungkan Akun Pemantau</h3><div class="panel-subtitle">Masukkan kode 10-karakter dari ID Card pemantau</div></div>
            <span class="stat-icon emas"><i class="bi bi-person-check"></i></span>
          </div>
          <form data-form="connect-monitor">
            <label class="form-label">Kode Unik Pemantau</label>
            <input class="form-control mb-3" name="code" required maxlength="10" minlength="10" placeholder="10 karakter kode unik">
            <button class="btn-primary-soft"><i class="bi bi-link-45deg"></i> Hubungkan Akun</button>
          </form>
          <div class="muted-note mt-3">Pemantau yang terhubung hanya dapat melihat data secara read-only.</div>
        </section>
        <section class="panel">
          <div class="panel-head"><div><h3 class="panel-title">Daftar Pemantau Terhubung</h3><div class="panel-subtitle">Izin aktif melihat dashboard Anda</div></div></div>
          ${(state.data.monitor_links || []).length ? (state.data.monitor_links || []).map(l => `
            <div class="list-item">
              <span class="stat-icon hijau"><i class="bi bi-person-badge"></i></span>
              <div class="list-item-copy">
                <strong>${esc(l.monitor_name)}</strong>
                <small>${esc(l.monitor_email)} · terhubung ${date(l.linked_at)}</small>
              </div>
              <button class="action-icon" data-action="unlink-monitor" data-id="${l.id}" title="Cabut Akses Pemantau"><i class="bi bi-x-lg text-danger"></i></button>
            </div>
          `).join('') : empty('Belum ada pemantau terhubung', 'Masukkan kode pemantau untuk menghubungkan akun pendamping.')}
        </section>
      </div>
      <div class="grid-equal mt-3">
        <section class="panel">
          <div class="panel-head"><div><h3 class="panel-title">Profil Pengguna</h3><div class="panel-subtitle">Nama yang ditampilkan pada antarmuka</div></div></div>
          <form data-form="profile">
            <div class="form-field mb-3"><label class="form-label">Nama Lengkap</label><input class="form-control" name="name" value="${esc(state.user.name)}" minlength="2" maxlength="120" required></div>
            <div class="settings-row mb-2"><div><strong>${esc(state.user.email)}</strong><small>Email akun</small></div>${pill('Role: ' + state.user.role)}</div>
            <div class="form-actions"><button class="btn-primary-soft">Simpan Perubahan</button></div>
          </form>
        </section>
        <section class="content-card">
          <div class="content-card-head"><div><h3>Cadangkan Data Finansial</h3><p>Unduh salinan data pribadi Anda kapan saja.</p></div></div>
          <div class="settings-row mb-3">
            <div><strong>Ekspor Mutasi Transaksi (CSV)</strong><small>Format spreadsheet untuk Excel atau Google Sheets.</small></div>
            <button class="btn-outline-soft" data-action="export-csv"><i class="bi bi-filetype-csv"></i> Unduh CSV</button>
          </div>
          <div class="settings-row">
            <div><strong>Backup Lengkap (JSON)</strong><small>Cadangan komprehensif seluruh akun, anggaran, dan tabungan.</small></div>
            <button class="btn-outline-soft" data-action="export-json"><i class="bi bi-filetype-json"></i> Unduh JSON</button>
          </div>
        </section>
      </div>`;
  }

  // Ekspos fungsi modul ke namespace global window
  window.CashFlashUser = {
    renderUserDashboard, drawCashflow, renderTransactions, renderAccounts,
    renderBudgets, renderSavings, renderDebts, renderAI, startRecording,
    stopRecording, parseAI, showAIPreview, openDraft, renderCrypto,
    loadCryptoPrices, updatePortfolioValues, renderSaham, loadStockPrices,
    updateStockPortfolioValues, changeStockTradingViewSymbol, drawStockPnlChart,
    renderUserReports, renderSettings
  };
})();
