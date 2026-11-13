(() => {
    const config = window.quickAdd;
    const DB_NAME = 'bigfinch-quick-add';
    const STORE = 'queue';

    const form = document.getElementById('transaction-form');
    const messageEl = document.getElementById('message');
    const queueEl = document.getElementById('queue');
    const queueEmptyEl = document.getElementById('queue-empty');
    const queueCountEl = document.getElementById('queue-count');
    const syncNowButton = document.getElementById('sync-now');
    const connectionEl = document.getElementById('connection');

    let syncing = false;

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
            transaction.oncomplete = () => resolve(result.result);
            transaction.onerror = () => reject(transaction.error);
        });
    };

    const allItems = async () => (await withStore('readonly', (store) => store.getAll())).sort((a, b) => a.created_at - b.created_at);
    const putItem = (item) => withStore('readwrite', (store) => store.put(item));
    const deleteItem = (id) => withStore('readwrite', (store) => store.delete(id));

    const setMessage = (text, isError = false) => {
        messageEl.textContent = text;
        messageEl.classList.toggle('error', isError);
    };

    const setConnection = () => {
        const online = navigator.onLine;
        connectionEl.textContent = online ? config.text.online : config.text.offline;
        connectionEl.classList.toggle('offline', !online);
    };

    const localDateTimeValue = (date = new Date()) => {
        const local = new Date(date.getTime() - date.getTimezoneOffset() * 60000);

        return local.toISOString().slice(0, 16);
    };

    const resetForm = () => {
        form.elements.description.value = '';
        form.elements.value.value = '';
        form.elements.merchant.value = '';
        form.elements.tags.value = '';
        form.elements.date.value = localDateTimeValue();
        form.elements.description.focus();
    };

    const renderQueue = async () => {
        const items = await allItems();

        queueEl.replaceChildren(...items.map((item) => {
            const row = document.createElement('div');
            row.className = 'queue-item';

            const info = document.createElement('div');
            const title = document.createElement('span');
            title.textContent = `${item.payload.description} — ${item.payload.value}`;
            const status = document.createElement('small');
            status.textContent = item.error || config.text.pending;
            status.classList.toggle('error', Boolean(item.error));
            info.append(title, status);

            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'secondary';
            remove.textContent = config.text.remove;
            remove.addEventListener('click', async () => {
                await deleteItem(item.common_id);
                renderQueue();
            });

            row.append(info, remove);

            return row;
        }));

        queueEmptyEl.hidden = items.length > 0;
        syncNowButton.hidden = items.length === 0;
        queueCountEl.textContent = items.length ? `(${items.length})` : '';
    };

    const fetchToken = async () => {
        const response = await fetch(config.tokenUrl, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
            redirect: 'manual',
        });

        if (response.type === 'opaqueredirect' || response.status === 401 || response.status === 403) {
            return null;
        }

        return (await response.json()).token;
    };

    const loginRequired = () => {
        const link = document.createElement('a');
        link.href = config.loginUrl;
        link.textContent = config.text.loginRequired;
        messageEl.classList.add('error');
        messageEl.replaceChildren(link);
    };

    const sync = async () => {
        if (syncing || !navigator.onLine) {
            return;
        }

        const pending = (await allItems()).filter((item) => !item.error);

        if (pending.length === 0) {
            return;
        }

        syncing = true;

        try {
            const token = await fetchToken();

            if (!token) {
                loginRequired();

                return;
            }

            for (const item of pending) {
                const response = await fetch(config.storeUrl, {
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
                    item.error = Object.values(body.errors || {}).flat().join(' ') || body.message;
                    await putItem(item);
                } else if (response.status === 401 || response.status === 419) {
                    loginRequired();
                    break;
                } else {
                    setMessage(config.text.syncFailed, true);
                    break;
                }
            }
        } catch (error) {
            setMessage(config.text.syncFailed, true);
        } finally {
            syncing = false;
            renderQueue();
        }
    };

    form.addEventListener('submit', async (event) => {
        event.preventDefault();

        const tags = form.elements.tags.value.split(',').map((tag) => tag.trim()).filter(Boolean);
        const payload = {
            common_id: crypto.randomUUID(),
            description: form.elements.description.value.trim(),
            value: form.elements.value.value,
            currency_id: form.elements.currency_id.value,
            direction: form.elements.direction.value,
            category_id: form.elements.category_id.value || null,
            date: new Date(form.elements.date.value).toISOString(),
            merchant: form.elements.merchant.value.trim() || null,
            tags,
        };

        await putItem({ common_id: payload.common_id, payload, created_at: Date.now(), error: null });
        setMessage(navigator.onLine ? config.text.saved : config.text.savedOffline);
        resetForm();
        await renderQueue();
        sync();
    });

    syncNowButton.addEventListener('click', async () => {
        const items = await allItems();
        await Promise.all(items.filter((item) => item.error).map((item) => putItem({ ...item, error: null })));
        sync();
    });

    window.addEventListener('online', () => {
        setConnection();
        sync();
    });
    window.addEventListener('offline', setConnection);
    document.addEventListener('visibilitychange', () => document.visibilityState === 'visible' && sync());
    setInterval(sync, 30000);

    const cachePage = async () => {
        if (!('caches' in window) || !navigator.onLine) {
            return;
        }

        const response = await fetch(config.pageUrl, { credentials: 'same-origin', redirect: 'manual' });

        if (response.ok) {
            (await caches.open(config.cacheName)).put(config.pageUrl, response);
        }
    };

    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register(config.serviceWorkerUrl, { scope: '/' })
            .then(() => navigator.serviceWorker.ready)
            .then(cachePage)
            .catch(() => {});
    }

    form.elements.date.value = localDateTimeValue();
    setConnection();
    renderQueue().then(sync);
})();
