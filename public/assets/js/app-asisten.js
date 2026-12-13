/**
 * Modul Bola Pintasan Mengambang (Draggable FAB) & Asisten AI Finansial Multi-Konteks.
 * Fungsi: Menangani rekaman suara, input teks bebas, pemilihan konteks finansial (kas, akun, budgeting, tabungan, hutang/piutang, investasi),
 * resolusi ambiguitas konteks, dan formulir konfirmasi draft sebelum mutasi saldo database.
 * Terhubung dengan: api/user.php (ai.parse & ai.confirm), public/assets/js/inti.js, public/app.php.
 */

(function () {
  'use strict';

  // Helper bindings dari inti.js
  const getHelper = () => window.CashFlashInti || {};
  const api = (...args) => (window.api || getHelper().api)(...args);
  const esc = (s) => (window.esc || getHelper().esc || (v => String(v ?? '')))(s);
  const idr = (v) => (window.idr || getHelper().idr || (n => 'Rp ' + Number(n || 0).toLocaleString('id-ID')))(v);
  const toast = (...args) => (window.toast || getHelper().toast || console.log)(...args);
  const reload = () => (window.reload || getHelper().reload || (() => location.reload()))();
  const getState = () => window.state || window.CashFlashState || {};
  const storageGet = (key) => {
    try { return window.localStorage.getItem(key); } catch (_) { return null; }
  };
  const storageSet = (key, value) => {
    try { window.localStorage.setItem(key, value); } catch (_) { /* Keep the default FAB position when storage is unavailable. */ }
  };

  let selectedContext = 'auto';
  let isRecording = false;
  let mediaRecorder = null;
  let audioChunks = [];
  let recordTimer = null;
  let recordSeconds = 0;
  let audioStream = null;
  let isAnalyzing = false;

  const contextList = [
    { id: 'auto', label: 'Otomatis', icon: 'stars' },
    { id: 'transaksi', label: 'Transaksi Kas', icon: 'cash-coin' },
    { id: 'akun', label: 'Akun & Bank', icon: 'credit-card' },
    { id: 'anggaran', label: 'Anggaran', icon: 'pie-chart' },
    { id: 'tabungan', label: 'Tabungan', icon: 'piggy-bank' },
    { id: 'hutang_piutang', label: 'Hutang & Piutang', icon: 'receipt' },
    { id: 'investasi', label: 'Investasi', icon: 'coin' },
  ];

  // Inisialisasi Floating Action Button (FAB) jika pengguna berstatus peran 'user'
  function initFAB() {
    if (document.getElementById('ai-fab-container')) return;
    const fab = document.createElement('div');
    fab.id = 'ai-fab-container';
    fab.className = 'ai-fab-container';
    fab.setAttribute('aria-label', 'Asisten AI Keuangan CashFlash');
    fab.innerHTML = `
      <button id="ai-fab-btn" class="ai-fab-btn" type="button" title="Buka Asisten AI Keuangan (Seret untuk pindah posisi)">
        <span class="ai-fab-icon"><i class="bi bi-stars"></i></span>
        <span class="ai-fab-pulse"></span>
        <span class="ai-fab-spinner" id="ai-fab-spinner"><span class="spinner-border spinner-border-sm"></span></span>
      </button>
      <div class="ai-fab-tooltip">Asisten AI (Klik / Seret)</div>
    `;
    document.body.appendChild(fab);

    // Pulihkan posisi tersimpan dari localStorage
    const savedPos = storageGet('cashflash_fab_pos');
    if (savedPos) {
      try {
        const { x, y } = JSON.parse(savedPos);
        const pad = 12;
        const maxX = window.innerWidth - 70 - pad;
        const maxY = window.innerHeight - 70 - pad;
        fab.style.left = `${Math.max(pad, Math.min(maxX, x))}px`;
        fab.style.top = `${Math.max(pad, Math.min(maxY, y))}px`;
        fab.style.right = 'auto';
        fab.style.bottom = 'auto';
      } catch (_) {}
    }

    // Pasang drag event listener dengan pointer events
    setupDraggable(fab);
  }

  // Pointer drag logic agar tombol mengambang dapat digeser bebas dan tidak terpotong layar
  function setupDraggable(el) {
    const btn = el.querySelector('#ai-fab-btn');
    let startX = 0, startY = 0;
    let initialX = 0, initialY = 0;
    let hasMoved = false;

    btn.addEventListener('pointerdown', (e) => {
      // Hanya tangani tombol utama mouse atau sentuhan
      if (e.button !== 0 && e.pointerType === 'mouse') return;
      btn.setPointerCapture(e.pointerId);
      const rect = el.getBoundingClientRect();
      startX = e.clientX;
      startY = e.clientY;
      initialX = rect.left;
      initialY = rect.top;
      hasMoved = false;

      function onPointerMove(ev) {
        const dx = ev.clientX - startX;
        const dy = ev.clientY - startY;
        if (Math.hypot(dx, dy) > 6) {
          hasMoved = true;
          const pad = 10;
          const maxX = window.innerWidth - el.offsetWidth - pad;
          const maxY = window.innerHeight - el.offsetHeight - pad;
          const newX = Math.max(pad, Math.min(maxX, initialX + dx));
          const newY = Math.max(pad, Math.min(maxY, initialY + dy));
          el.style.left = `${newX}px`;
          el.style.top = `${newY}px`;
          el.style.right = 'auto';
          el.style.bottom = 'auto';
        }
      }

      function onPointerUp(ev) {
        btn.removeEventListener('pointermove', onPointerMove);
        btn.removeEventListener('pointerup', onPointerUp);
        btn.removeEventListener('pointercancel', onPointerUp);
        try { btn.releasePointerCapture(ev.pointerId); } catch (_) {}

        if (hasMoved) {
          const rect = el.getBoundingClientRect();
          storageSet('cashflash_fab_pos', JSON.stringify({ x: rect.left, y: rect.top }));
        } else {
          openAssistantModal();
        }
      }

      btn.addEventListener('pointermove', onPointerMove);
      btn.addEventListener('pointerup', onPointerUp);
      btn.addEventListener('pointercancel', onPointerUp);
    });

    // Sesuaikan posisi jika ukuran jendela peramban mengecil
    window.addEventListener('resize', () => {
      const rect = el.getBoundingClientRect();
      const pad = 10;
      const maxX = window.innerWidth - el.offsetWidth - pad;
      const maxY = window.innerHeight - el.offsetHeight - pad;
      if (rect.left > maxX || rect.top > maxY) {
        el.style.left = `${Math.max(pad, Math.min(maxX, rect.left))}px`;
        el.style.top = `${Math.max(pad, Math.min(maxY, rect.top))}px`;
        el.style.right = 'auto';
        el.style.bottom = 'auto';
      }
    });
  }

  // Tampilkan antarmuka modal Asisten AI Finansial
  function openAssistantModal(context = null) {
    if (context) selectedContext = context;
    const content = document.getElementById('app-modal-content');
    if (!content) return;

    content.innerHTML = `
      <div class="ai-modal-header">
        <div class="d-flex align-items-center gap-2">
          <span class="ai-header-badge"><i class="bi bi-stars"></i></span>
          <div>
            <h5 class="m-0 fw-bold text-white">CashFlash AI Finansial</h5>
            <small class="text-white-50">Input multi-konteks via Suara atau Teks Bebas</small>
          </div>
        </div>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>

      <div class="modal-body p-3 ai-modal-body">
        <!-- Pemilih Konteks / Kategori Finansial -->
        <label class="form-label small fw-bold text-uppercase text-muted mb-1">Pilih Konteks Finansial:</label>
        <div class="ai-context-chips" id="ai-context-chips" role="radiogroup" aria-label="Pilih konteks input AI">
          ${contextList.map(c => `
            <button type="button" class="ai-context-chip ${c.id === selectedContext ? 'active' : ''}" data-context="${c.id}">
              <i class="bi bi-${c.icon}"></i> ${c.label}
            </button>
          `).join('')}
        </div>

        <!-- Wadah status rekaman & tombol mic besar -->
        <div class="text-center my-3 p-3 bg-light rounded-3 border">
          <div class="mb-2">
            <button type="button" class="ai-record-btn" id="ai-btn-mic" title="Tekan untuk mulai merekam suara">
              <i class="bi bi-mic-fill" id="ai-mic-icon"></i>
            </button>
          </div>
          <div class="fw-bold mt-2" id="ai-record-label">Klik Mikrofon untuk Bicara</div>
          <div class="small text-muted" id="ai-record-timer">Contoh: "Beli nasi padang 25rb pakai Tunai", "Bikin target beli laptop 15jt", atau "Beli 0.05 BTC"</div>
          <audio id="ai-modal-audio-preview" controls class="w-100 mt-2" hidden></audio>
        </div>

        <!-- Wadah status tunggu / loading saat AI menganalisis -->
        <div id="ai-loading-box" class="ai-processing-box" style="display:none;">
          <span class="spinner-border spinner-border-sm text-success" role="status"></span>
          <span class="fw-semibold text-dark" id="ai-loading-text">AI Gemini sedang menganalisis suara & konteks…</span>
        </div>

        <!-- Input instruksi teks alternatif -->
        <form id="ai-text-form" class="mt-3">
          <label class="form-label small fw-bold text-uppercase text-muted mb-1">Atau Ketik Instruksi Finansial:</label>
          <div class="input-group">
            <input type="text" class="form-control" name="prompt_text" id="ai-prompt-input" placeholder="Tulis catatan pemasukan, rekening, anggaran, tabungan, dll…" autocomplete="off">
            <button class="btn btn-brand" type="submit" id="ai-btn-submit-text">
              <i class="bi bi-arrow-right-circle-fill"></i> Analisis
            </button>
          </div>
        </form>

        <!-- Area Hasil Analisis / Resolusi Ambiguitas & Konfirmasi Draft -->
        <div id="ai-result-container" class="mt-3"></div>
      </div>
    `;

    // Event listener untuk chips konteks
    const chips = content.querySelectorAll('.ai-context-chip');
    chips.forEach(chip => {
      chip.addEventListener('click', () => {
        chips.forEach(c => c.classList.remove('active'));
        chip.classList.add('active');
        selectedContext = chip.dataset.context;
      });
    });

    // Event listener untuk tombol mic
    const micBtn = content.querySelector('#ai-btn-mic');
    micBtn.addEventListener('click', toggleRecording);

    // Event listener untuk form teks
    const form = content.querySelector('#ai-text-form');
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (isAnalyzing) return;
      const txt = content.querySelector('#ai-prompt-input').value.trim();
      if (!txt) return;
      await processAIInput(txt, null);
    });

    const bsModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('app-modal'));
    bsModal.show();
  }

  // Mulai atau hentikan rekaman audio melalui mikrofon
  async function toggleRecording() {
    if (isAnalyzing) return;
    if (isRecording) {
      stopRecording();
    } else {
      await startRecording();
    }
  }

  // Mulai proses penangkapan audio mikrofon
  async function startRecording() {
    if (!navigator.mediaDevices?.getUserMedia || !window.MediaRecorder) {
      toast('Peramban belum mendukung rekaman audio.', 'error');
      return;
    }

    try {
      audioStream = await navigator.mediaDevices.getUserMedia({ audio: true });
      const preferredMime = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg'].find(t => window.MediaRecorder.isTypeSupported?.(t));
      mediaRecorder = preferredMime ? new MediaRecorder(audioStream, { mimeType: preferredMime }) : new MediaRecorder(audioStream);
      audioChunks = [];

      mediaRecorder.ondataavailable = (e) => {
        if (e.data.size > 0) audioChunks.push(e.data);
      };

      mediaRecorder.onstop = async () => {
        const mime = mediaRecorder.mimeType || 'audio/webm';
        const blob = new Blob(audioChunks, { type: mime });
        audioStream?.getTracks().forEach(t => t.stop());
        audioStream = null;

        const audioPreview = document.getElementById('ai-modal-audio-preview');
        if (audioPreview) {
          audioPreview.src = URL.createObjectURL(blob);
          audioPreview.hidden = false;
        }

        await processAIInput(null, blob);
      };

      mediaRecorder.start();
      isRecording = true;
      recordSeconds = 0;

      const fabBtn = document.getElementById('ai-fab-btn');
      if (fabBtn) fabBtn.classList.add('is-recording');

      const micBtn = document.getElementById('ai-btn-mic');
      const micIcon = document.getElementById('ai-mic-icon');
      const label = document.getElementById('ai-record-label');
      const timer = document.getElementById('ai-record-timer');

      if (micBtn) micBtn.classList.add('recording');
      if (micIcon) micIcon.className = 'bi bi-stop-circle-fill';
      if (label) label.textContent = 'Mendengarkan… Bicara sekarang';

      recordTimer = setInterval(() => {
        recordSeconds++;
        const mins = String(Math.floor(recordSeconds / 60)).padStart(2, '0');
        const secs = String(recordSeconds % 60).padStart(2, '0');
        if (timer) timer.textContent = `Durasi rekaman: ${mins}:${secs} (Klik untuk selesai)`;
      }, 1000);

    } catch (err) {
      toast('Tidak dapat mengakses mikrofon: ' + err.message, 'error');
    }
  }

  // Hentikan rekaman audio yang sedang berjalan
  function stopRecording() {
    if (mediaRecorder && isRecording) {
      clearInterval(recordTimer);
      isRecording = false;
      const fabBtn = document.getElementById('ai-fab-btn');
      if (fabBtn) fabBtn.classList.remove('is-recording');

      const micBtn = document.getElementById('ai-btn-mic');
      const micIcon = document.getElementById('ai-mic-icon');
      const label = document.getElementById('ai-record-label');
      if (micBtn) micBtn.classList.remove('recording');
      if (micIcon) micIcon.className = 'bi bi-mic-fill';
      if (label) label.textContent = 'Memproses rekaman suara…';

      if (mediaRecorder.state !== 'inactive') {
        mediaRecorder.stop();
      }
    }
  }

  // Setel status form dan input saat AI sedang menganalisis
  function toggleAIInputState(disabled, message = '') {
    isAnalyzing = disabled;
    const loadingBox = document.getElementById('ai-loading-box');
    const loadingText = document.getElementById('ai-loading-text');
    const fabBtn = document.getElementById('ai-fab-btn');
    const promptInput = document.getElementById('ai-prompt-input');
    const submitBtn = document.getElementById('ai-btn-submit-text');
    const micBtn = document.getElementById('ai-btn-mic');
    const micIcon = document.getElementById('ai-mic-icon');
    const recordLabel = document.getElementById('ai-record-label');
    const recordTimer = document.getElementById('ai-record-timer');
    const chips = document.querySelectorAll('#ai-context-chips .ai-context-chip');

    if (loadingBox) {
      loadingBox.style.display = disabled ? 'flex' : 'none';
      if (disabled) loadingBox.setAttribute('aria-busy', 'true');
      else loadingBox.removeAttribute('aria-busy');
    }
    if (loadingText && message) loadingText.textContent = message;
    if (fabBtn) fabBtn.classList.toggle('is-loading', disabled);

    if (promptInput) {
      promptInput.disabled = disabled;
      if (disabled) {
        promptInput.placeholder = 'AI sedang memproses, input dikunci sementara…';
      } else {
        promptInput.placeholder = 'Tulis catatan pemasukan, rekening, anggaran, tabungan, dll…';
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

    if (micBtn) {
      micBtn.disabled = disabled;
      micBtn.classList.toggle('disabled', disabled);
      if (disabled) {
        micBtn.classList.add('is-loading-spin');
        if (micIcon) micIcon.className = 'spinner-border spinner-border-sm text-white';
      } else {
        micBtn.classList.remove('is-loading-spin', 'recording');
        if (micIcon) micIcon.className = 'bi bi-mic-fill';
      }
    }

    if (recordLabel) {
      if (disabled) {
        recordLabel.innerHTML = `<span class="spinner-border spinner-border-sm text-success me-2" role="status"></span>${message || 'AI Gemini sedang memproses…'}`;
      } else {
        recordLabel.textContent = 'Klik Mikrofon untuk Bicara';
      }
    }

    if (recordTimer) {
      if (disabled) {
        recordTimer.innerHTML = 'Mohon tunggu beberapa saat, analisis diproses oleh <strong>AI Gemini</strong>…';
      } else {
        recordTimer.textContent = 'Contoh: "Beli nasi padang 25rb pakai Tunai", "Bikin target beli laptop 15jt", atau "Beli 0.05 BTC"';
      }
    }

    chips.forEach(c => { c.disabled = disabled; });
  }

  // Kirim data prompt teks atau audio rekaman ke backend parser AI
  async function processAIInput(text, audioBlob) {
    if (isAnalyzing && text) return;
    const resultBox = document.getElementById('ai-result-container');
    const msg = audioBlob ? 'AI Gemini sedang mentranskripsi & menganalisis rekaman suara…' : 'AI Gemini sedang menganalisis instruksi finansial…';
    toggleAIInputState(true, msg);
    if (resultBox) {
      resultBox.innerHTML = `
        <div class="p-3 text-center border rounded bg-white my-2 shadow-sm">
          <div class="spinner-border text-warning mb-2" role="status"></div>
          <div class="fw-semibold text-dark">${msg}</div>
          <div class="small text-muted mt-1">Menggunakan model <strong>AI Gemini</strong>. Input dikunci sementara…</div>
        </div>
      `;
    }

    const fd = new FormData();
    fd.append('source_type', audioBlob ? 'voice' : 'text');
    fd.append('context', selectedContext);
    if (text) fd.append('text', text);
    if (audioBlob) {
      const ext = audioBlob.type?.includes('mp4') ? 'm4a' : (audioBlob.type?.includes('ogg') ? 'ogg' : (audioBlob.type?.includes('wav') ? 'wav' : 'webm'));
      fd.append('audio', audioBlob, `voice-note.${ext}`);
    }

    try {
      const res = await api('ai.parse', { method: 'POST', formData: fd });
      if (!res.ok) throw new Error(res.message || 'Gagal memproses AI.');

      toggleAIInputState(false);
      // Tampilkan hasil: resolusi ambiguitas atau formulir konfirmasi
      renderDraftResolution(res.draft_id, res.payload, res.is_ambiguous);

    } catch (err) {
      toggleAIInputState(false);
      toast(err.message, 'error');
      if (resultBox) {
        resultBox.innerHTML = `<div class="alert alert-danger mb-0"><i class="bi bi-exclamation-triangle-fill me-2"></i>${esc(err.message)}</div>`;
      }
    }
  }

  // Render bagian konfirmasi: jika bertubrukan/ambigu, minta pilihan user; jika jelas, tampilkan form draft
  function renderDraftResolution(draftId, payload, isAmbiguous) {
    const resultBox = document.getElementById('ai-result-container');
    if (!resultBox) return;

    if (isAmbiguous) {
      const candidates = payload.candidate_intents || ['transaksi', 'hutang_piutang'];
      resultBox.innerHTML = `
        <div class="card border-warning mb-3">
          <div class="card-header bg-warning-subtle text-warning-emphasis fw-bold d-flex align-items-center gap-2">
            <i class="bi bi-question-diamond-fill fs-5"></i> Konfirmasi Maksud Anda (Konteks Bertubrukan / Ambigu)
          </div>
          <div class="card-body">
            <p class="mb-2">${esc(payload.ambiguity_reason || 'AI mendeteksi kemungkinan maksud pada lebih dari satu domain keuangan. Silakan pilih konteks yang tepat:')}</p>
            <div class="d-flex flex-wrap gap-2 mt-3">
              ${candidates.map(c => `
                <button type="button" class="btn btn-outline-dark fw-bold" data-resolve-intent="${c}">
                  <i class="bi bi-arrow-right-short"></i> Gunakan Sebagai: <u>${getDomainLabel(c)}</u>
                </button>
              `).join('')}
            </div>
          </div>
        </div>
      `;

      resultBox.querySelectorAll('[data-resolve-intent]').forEach(btn => {
        btn.addEventListener('click', () => {
          const chosen = btn.dataset.resolveIntent;
          payload.intent = chosen;
          renderConfirmationForm(draftId, payload, chosen);
        });
      });
      return;
    }

    renderConfirmationForm(draftId, payload, payload.intent || 'transaksi');
  }

  // Label domain ramah pengguna
  function getDomainLabel(intent) {
    const map = {
      transaksi: 'Transaksi Kas',
      akun: 'Akun & Rekening Baru',
      anggaran: 'Budgeting / Anggaran',
      tabungan: 'Target Tabungan',
      hutang_piutang: 'Hutang / Piutang',
      investasi: 'Investasi',
    };
    return map[intent] || intent;
  }

  // Tampilkan formulir review & konfirmasi sebelum mutasi saldo database
  function renderConfirmationForm(draftId, payload, intent) {
    const resultBox = document.getElementById('ai-result-container');
    if (!resultBox) return;

    const accounts = (getState()?.data?.accounts || []);
    const accountOpts = accounts.map(a => `<option value="${a.id}" ${String(a.name).toLowerCase() === String(payload.account_name || '').toLowerCase() ? 'selected' : ''}>${esc(a.name)} (Saldo: ${idr(a.balance)})</option>`).join('');

    let specificFields = '';

    if (intent === 'transaksi') {
      const isTransfer = payload.type === 'transfer';
      const catList = ['Makanan', 'Minuman', 'Transportasi', 'Belanja', 'Tagihan', 'Gaji', 'Investasi', 'Lainnya'];
      specificFields = `
        <div class="row g-2">
          <div class="col-md-6">
            <label class="form-label small fw-bold">Jenis Transaksi</label>
            <select class="form-select" name="type" id="ai-f-type" required>
              <option value="expense" ${payload.type === 'expense' ? 'selected' : ''}>Pengeluaran</option>
              <option value="income" ${payload.type === 'income' ? 'selected' : ''}>Pemasukan</option>
              <option value="transfer" ${isTransfer ? 'selected' : ''}>Transfer Saldo</option>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-bold">Nominal (Rp)</label>
            <input type="number" step="1" min="1" class="form-control" name="amount" value="${payload.amount || ''}" required>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-bold">Kategori</label>
            <select class="form-select" name="category" required>
              ${catList.map(c => `<option value="${c}" ${c.toLowerCase() === String(payload.category || '').toLowerCase() ? 'selected' : ''}>${c}</option>`).join('')}
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-bold">Tanggal</label>
            <input type="date" class="form-control" name="occurred_at" value="${payload.date || new Date().toISOString().slice(0, 10)}" required>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-bold">Akun Rekening</label>
            <select class="form-select" name="account_id" required>
              <option value="">Pilih Akun</option>
              ${accountOpts}
            </select>
          </div>
          <div class="col-md-6" id="ai-box-dest" ${isTransfer ? '' : 'style="display:none;"'}>
            <label class="form-label small fw-bold">Akun Tujuan Transfer</label>
            <select class="form-select" name="destination_account_id">
              <option value="">Pilih Akun Tujuan</option>
              ${accountOpts}
            </select>
          </div>
          <div class="col-12">
            <label class="form-label small fw-bold">Keterangan</label>
            <input type="text" class="form-control" name="description" value="${esc(payload.description || '')}" placeholder="Keterangan transaksi…">
          </div>
        </div>
      `;
    } else if (intent === 'akun') {
      specificFields = `
        <div class="row g-2">
          <div class="col-md-6">
            <label class="form-label small fw-bold">Nama Akun / Bank</label>
            <input type="text" class="form-control" name="name" value="${esc(payload.name || '')}" required placeholder="Contoh: Rekening BCA, Dompet Tunai…">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-bold">Jenis Akun</label>
            <select class="form-select" name="account_type" required>
              <option value="cash" ${payload.account_type === 'cash' ? 'selected' : ''}>Tunai (Cash)</option>
              <option value="bank" ${payload.account_type === 'bank' ? 'selected' : ''}>Rekening Bank</option>
              <option value="ewallet" ${payload.account_type === 'ewallet' ? 'selected' : ''}>E-Wallet</option>
              <option value="other" ${payload.account_type === 'other' ? 'selected' : ''}>Lainnya</option>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-bold">Saldo Awal (Rp)</label>
            <input type="number" step="1" min="0" class="form-control" name="balance" value="${payload.balance ?? 0}">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-bold">Nomor Akun / Rekening (Opsional)</label>
            <input type="text" class="form-control" name="account_number" value="${esc(payload.account_number || '')}" placeholder="Nomor kartu/rekening…">
          </div>
        </div>
      `;
    } else if (intent === 'anggaran') {
      specificFields = `
        <div class="row g-2">
          <div class="col-md-6">
            <label class="form-label small fw-bold">Kategori Anggaran</label>
            <input type="text" class="form-control" name="category" value="${esc(payload.category || '')}" required placeholder="Makanan, Tagihan, Belanja…">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-bold">Batas Nominal (Rp)</label>
            <input type="number" step="1" min="1" class="form-control" name="limit_amount" value="${payload.limit_amount || ''}" required>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-bold">Bulan Target</label>
            <input type="month" class="form-control" name="month" value="${(payload.month || new Date().toISOString().slice(0, 7)).slice(0, 7)}" required>
          </div>
        </div>
      `;
    } else if (intent === 'tabungan') {
      specificFields = `
        <div class="row g-2">
          <div class="col-md-6">
            <label class="form-label small fw-bold">Nama Target Tabungan</label>
            <input type="text" class="form-control" name="name" value="${esc(payload.name || '')}" required placeholder="Beli Laptop, Dana Darurat…">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-bold">Target Nominal (Rp)</label>
            <input type="number" step="1" min="1" class="form-control" name="target_amount" value="${payload.target_amount || ''}" required>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-bold">Target Tanggal (Opsional)</label>
            <input type="date" class="form-control" name="target_date" value="${payload.target_date || ''}">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-bold">Catatan</label>
            <input type="text" class="form-control" name="notes" value="${esc(payload.notes || '')}">
          </div>
        </div>
      `;
    } else if (intent === 'hutang_piutang') {
      specificFields = `
        <div class="row g-2">
          <div class="col-md-6">
            <label class="form-label small fw-bold">Jenis Kewajiban</label>
            <select class="form-select" name="debt_type" required>
              <option value="payable" ${payload.debt_type === 'payable' ? 'selected' : ''}>Hutang (Saya wajib bayar)</option>
              <option value="receivable" ${payload.debt_type === 'receivable' ? 'selected' : ''}>Piutang (Orang lain berhutang ke saya)</option>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-bold">Nama Pihak Terkait</label>
            <input type="text" class="form-control" name="person_name" value="${esc(payload.person_name || '')}" required placeholder="Nama teman, saudara, vendor…">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-bold">Total Nominal (Rp)</label>
            <input type="number" step="1" min="1" class="form-control" name="total_amount" value="${payload.total_amount || ''}" required>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-bold">Tanggal Jatuh Tempo (Opsional)</label>
            <input type="date" class="form-control" name="due_date" value="${payload.due_date || ''}">
          </div>
          <div class="col-12">
            <label class="form-label small fw-bold">Keterangan</label>
            <input type="text" class="form-control" name="description" value="${esc(payload.description || '')}" placeholder="Keterangan hutang/piutang…">
          </div>
        </div>
      `;
    } else if (intent === 'investasi') {
      const sym = (payload.symbol || 'BTC').toUpperCase();
      specificFields = `
        <div class="row g-2">
          <div class="col-md-4">
            <label class="form-label small fw-bold">Koin Kripto</label>
            <select class="form-select" name="symbol" required>
              <option value="BTC" ${sym === 'BTC' ? 'selected' : ''}>Bitcoin (BTC)</option>
              <option value="ETH" ${sym === 'ETH' ? 'selected' : ''}>Ethereum (ETH)</option>
              <option value="SOL" ${sym === 'SOL' ? 'selected' : ''}>Solana (SOL)</option>
              <option value="BNB" ${sym === 'BNB' ? 'selected' : ''}>BNB</option>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-bold">Aksi</label>
            <select class="form-select" name="side" required>
              <option value="buy" ${payload.side === 'buy' ? 'selected' : ''}>Beli (Buy)</option>
              <option value="sell" ${payload.side === 'sell' ? 'selected' : ''}>Jual (Sell)</option>
              <option value="holding" ${payload.side === 'holding' ? 'selected' : ''}>Catat Saldo Aset</option>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-bold">Jumlah Koin</label>
            <input type="number" step="0.00000001" min="0.00000001" class="form-control" name="quantity" value="${payload.quantity || ''}" required>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-bold">Harga Eksekusi (USD)</label>
            <input type="number" step="0.01" min="0.01" class="form-control" name="price_usd" value="${payload.price_usd || ''}" required>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-bold">Catatan</label>
            <input type="text" class="form-control" name="note" value="${esc(payload.note || '')}" placeholder="Catatan transaksi kripto…">
          </div>
        </div>
      `;
    }

    resultBox.innerHTML = `
      <form id="ai-confirm-form" class="card border-primary p-3 shadow-sm bg-white">
        <input type="hidden" name="draft_id" value="${draftId}">
        <input type="hidden" name="intent" value="${intent}">
        <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
          <div>
            <span class="badge bg-primary text-uppercase">${getDomainLabel(intent)}</span>
            <strong class="ms-2">Periksa Hasil Draft AI</strong>
          </div>
          <span class="badge bg-light text-dark border">Confidence: ${Math.round((payload.confidence || 0.9) * 100)}%</span>
        </div>
        ${specificFields}
        <div class="d-flex justify-content-end gap-2 mt-4 pt-2 border-top">
          <button type="button" class="btn btn-outline-secondary" id="ai-btn-cancel-draft">Batal</button>
          <button type="submit" class="btn btn-success fw-bold">
            <i class="bi bi-check2-circle"></i> Konfirmasi & Simpan ke Database
          </button>
        </div>
      </form>
    `;

    // Gulir otomatis ke formulir konfirmasi agar tombolnya langsung terlihat di mobile.
    resultBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });

    // Interaktivitas transfer akun
    const typeSelect = resultBox.querySelector('#ai-f-type');
    const destBox = resultBox.querySelector('#ai-box-dest');
    if (typeSelect && destBox) {
      typeSelect.addEventListener('change', () => {
        destBox.style.display = typeSelect.value === 'transfer' ? 'block' : 'none';
      });
    }

    // Tombol Batal
    resultBox.querySelector('#ai-btn-cancel-draft')?.addEventListener('click', async () => {
      try {
        await api('ai.cancel', { method: 'POST', data: { draft_id: draftId } });
        resultBox.innerHTML = '<div class="alert alert-secondary mb-0">Draft dibatalkan.</div>';
      } catch (_) {
        resultBox.innerHTML = '';
      }
    });

    // Submit Konfirmasi
    const confirmForm = resultBox.querySelector('#ai-confirm-form');
    confirmForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const submitBtn = confirmForm.querySelector('button[type="submit"]');
      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Menyimpan…';
      }
      const formData = new FormData(confirmForm);
      const data = Object.fromEntries(formData.entries());

      try {
        const res = await api('ai.confirm', { method: 'POST', data: data });
        toast(res.message || 'Data berhasil disimpan!', 'success');
        
        // Tutup modal
        const modalEl = document.getElementById('app-modal');
        const bsModal = bootstrap.Modal.getInstance(modalEl);
        if (bsModal) bsModal.hide();

        // Refresh dataset pengguna
        await reload();
      } catch (err) {
        if (submitBtn) {
          submitBtn.disabled = false;
          submitBtn.innerHTML = '<i class="bi bi-check2-circle"></i> Konfirmasi & Simpan';
        }
        toast(err.message, 'error');
      }
    });
  }

  // Buka jendela asisten secara publik
  window.openAIAssistant = openAssistantModal;

  // Jalankan inisialisasi tombol FAB setelah dokumen siap
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initFAB);
  } else {
    initFAB();
  }
})();
