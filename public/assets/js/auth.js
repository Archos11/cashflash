/**
 * Pengendali Autentikasi Pengguna (Client-side Auth Handler).
 * Fungsi: Menangani login, pendaftaran akun baru, toggle lihat password, dan validasi form pada halaman masuk.
 * Terhubung dengan: public/index.php (halaman login/register), api/auth.php (endpoint backend auth).
 */

(() => {
  'use strict';

  const form = document.getElementById('auth-form');
  if (!form) return;
  const alertBox = document.getElementById('auth-alert');
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

  // Video latar hanya diputar di desktop dan ketika animasi diizinkan
  const bgVideo = document.querySelector('.auth-bg-video');
  const mobileQuery = window.matchMedia('(max-width: 900px)');
  const motionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
  const syncBgVideo = () => {
    if (!bgVideo) return;
    if (mobileQuery.matches || motionQuery.matches) {
      bgVideo.pause();
    } else {
      const play = bgVideo.play();
      if (play && typeof play.catch === 'function') play.catch(() => {});
    }
  };
  syncBgVideo();
  mobileQuery.addEventListener?.('change', syncBgVideo);
  motionQuery.addEventListener?.('change', syncBgVideo);

  // Tampilkan pesan kesalahan atau peringatan
  const showAlert = (message, type = 'danger') => {
    alertBox.className = `alert alert-${type} small py-2`;
    alertBox.textContent = message;
  };

  // Toggle visibilitas karakter input password
  document.querySelector('.password-toggle')?.addEventListener('click', (event) => {
    const input = document.getElementById('auth-password');
    const icon = event.currentTarget.querySelector('i');
    input.type = input.type === 'password' ? 'text' : 'password';
    icon.className = input.type === 'password' ? 'bi bi-eye' : 'bi bi-eye-slash';
  });

  // Kirim kredensial login atau pendaftaran akun ke API
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!form.reportValidity()) return;
    const button = form.querySelector('button[type="submit"]');
    const oldText = button.innerHTML;
    button.disabled = true;
    button.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Memproses…';
    const payload = Object.fromEntries(new FormData(form).entries());
    try {
      const response = await fetch('api.php?action=auth.' + form.dataset.mode, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify(payload),
        credentials: 'same-origin'
      });
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.message || 'Permintaan gagal.');
      window.location.href = 'app.php';
    } catch (error) {
      showAlert(error.message || 'Tidak dapat terhubung ke server.');
      button.disabled = false;
      button.innerHTML = oldText;
    }
  });

  // === MODAL LUPA PASSWORD ===
  const modalForgotEl = document.getElementById('modal-forgot');
  const formStep1 = document.getElementById('form-forgot-step1');
  const formStep2 = document.getElementById('form-forgot-step2');
  const forgotAlert = document.getElementById('forgot-alert');
  const btnBackStep1 = document.getElementById('btn-back-to-step1');
  let forgotEmail = '';

  const showForgotAlert = (message, type = 'danger') => {
    if (!forgotAlert) return;
    forgotAlert.className = `alert alert-${type} small py-2 mb-3`;
    forgotAlert.textContent = message;
    forgotAlert.classList.remove('d-none');
  };

  const hideForgotAlert = () => {
    if (forgotAlert) forgotAlert.classList.add('d-none');
  };

  // Toggle password pada form reset
  document.querySelector('.reset-pwd-toggle')?.addEventListener('click', (event) => {
    const input = document.getElementById('reset-password');
    if (!input) return;
    const icon = event.currentTarget.querySelector('i');
    input.type = input.type === 'password' ? 'text' : 'password';
    icon.className = input.type === 'password' ? 'bi bi-eye' : 'bi bi-eye-slash';
  });

  // Step 1: Kirim Kode OTP ke Email
  formStep1?.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!formStep1.reportValidity()) return;
    hideForgotAlert();
    const btn = formStep1.querySelector('button[type="submit"]');
    const oldHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Mengirim kode…';

    forgotEmail = document.getElementById('forgot-email')?.value.trim() || '';

    try {
      const res = await fetch('api.php?action=auth.forgot_password', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify({ email: forgotEmail }),
        credentials: 'same-origin'
      });
      const data = await res.json();
      if (!res.ok || !data.ok) throw new Error(data.message || 'Gagal mengirim kode.');

      showForgotAlert(data.message, 'success');
      formStep1.classList.add('d-none');
      formStep2.classList.remove('d-none');
      const resetCodeInput = document.getElementById('reset-code');
      (resetCodeInput || document.getElementById('reset-password'))?.focus();
    } catch (err) {
      showForgotAlert(err.message || 'Terjadi kesalahan sistem.');
    } finally {
      btn.disabled = false;
      btn.innerHTML = oldHtml;
    }
  });

  // Kembali ke Step 1
  btnBackStep1?.addEventListener('click', () => {
    hideForgotAlert();
    formStep2.classList.add('d-none');
    formStep1.classList.remove('d-none');
    document.getElementById('forgot-email')?.focus();
  });

  // Step 2: Verifikasi Kode & Simpan Password Baru
  formStep2?.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!formStep2.reportValidity()) return;
    hideForgotAlert();

    const code = document.getElementById('reset-code')?.value.trim() || '';
    const password = document.getElementById('reset-password')?.value || '';

    const btn = formStep2.querySelector('button[type="submit"]');
    const oldHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Menyimpan…';

    try {
      const res = await fetch('api.php?action=auth.reset_password', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify({ email: forgotEmail, code, password }),
        credentials: 'same-origin'
      });
      const data = await res.json();
      if (!res.ok || !data.ok) throw new Error(data.message || 'Gagal mengubah password.');

      showForgotAlert(data.message, 'success');
      formStep2.reset();
      setTimeout(() => {
        if (window.bootstrap?.Modal && modalForgotEl) {
          const instance = window.bootstrap.Modal.getInstance(modalForgotEl) || new window.bootstrap.Modal(modalForgotEl);
          instance.hide();
        }
        formStep2.classList.add('d-none');
        formStep1.classList.remove('d-none');
        hideForgotAlert();

        const authEmailInput = document.getElementById('auth-email');
        if (authEmailInput) {
          authEmailInput.value = forgotEmail;
          document.getElementById('auth-password')?.focus();
        }
        showAlert('Kata sandi berhasil diperbarui. Silakan login.', 'success');
      }, 1500);
    } catch (err) {
      showForgotAlert(err.message || 'Terjadi kesalahan sistem.');
      btn.disabled = false;
      btn.innerHTML = oldHtml;
    }
  });
})();
