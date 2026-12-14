/**
 * MediKin IndexedDB Offline-First Local Storage
 * Stores patients, medications, schedules, occurrences, activities, caregivers,
 * inventory, settings, and a pending synchronization queue with idempotency UUIDs.
 */
(function (global) {
  const DB_NAME = 'medikin_offline_db';
  const DB_VERSION = 1;
  const STORES = [
    'patients',
    'medications',
    'schedules',
    'occurrences',
    'activities',
    'caregivers',
    'inventory',
    'settings',
    'syncQueue'
  ];

  let dbPromise = null;

  function openDb() {
    if (dbPromise) return dbPromise;
    dbPromise = new Promise((resolve, reject) => {
      if (!('indexedDB' in global)) {
        reject(new Error('IndexedDB not supported'));
        return;
      }
      const req = indexedDB.open(DB_NAME, DB_VERSION);
      req.onupgradeneeded = (e) => {
        const db = e.target.result;
        STORES.forEach((name) => {
          if (!db.objectStoreNames.contains(name)) {
            const keyPath = name === 'syncQueue' ? 'operation_id' : 'id';
            db.createObjectStore(name, { keyPath });
          }
        });
      };
      req.onsuccess = () => resolve(req.result);
      req.onerror = () => reject(req.error);
    });
    return dbPromise;
  }

  async function getAll(storeName) {
    try {
      const db = await openDb();
      return await new Promise((resolve, reject) => {
        const tx = db.transaction(storeName, 'readonly');
        const req = tx.objectStore(storeName).getAll();
        req.onsuccess = () => resolve(req.result || []);
        req.onerror = () => reject(req.error);
      });
    } catch {
      return [];
    }
  }

  async function putMany(storeName, items) {
    if (!Array.isArray(items)) return;
    try {
      const db = await openDb();
      await new Promise((resolve, reject) => {
        const tx = db.transaction(storeName, 'readwrite');
        const store = tx.objectStore(storeName);
        items.forEach((item) => {
          if (item && (item.id !== undefined || item.operation_id !== undefined)) {
            store.put(item);
          }
        });
        tx.oncomplete = () => resolve();
        tx.onerror = () => reject(tx.error);
      });
    } catch {
      // Ignore storage quota errors gracefully
    }
  }

  async function replaceAll(storeName, items) {
    if (!Array.isArray(items)) return;
    try {
      const db = await openDb();
      await new Promise((resolve, reject) => {
        const tx = db.transaction(storeName, 'readwrite');
        const store = tx.objectStore(storeName);
        store.clear();
        items.forEach((item) => {
          if (item && item.id !== undefined) store.put(item);
        });
        tx.oncomplete = () => resolve();
        tx.onerror = () => reject(tx.error);
      });
    } catch {
      // Ignore
    }
  }

  async function enqueueSync(entity, action, payload) {
    const op = {
      operation_id: (crypto && crypto.randomUUID) ? crypto.randomUUID() : 'op-' + Date.now() + '-' + Math.random().toString(16).slice(2),
      entity,
      action,
      payload,
      created_at: new Date().toISOString(),
      unsynced: true
    };
    await putMany('syncQueue', [op]);
    return op;
  }

  async function removeSyncOp(operationId) {
    try {
      const db = await openDb();
      await new Promise((resolve, reject) => {
        const tx = db.transaction('syncQueue', 'readwrite');
        tx.objectStore('syncQueue').delete(operationId);
        tx.oncomplete = () => resolve();
        tx.onerror = () => reject(tx.error);
      });
    } catch {
      // Ignore
    }
  }

  global.MediKinDB = {
    getAll,
    putMany,
    replaceAll,
    enqueueSync,
    removeSyncOp
  };
})(window);
