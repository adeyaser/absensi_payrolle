/**
 * Antrean absensi offline di IndexedDB (`pendingAttendances`) — agen.md §6.5.
 * Saat koneksi kembali, item dikirim ke /api/attendance/check dengan flag offline_queued=true.
 */
window.OfflineAttendanceQueue = (function () {
  const DB_NAME = 'absensi_offline_db';
  const STORE = 'pendingAttendances';

  function openDb() {
    return new Promise((resolve, reject) => {
      const req = indexedDB.open(DB_NAME, 1);
      req.onupgradeneeded = () => {
        if (!req.result.objectStoreNames.contains(STORE)) {
          req.result.createObjectStore(STORE, { keyPath: 'id', autoIncrement: true });
        }
      };
      req.onsuccess = () => resolve(req.result);
      req.onerror = () => reject(req.error);
    });
  }

  async function enqueue(payload) {
    const db = await openDb();
    return new Promise((resolve, reject) => {
      const tx = db.transaction(STORE, 'readwrite');
      const req = tx.objectStore(STORE).add({
        payload,
        queuedAt: new Date().toISOString(),
      });
      req.onsuccess = () => resolve(req.result);
      req.onerror = () => reject(req.error);
    });
  }

  async function list() {
    const db = await openDb();
    return new Promise((resolve, reject) => {
      const tx = db.transaction(STORE, 'readonly');
      const req = tx.objectStore(STORE).getAll();
      req.onsuccess = () => resolve(req.result || []);
      req.onerror = () => reject(req.error);
    });
  }

  async function remove(id) {
    const db = await openDb();
    return new Promise((resolve, reject) => {
      const tx = db.transaction(STORE, 'readwrite');
      tx.objectStore(STORE).delete(id);
      tx.oncomplete = () => resolve();
      tx.onerror = () => reject(tx.error);
    });
  }

  async function syncAll(csrfToken) {
    if (!navigator.onLine) return { synced: 0, failed: 0 };
    const items = await list();
    let synced = 0;
    let failed = 0;

    for (const item of items) {
      try {
        const endpoint = typeof window.appUrl === 'function' ? window.appUrl('/api/attendance/check') : '/api/attendance/check';
        const res = await fetch(endpoint, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
          },
          body: JSON.stringify({ ...item.payload, offline_queued: true }),
        });

        // 2xx atau 409 (sudah tercatat sebelumnya) dianggap selesai agar tidak terjebak di antrean.
        if (res.ok || res.status === 409) {
          await remove(item.id);
          synced++;
        } else {
          failed++;
        }
      } catch {
        failed++;
      }
    }

    return { synced, failed };
  }

  return { enqueue, list, remove, syncAll };
})();
