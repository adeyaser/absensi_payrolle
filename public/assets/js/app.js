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
})();
