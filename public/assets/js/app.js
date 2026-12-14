(function () {
  // Tema gelap/terang (hormati pilihan lokal user, atau fallback ke default pengaturan sistem)
  const THEME_KEY = 'absensi_theme';
  const saved = localStorage.getItem(THEME_KEY);
  const defaultMode = document.documentElement.dataset.defaultTheme || 'system';
  const useDark = saved === 'dark'
    || (!saved && defaultMode === 'dark')
    || (!saved && defaultMode === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
  if (useDark) {
    document.documentElement.classList.add('dark');
  }

  window.toggleTheme = function () {
    const isDark = document.documentElement.classList.toggle('dark');
    localStorage.setItem(THEME_KEY, isDark ? 'dark' : 'light');
  };

  // Device fingerprint lokal yang stabil per browser untuk device binding
  const FP_KEY = 'absensi_device_fp';
  window.getDeviceFingerprint = function () {
    let fp = localStorage.getItem(FP_KEY);
    if (!fp) {
      const rand = new Uint8Array(16);
      crypto.getRandomValues(rand);
      fp = Array.from(rand, (b) => b.toString(16).padStart(2, '0')).join('');
      localStorage.setItem(FP_KEY, fp);
    }
    return fp;
  };

  window.getDeviceLabel = function () {
    const ua = navigator.userAgent || '';
    const platform = navigator.platform || 'Perangkat';
    if (/Android/i.test(ua)) return 'Android Browser';
    if (/iPhone|iPad/i.test(ua)) return 'iOS Safari/Browser';
    if (/Windows/i.test(ua)) return 'Windows Browser';
    if (/Mac/i.test(ua)) return 'macOS Browser';
    return platform.slice(0, 60);
  };

  // Base URL aplikasi (mendukung subfolder XAMPP seperti /absensi)
  const baseMeta = document.querySelector('meta[name="app-base"]');
  window.APP_BASE = baseMeta ? baseMeta.content.replace(/\/$/, '') : '';
  window.appUrl = function (path) {
    return window.APP_BASE + (path.startsWith('/') ? path : '/' + path);
  };

  // Daftarkan Service Worker PWA
  if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
      navigator.serviceWorker.register(window.appUrl('/sw.js')).catch(() => {});
    });
  }

  // Indikator status koneksi global
  function updateOnlineBanner() {
    const el = document.getElementById('offline-banner');
    if (!el) return;
    if (navigator.onLine) {
      el.classList.add('hidden');
    } else {
      el.classList.remove('hidden');
    }
  }

  window.addEventListener('online', updateOnlineBanner);
  window.addEventListener('offline', updateOnlineBanner);
  document.addEventListener('DOMContentLoaded', updateOnlineBanner);

  // ========================================================================
  // PWA: Instalasi ke Perangkat (Android / Desktop Chrome-Edge / iOS Safari)
  // ========================================================================
  const DISMISS_INSTALL_KEY = 'absensi_pwa_install_dismissed';
  let deferredInstallPrompt = null;

  function isStandaloneApp() {
    return window.matchMedia('(display-mode: standalone)').matches
      || window.navigator.standalone === true;
  }

  function isIosSafari() {
    const ua = navigator.userAgent || '';
    return /iPhone|iPad|iPod/i.test(ua) && !/CriOS|FxiOS|EdgiOS/i.test(ua);
  }

  function refreshInstallUI() {
    const installed = isStandaloneApp();
    const canShow = !installed && (deferredInstallPrompt !== null || isIosSafari());
    const dismissed = localStorage.getItem(DISMISS_INSTALL_KEY) === '1';

    document.querySelectorAll('[data-pwa-install-btn]').forEach((el) => {
      if (installed) {
        el.classList.add('hidden');
      } else {
        el.classList.remove('hidden');
      }
    });

    document.querySelectorAll('[data-pwa-installed-badge]').forEach((el) => {
      el.classList.toggle('hidden', !installed);
    });

    const banner = document.getElementById('pwa-install-banner');
    if (banner) {
      banner.classList.toggle('hidden', !canShow || dismissed);
    }
  }

  window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    deferredInstallPrompt = e;
    refreshInstallUI();
  });

  window.addEventListener('appinstalled', () => {
    deferredInstallPrompt = null;
    localStorage.removeItem(DISMISS_INSTALL_KEY);
    refreshInstallUI();
  });

  window.PwaInstall = {
    openIosModal() {
      const m = document.getElementById('ios-install-modal');
      if (m) m.classList.remove('hidden');
    },
    closeIosModal() {
      const m = document.getElementById('ios-install-modal');
      if (m) m.classList.add('hidden');
    },
    dismissBanner() {
      localStorage.setItem(DISMISS_INSTALL_KEY, '1');
      refreshInstallUI();
    },
    async prompt() {
      if (isStandaloneApp()) return;
      if (deferredInstallPrompt) {
        deferredInstallPrompt.prompt();
        try {
          await deferredInstallPrompt.userChoice;
        } catch {}
        deferredInstallPrompt = null;
        refreshInstallUI();
        return;
      }
      // iOS Safari atau browser yang belum memicu beforeinstallprompt → tampilkan panduan singkat
      this.openIosModal();
    },
  };

  // ========================================================================
  // Notifikasi Perangkat (Browser/OS Notification API + Polling Ringan)
  // ========================================================================
  const SEEN_NOTIF_KEY = 'absensi_seen_notif_ids';

  function getSeenIds() {
    try {
      const parsed = JSON.parse(localStorage.getItem(SEEN_NOTIF_KEY) || '[]');
      return Array.isArray(parsed) ? parsed : [];
    } catch {
      return [];
    }
  }

  function saveSeenIds(ids) {
    try {
      localStorage.setItem(SEEN_NOTIF_KEY, JSON.stringify(ids.slice(-50)));
    } catch {}
  }

  async function showDeviceNotification(title, body, link) {
    if (!('Notification' in window) || Notification.permission !== 'granted') return;
    const url = link ? window.appUrl(link) : window.appUrl('/notifications');
    const icon = window.appUrl('/assets/icons/icon.svg');
    const opts = {
      body: body || '',
      icon,
      badge: icon,
      data: { url },
      tag: 'absensi-notif-' + Date.now(),
    };

    try {
      if ('serviceWorker' in navigator) {
        const reg = await navigator.serviceWorker.getRegistration();
        if (reg && reg.showNotification) {
          await reg.showNotification(title, opts);
          return;
        }
      }
    } catch {}

    try {
      const n = new Notification(title, opts);
      n.onclick = () => {
        window.focus();
        window.location.href = url;
        n.close();
      };
    } catch {}
  }

  function updateNotifBadges(unread) {
    document.querySelectorAll('[data-notif-badge]').forEach((el) => {
      if (unread > 0) {
        el.textContent = String(unread);
        el.classList.remove('hidden');
      } else {
        el.classList.add('hidden');
      }
    });
    document.querySelectorAll('[data-notif-dot]').forEach((el) => {
      el.classList.toggle('hidden', unread <= 0);
    });
  }

  function refreshNotifPermissionUI() {
    const supported = 'Notification' in window;
    const perm = supported ? Notification.permission : 'unsupported';

    document.querySelectorAll('[data-notif-perm-status]').forEach((el) => {
      if (!supported) {
        el.textContent = 'Browser ini tidak mendukung notifikasi perangkat.';
      } else if (perm === 'granted') {
        el.textContent = 'Aktif — notifikasi pengajuan & approval akan muncul di perangkat ini.';
      } else if (perm === 'denied') {
        el.textContent = 'Diblokir — aktifkan izin Notifikasi lewat ikon gembok di bilah alamat browser.';
      } else {
        el.textContent = 'Belum aktif — klik tombol di samping agar notifikasi muncul langsung di perangkat.';
      }
    });

    document.querySelectorAll('[data-notif-enable-btn]').forEach((el) => {
      el.classList.toggle('hidden', !supported || perm === 'granted');
    });

    document.querySelectorAll('[data-notif-test-btn]').forEach((el) => {
      el.classList.toggle('hidden', !supported || perm !== 'granted');
    });
  }

  async function pollNotifications(isInitial) {
    if (!navigator.onLine) return;
    if (document.body.dataset.authenticated !== '1') return;

    try {
      const res = await fetch(window.appUrl('/api/notifications/poll'), {
        headers: { 'Accept': 'application/json' },
        credentials: 'same-origin',
      });
      if (!res.ok) return;
      const data = await res.json();
      if (!data || !data.ok) return;

      updateNotifBadges(Number(data.unread || 0));

      const items = Array.isArray(data.items) ? data.items : [];
      const seen = getSeenIds();
      let changed = false;

      for (const item of items) {
        if (!item || !item.id || seen.includes(item.id)) continue;
        seen.push(item.id);
        changed = true;
        // Pada polling awal saat halaman pertama kali dibuka, catat ID yang ada agar tidak spam
        if (!isInitial) {
          await showDeviceNotification(item.title, item.body, item.link);
        }
      }
      if (changed) saveSeenIds(seen);
    } catch {}
  }

  window.DeviceNotify = {
    async requestPermission() {
      if (!('Notification' in window)) {
        alert('Browser ini tidak mendukung notifikasi perangkat.');
        return;
      }
      const perm = await Notification.requestPermission();
      refreshNotifPermissionUI();
      if (perm === 'granted') {
        await showDeviceNotification(
          'Notifikasi Perangkat Aktif',
          'Anda akan menerima pemberitahuan persetujuan, pengajuan, dan info penting langsung di perangkat ini.',
          '/notifications',
        );
      }
    },
    async sendTest() {
      await showDeviceNotification(
        'Tes Notifikasi Berhasil',
        'Notifikasi perangkat untuk aplikasi Absensi sudah berjalan dengan baik.',
        '/notifications',
      );
    },
  };

  document.addEventListener('DOMContentLoaded', () => {
    refreshInstallUI();
    refreshNotifPermissionUI();

    if (document.body.dataset.authenticated === '1') {
      pollNotifications(true);
      setInterval(() => {
        if (document.visibilityState === 'visible') {
          pollNotifications(false);
        }
      }, 30000);
      document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
          pollNotifications(false);
        }
      });
    }
  });
})();
