/**
 * Offline transaction queue shared by the quick-add page (window) and the service worker (importScripts).
 * Transactions are stored in IndexedDB first and uploaded later; the server is idempotent on common_id.
 */
(() => {
    const DB_NAME = 'bigfinch-quick-add';
    const STORE = 'queue';
    const LOCK_NAME = 'bigfinch-quick-add-sync';

    const openDb = () => new Promise((resolve, reject) => {
        const request = indexedDB.open(DB_NAME, 1);
        request.onupgradeneeded = () => request.result.createObjectStore(STORE, { keyPath: 'common_id' });
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });

    const withStore = async (mode, callback) => {
        const db = await openDb();

        return new Promise((resolve, reject) => {
            const transaction = db.transaction(STORE, mode);
            const result = callback(transaction.objectStore(STORE));
            transaction.oncomplete = () => {
                db.close();
                resolve(result.result);
            };
            transaction.onerror = () => reject(transaction.error);
        });
    };

    const allItems = async () => (await withStore('readonly', (store) => store.getAll())).sort((a, b) => a.created_at - b.created_at);
    const putItem = (item) => withStore('readwrite', (store) => store.put(item));
    const deleteItem = (id) => withStore('readwrite', (store) => store.delete(id));

    const fetchToken = async (tokenUrl) => {
        const response = await fetch(tokenUrl, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
            redirect: 'manual',
        });

        if (response.type === 'opaqueredirect' || response.status === 401 || response.status === 403) {
            return null;
        }

        if (!response.ok) {
            throw new Error(`Token request failed with ${response.status}`);
        }

        return (await response.json()).token;
    };

    /**
     * Uploads every pending item. Resolves with one of:
     * 'idle' (nothing to send), 'synced', 'login' (session expired), 'failed' (retry later).
     */
    const upload = async ({ storeUrl, tokenUrl }) => {
        const pending = (await allItems()).filter((item) => !item.error);

        if (pending.length === 0) {
            return 'idle';
        }

        try {
            const token = await fetchToken(tokenUrl);

            if (!token) {
                return 'login';
            }

            for (const item of pending) {
                const response = await fetch(storeUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': token,
                    },
                    body: JSON.stringify(item.payload),
                });

                if (response.ok) {
                    await deleteItem(item.common_id);
                } else if (response.status === 422) {
                    const body = await response.json();
                    await putItem({
                        ...item,
                        error: Object.values(body.errors || {}).flat().join(' ') || body.message || 'Invalid',
                    });
                } else if (response.status === 401 || response.status === 419) {
                    return 'login';
                } else {
                    return 'failed';
                }
            }

            return 'synced';
        } catch (error) {
            return 'failed';
        }
    };

    /** Serialises syncs across tabs and the service worker so one queue is never uploaded twice at once. */
    const sync = (config) => {
        if (typeof navigator !== 'undefined' && navigator.locks) {
            return navigator.locks.request(LOCK_NAME, () => upload(config));
        }

        return upload(config);
    };

    self.QuickAddQueue = { allItems, putItem, deleteItem, sync };
})();
