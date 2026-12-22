(() => {
    const config = window.quickAdd;
    const queue = window.QuickAddQueue;
    const SYNC_TAG = 'quick-add-sync';

    const form = document.getElementById('transaction-form');
    const messageEl = document.getElementById('message');
    const queueEl = document.getElementById('queue');
    const queueEmptyEl = document.getElementById('queue-empty');
    const queueCountEl = document.getElementById('queue-count');
    const syncNowButton = document.getElementById('sync-now');
    const connectionEl = document.getElementById('connection');
    const detailsEl = document.getElementById('details');
    const addDetailButton = document.getElementById('add-detail');

    let syncing = false;

    const { allItems, putItem, deleteItem } = queue;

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

    const addDetailRow = () => {
        const row = document.createElement('div');
        row.className = 'detail-row';

        const name = document.createElement('input');
        name.type = 'text';
        name.maxLength = 255;
        name.placeholder = config.text.detailName;
        name.className = 'detail-name';

        const value = document.createElement('input');
        value.type = 'number';
        value.inputMode = 'decimal';
        value.step = 'any';
        value.min = '0';
        value.placeholder = config.text.detailValue;
        value.className = 'detail-value';

        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'secondary';
        remove.textContent = '×';
        remove.setAttribute('aria-label', config.text.remove);
        remove.addEventListener('click', () => row.remove());

        row.append(name, value, remove);
        detailsEl.append(row);
        name.focus();
    };

    /** Rows with both fields empty are ignored; half filled rows are kept so the server/browser can flag them. */
    const collectDetails = () => [...detailsEl.querySelectorAll('.detail-row')]
        .map((row) => ({
            name: row.querySelector('.detail-name').value.trim(),
            value: row.querySelector('.detail-value').value,
        }))
        .filter((detail) => detail.name !== '' || detail.value !== '');

    const resetForm = () => {
        detailsEl.replaceChildren();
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

        syncing = true;

        try {
            const status = await queue.sync(config);

            if (status === 'login') {
                loginRequired();
            } else if (status === 'failed') {
                setMessage(config.text.syncFailed, true);
            }
        } finally {
            syncing = false;
            renderQueue();
        }
    };

    /** Ask the browser to upload the queue even if the page is closed or the connection drops mid-way. */
    const registerBackgroundSync = async () => {
        if (!('serviceWorker' in navigator)) {
            return;
        }

        try {
            const registration = await navigator.serviceWorker.ready;

            if ('sync' in registration) {
                await registration.sync.register(SYNC_TAG);
            }
        } catch (error) {
            // Background Sync is unsupported or blocked; the online/interval triggers still sync while the page is open.
        }
    };

    /** Applies fields guessed by the receipt scan (see quick-add-ocr.js); only fields that were found are touched. */
    document.addEventListener('quick-add:prefill', (event) => {
        const fields = event.detail;
        const setValue = (name, value) => {
            form.elements[name].value = value;
            form.elements[name].dispatchEvent(new Event('input', { bubbles: true }));
        };

        if (fields.merchant) {
            setValue('merchant', fields.merchant);
            setValue('description', fields.merchant);
        }

        if (fields.value !== null) {
            setValue('value', String(fields.value));
        }

        const currency = [...form.elements.currency_id.options].find((option) => option.textContent.trim() === fields.currency);

        if (currency) {
            setValue('currency_id', currency.value);
        }

        if (fields.categoryId) {
            setValue('category_id', fields.categoryId);
        }

        if (fields.date) {
            const time = fields.time || localDateTimeValue().slice(11);
            setValue('date', `${fields.date}T${time}`);
        }

        if (fields.items.length) {
            detailsEl.replaceChildren();
            fields.items.forEach((item) => {
                addDetailRow();
                const row = detailsEl.lastElementChild;
                row.querySelector('.detail-name').value = item.name;
                row.querySelector('.detail-value').value = String(item.value);
            });
        }
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();

        const tags = form.elements.tags.value.split(',').map((tag) => tag.trim()).filter(Boolean);
        const details = collectDetails();
        const detailsTotal = Math.round(details.reduce((sum, detail) => sum + Number(detail.value || 0), 0) * 100) / 100;

        if (details.some((detail) => detail.name === '' || detail.value === '')) {
            return setMessage(config.text.detailsIncomplete, true);
        }

        if (detailsTotal > Math.round(Number(form.elements.value.value) * 100) / 100) {
            return setMessage(config.text.detailsTooHigh, true);
        }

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
            transaction_details: details.length ? details : null,
        };

        await putItem({ common_id: payload.common_id, payload, created_at: Date.now(), error: null });
        setMessage(navigator.onLine ? config.text.saved : config.text.savedOffline);
        resetForm();
        await renderQueue();
        registerBackgroundSync();
        sync();
    });

    addDetailButton.addEventListener('click', addDetailRow);

    syncNowButton.addEventListener('click', async () => {
        const items = await allItems();
        await Promise.all(items.filter((item) => item.error).map((item) => putItem({ ...item, error: null })));
        registerBackgroundSync();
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
        navigator.serviceWorker.addEventListener('message', (event) => {
            if (event.data && event.data.type === 'quick-add-synced') {
                renderQueue();
            }
        });

        navigator.serviceWorker.register(config.serviceWorkerUrl, { scope: '/' })
            .then(() => navigator.serviceWorker.ready)
            .then(cachePage)
            .catch(() => {});
    }

    form.elements.date.value = localDateTimeValue();
    setConnection();
    renderQueue().then(sync);
})();
