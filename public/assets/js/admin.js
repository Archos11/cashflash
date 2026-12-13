/**
 * Modul Administrator (Admin Control Center).
 * Fungsi: Menangani audit validasi laporan kejanggalan, penangguhan akun 1 hari, pemutusan relasi bermasalah, dan log forensik aktivitas.
 * Terhubung dengan: public/app.php (halaman induk), inti.js (state & helper UI), app.js (dispatcher event).
 */

(() => {
  'use strict';

  const state = window.CashFlashState;
  const {
    $, $$, esc, date, toast, api, empty, pageIntro, stat, pill
  } = window.CashFlashInti;

  const root = document.getElementById('app-content');

  // Render dashboard ringkasan statistik dan menu audit operasional
  function renderAdminDashboard() {
    const c = state.admin?.counts || {};
    root.innerHTML = `${pageIntro('SYSTEM OPERATIONAL DESK', 'Administrasi & Keamanan Sistem', 'Ringkasan operasional CashFlash. Gunakan panel ini untuk audit kepatuhan dan validasi laporan.')}
      <div class="stat-grid">
        ${stat('Total Pengguna', c.users ?? 0, 'people', 'User & Pemantau terdaftar', 'biru')}
        ${stat('Total Transaksi', c.transactions ?? 0, 'arrow-left-right', 'Mutasi keuangan tercatat', 'hijau')}
        ${stat('Relasi Pemantauan', c.monitor_links ?? 0, 'diagram-3', 'Koneksi akun aktif & pending', 'emas')}
        ${stat('Laporan Antrean', c.reports ?? 0, 'flag', 'Memerlukan audit validasi', 'rose')}
      </div>
      <div class="grid-main-side">
        <section class="panel">
          <div class="panel-head"><div><h3 class="panel-title">Ruang Kendali & Menu Audit</h3><div class="panel-subtitle">Pilih modul operasional yang ingin ditinjau</div></div></div>
          <div class="item-list">
            ${[
              ['users', 'people', 'Manajemen Pengguna', 'Pantau status akses, tanggal daftar, dan akun suspended'],
              ['links', 'diagram-3', 'Relasi Pemantauan', 'Audit kode undangan dan koneksi antar akun'],
              ['reports', 'clipboard2-check', 'Audit & Validasi Laporan', 'Periksa bukti struk dari pemilik dan validasi kejanggalan'],
              ['logs', 'journal-text', 'Log Aktivitas Sistem', 'Telusuri jejak forensik seluruh tindakan pengguna']
            ].map(([p, i, t, s]) => `
              <button class="list-item w-100 text-start border-0 bg-white" data-page="${p}">
                <span class="stat-icon emas"><i class="bi bi-${i}"></i></span>
                <span class="list-item-copy"><strong>${t}</strong><small>${s}</small></span>
                <i class="bi bi-chevron-right text-muted"></i>
              </button>
            `).join('')}
          </div>
        </section>
        <section class="panel">
          <div class="panel-head">
            <div><h3 class="panel-title">Integritas & Privasi Admin</h3><div class="panel-subtitle">Standar kepatuhan data</div></div>
            <span class="stat-icon emas"><i class="bi bi-shield-lock"></i></span>
          </div>
          <div class="callout mb-3">
            <strong>Prinsip Netralitas:</strong> Administrator tidak memiliki akses untuk mengubah saldo maupun memanipulasi mutasi keuangan pribadi pengguna. Peran admin terbatas pada penengah audit laporan dan penertiban sistem.
          </div>
          <div class="item-list">
            <div class="list-item">
              <span class="stat-icon rose"><i class="bi bi-clock-history"></i></span>
              <div class="list-item-copy"><strong>Sanksi Suspend 1 Hari</strong><small>Hanya dapat dijatuhkan jika pemilik mengabaikan permintaan bukti pada laporan aktif.</small></div>
            </div>
            <div class="list-item">
              <span class="stat-icon hijau"><i class="bi bi-journal-check"></i></span>
              <div class="list-item-copy"><strong>Audit Trail Permanen</strong><small>Setiap keputusan admin terekam di tabel activity log sistem.</small></div>
            </div>
          </div>
        </section>
      </div>`;
  }

  // Muat data tabel pengguna, relasi, laporan, dan log dari endpoint admin
  async function loadAdmin() {
    const r = await api('admin.data');
    state.adminData = r;
    return r;
  }

  // Render daftar seluruh pengguna terdaftar dan status akun
  async function renderAdminUsers() {
    try { await loadAdmin(); } catch (e) { return toast(e.message, 'error'); }
    const rows = state.adminData.users || [];

    root.innerHTML = `${pageIntro('MANAJEMEN PENGGUNA', 'Daftar Akun Pengguna', 'Tinjau role, status aktif, login terakhir, dan penangguhan pengguna.')}
      <section class="content-card">
        <div class="content-card-head">
          <div><h3>Akun Terdaftar</h3><p>${rows.length} akun terdaftar di sistem (di luar akun admin).</p></div>
          <input class="form-control" id="admin-user-search" placeholder="Cari nama atau email…" style="max-width:240px">
        </div>
        <div class="table-wrap"><table class="table">
          <thead><tr><th>Nama / Email</th><th>Role</th><th>Status Akses</th><th>Login Terakhir</th><th>Aksi</th></tr></thead>
          <tbody id="admin-user-rows">
            ${rows.map(u => `
              <tr data-search="${esc((u.name + ' ' + u.email).toLowerCase())}">
                <td><div class="primary-cell">${esc(u.name)}</div><div class="secondary-cell">${esc(u.email)} · Terdaftar ${date(u.created_at)}</div></td>
                <td><span class="role-chip">${esc(u.role)}</span></td>
                <td>${u.status === 'suspended' ? pill('Ditangguhkan', 'danger') : pill('Aktif', 'positive')}</td>
                <td>${u.last_login_at ? new Date(u.last_login_at).toLocaleString('id-ID') : 'Belum pernah'}</td>
                <td>${u.status === 'active' ? `<span class="muted-note">Suspend lewat audit laporan</span>` : `<span class="text-danger small fw-bold">${u.locked_until ? 'Sampai ' + new Date(u.locked_until).toLocaleString('id-ID') : 'Ditangguhkan'}</span>`}</td>
              </tr>
            `).join('')}
          </tbody>
        </table></div>
      </section>`;

    $('#admin-user-search')?.addEventListener('input', e => {
      $$('#admin-user-rows tr').forEach(row => row.hidden = !row.dataset.search.includes(e.target.value.toLowerCase()));
    });
  }

  // Render daftar relasi pemantauan dan opsi pencabutan akses
  async function renderAdminLinks() {
    try { await loadAdmin(); } catch (e) { return toast(e.message, 'error'); }
    const rows = state.adminData.links || [];

    root.innerHTML = `${pageIntro('AUDIT KONEKSI', 'Relasi Akun & Pemantau', 'Pantau kode penghubung, waktu koneksi, dan cabut izin relasi yang bermasalah.')}
      <section class="content-card">
        <div class="content-card-head">
          <div><h3>Daftar Relasi Pemantauan</h3><p>Tinjau kode 10-karakter unik dan status aktif relasi.</p></div>
        </div>
        ${rows.length ? `
          <div class="table-wrap"><table class="table">
            <thead><tr><th>Pemantau</th><th>Pemilik Akun</th><th>Kode Undangan</th><th>Status</th><th>Dibuat</th><th>Aksi</th></tr></thead>
            <tbody>
              ${rows.map(l => `
                <tr>
                  <td class="primary-cell">${esc(l.monitor_name)}</td>
                  <td>${esc(l.owner_name || 'Menunggu Digunakan')}</td>
                  <td><code class="fw-bold">${esc(l.link_code)}</code></td>
                  <td>${pill(l.status === 'active' ? 'Aktif Terhubung' : l.status === 'revoked' ? 'Dicabut' : 'Menunggu', l.status === 'active' ? 'positive' : l.status === 'revoked' ? 'danger' : 'warning')}</td>
                  <td>${date(l.created_at)}</td>
                  <td>${l.status === 'revoked' ? '<span class="muted-note">—</span>' : `<button class="btn-danger-soft btn-sm" data-action="admin-revoke-link" data-id="${l.id}">Cabut Akses</button>`}</td>
                </tr>
              `).join('')}
            </tbody>
          </table></div>` : empty('Belum ada data relasi', 'Belum ada relasi pemantauan yang dibuat.')}
      </section>`;
  }

  // Render meja audit laporan kejanggalan, verifikasi berkas bukti, dan suspensi 1 hari
  async function renderAdminReports() {
    try { await loadAdmin(); } catch (e) { return toast(e.message, 'error'); }
    const rows = state.adminData.reports || [];

    root.innerHTML = `${pageIntro('VALIDASI LAPORAN', 'Meja Audit Kejanggalan', 'Periksa laporan dari pemantau, teliti bukti struk yang dikirim pemilik, dan tentukan status validasi.')}
      <div class="callout mb-3">
        <strong>Aturan Penanganan:</strong> Periksa penjelasan pemantau dan file bukti pemilik. Bila pemilik tidak melampirkan bukti sama sekali, Admin berhak menangguhkan akun selama tepat 1 hari agar pemilik segera menyelesaikan klarifikasi.
      </div>
      <section class="content-card">
        <div class="content-card-head"><div><h3>Antrean Laporan Masuk</h3><p>${rows.length} laporan diajukan dalam sistem.</p></div></div>
        ${rows.length ? `
          <div class="table-wrap"><table class="table">
            <thead><tr><th>Judul & Transaksi</th><th>Pihak Terkait</th><th>Status Laporan</th><th>File Bukti</th><th>Keputusan Admin</th></tr></thead>
            <tbody>
              ${rows.map(r => {
                const evidences = typeof r.evidences === 'string' ? JSON.parse(r.evidences) : (r.evidences || []);
                return `
                  <tr class="${r.status === 'awaiting_evidence' ? 'admin-kartu-peringatan' : r.status === 'under_review' ? 'admin-kartu-audit' : ''}">
                    <td>
                      <div class="primary-cell">${esc(r.title)}</div>
                      <div class="small text-muted mb-1">${esc(r.description)}</div>
                      <div class="secondary-cell">${date(r.created_at)} · Transaksi: ${r.transaction_id ? '#' + r.transaction_id : 'Umum'}</div>
                    </td>
                    <td>
                      <div class="primary-cell">Pemilik: <strong>${esc(r.owner_name)}</strong></div>
                      <div class="secondary-cell">Pelapor: ${esc(r.reporter_name)}</div>
                    </td>
                    <td>${pill(({ awaiting_evidence: 'Menunggu Bukti', under_review: 'Siap Diaudit', resolved: 'Valid / Disetujui', rejected: 'Ditolak' })[r.status] || r.status, r.status === 'awaiting_evidence' ? 'warning' : r.status === 'under_review' ? 'neutral' : r.status === 'rejected' ? 'danger' : 'positive')}</td>
                    <td>
                      <div class="fw-semibold mb-1">${r.evidence_count} file bukti</div>
                      ${evidences.length ? `<div class="d-grid gap-1">${evidences.map(ev => `<a class="btn-outline-soft btn-sm p-1 px-2 text-decoration-none" href="api.php?action=reports.evidence_download&id=${ev.id}" target="_blank" rel="noopener"><i class="bi bi-paperclip"></i> ${esc(ev.original_name)}</a>`).join('')}</div>` : '<span class="text-danger small">Belum ada file</span>'}
                    </td>
                    <td>
                      ${r.status === 'resolved' || r.status === 'rejected' ? `
                        <div class="muted-note">${r.admin_note ? 'Catatan: ' + esc(r.admin_note) : 'Audit Selesai'}</div>
                      ` : `
                        <div class="d-grid gap-2" style="min-width:180px">
                          <input class="form-control form-control-sm" data-note-for="${r.id}" placeholder="Catatan hasil audit…">
                          <div class="d-flex gap-1 flex-wrap">
                            <button class="btn-primary-soft btn-sm" data-action="audit-report" data-id="${r.id}" data-status="resolved"><i class="bi bi-check2"></i> Valid</button>
                            <button class="btn-danger-soft btn-sm" data-action="audit-report" data-id="${r.id}" data-status="rejected"><i class="bi bi-x"></i> Tolak</button>
                            ${r.status === 'awaiting_evidence' && Number(r.evidence_count) === 0 ? `
                              <button class="btn btn-outline-danger btn-sm" data-action="suspend-report-owner" data-id="${r.id}" data-user-id="${r.owner_user_id || ''}" title="Tangguhkan 1 hari"><i class="bi bi-exclamation-octagon"></i> Suspend 1 Hari</button>
                            ` : ''}
                          </div>
                        </div>
                      `}
                    </td>
                  </tr>
                `;
              }).join('')}
            </tbody>
          </table></div>` : empty('Belum ada laporan', 'Tidak ada laporan kejanggalan dalam antrean audit.')}
      </section>`;
  }

  // Render tabel jejak forensik log aktivitas sistem
  async function renderAdminLogs() {
    try { await loadAdmin(); } catch (e) { return toast(e.message, 'error'); }
    const rows = state.adminData.logs || [];

    root.innerHTML = `${pageIntro('TRANSPARANSI FORENSIK', 'Log Aktivitas Sistem', 'Jejak audit seluruh aktivitas login, mutasi transaksi, audit laporan, dan suspend.')}
      <section class="content-card">
        <div class="content-card-head">
          <div><h3>100 Aktivitas Terakhir</h3><p>Diurutkan dari peristiwa paling baru.</p></div>
          <input class="form-control" id="log-search" placeholder="Cari aktivitas atau pelaku…" style="max-width:240px">
        </div>
        <div class="table-wrap"><table class="table">
          <thead><tr><th>Waktu</th><th>Pelaku</th><th>Aktivitas</th><th>Entitas</th><th>Detail</th><th>IP</th></tr></thead>
          <tbody id="log-rows">
            ${rows.map(l => `
              <tr data-search="${esc((l.actor_name || 'sistem') + ' ' + l.action + ' ' + (l.entity_type || '')).toLowerCase()}">
                <td><small>${new Date(l.created_at).toLocaleString('id-ID')}</small></td>
                <td><div class="primary-cell">${esc(l.actor_name || 'Sistem')}</div><div class="secondary-cell">${esc(l.actor_email || '')}</div></td>
                <td><code class="fw-bold">${esc(l.action)}</code></td>
                <td>${esc(l.entity_type || '—')} ${l.entity_id ? '#' + l.entity_id : ''}</td>
                <td><span class="muted-note" style="font-size:11px">${esc(JSON.stringify(l.metadata || {}))}</span></td>
                <td><small>${esc(l.ip_address || '—')}</small></td>
              </tr>
            `).join('')}
          </tbody>
        </table></div>
      </section>`;

    $('#log-search')?.addEventListener('input', e => {
      $$('#log-rows tr').forEach(row => row.hidden = !row.dataset.search.includes(e.target.value.toLowerCase()));
    });
  }

  // Ekspos fungsi modul administrator ke namespace global window
  window.CashFlashAdmin = {
    renderAdminDashboard, loadAdmin, renderAdminUsers, renderAdminLinks, renderAdminReports, renderAdminLogs
  };
})();
