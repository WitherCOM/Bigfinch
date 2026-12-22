/**
 * Client side receipt scanning for the quick-add form: camera or image file -> Tesseract.js (WASM, runs in the
 * browser, nothing is uploaded) -> ReceiptParser -> a `quick-add:prefill` event that quick-add.js applies to the form.
 */
(() => {
    const config = window.quickAdd;
    const scanEl = document.getElementById('scan');

    if (!config || !scanEl || !window.Tesseract || !window.ReceiptParser) {
        return;
    }

    const LANGUAGE_KEY = 'bigfinch-quick-add-ocr-languages';
    const MAX_SIDE = 2000;
    const form = document.getElementById('transaction-form');
    const statusEl = document.getElementById('scan-status');
    const textEl = document.getElementById('scan-text');
    const checkboxes = [...document.querySelectorAll('#scan-languages input[type=checkbox]')];
    const inputs = [document.getElementById('scan-camera'), document.getElementById('scan-file')];

    let worker = null;
    let workerLanguages = '';
    let busy = false;

    const setStatus = (text, isError = false) => {
        statusEl.textContent = text;
        statusEl.classList.toggle('error', isError);
    };

    const selectedLanguages = () => checkboxes.filter((box) => box.checked).map((box) => box.value);

    const restoreLanguages = () => {
        const available = config.ocr.languages.map((language) => language.code);
        let saved = [];

        try {
            saved = JSON.parse(localStorage.getItem(LANGUAGE_KEY)) || [];
        } catch (error) {
            saved = [];
        }

        let chosen = saved.filter((code) => available.includes(code));

        if (chosen.length === 0) {
            chosen = config.ocr.defaultLanguages.filter((code) => available.includes(code));
        }

        if (chosen.length === 0) {
            chosen = available.slice(0, 1);
        }

        checkboxes.forEach((box) => {
            box.checked = chosen.includes(box.value);
        });
    };

    checkboxes.forEach((box) => box.addEventListener('change', () => {
        localStorage.setItem(LANGUAGE_KEY, JSON.stringify(selectedLanguages()));
    }));

    const getWorker = async (languages) => {
        const key = languages.join('+');

        if (worker && workerLanguages === key) {
            return worker;
        }

        if (worker) {
            await worker.terminate();
            worker = null;
        }

        setStatus(config.text.ocrLoading);
        worker = await Tesseract.createWorker(key, Tesseract.OEM.LSTM_ONLY, {
            workerPath: `${config.ocr.basePath}/worker.min.js`,
            corePath: `${config.ocr.basePath}/core`,
            langPath: `${config.ocr.basePath}/lang`,
            workerBlobURL: false,
            logger: (message) => {
                if (message.status === 'recognizing text') {
                    setStatus(`${config.text.ocrReading} ${Math.round(message.progress * 100)}%`);
                }
            },
        });
        workerLanguages = key;

        return worker;
    };

    /** Downscales big camera photos, respects EXIF rotation and converts to grayscale for faster, cleaner OCR. */
    const prepareImage = async (file) => {
        const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);

        const context = canvas.getContext('2d');
        context.filter = 'grayscale(1) contrast(1.2)';
        context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        bitmap.close();

        return new Promise((resolve) => canvas.toBlob(resolve, 'image/png'));
    };

    const parseText = (text) => ReceiptParser.parse(text, {
        currencies: [...form.elements.currency_id.options].map((option) => option.textContent.trim()),
        categories: [...form.elements.category_id.options]
            .filter((option) => option.value)
            .map((option) => ({ id: option.value, name: option.textContent.trim() })),
    });

    const scan = async (file) => {
        if (busy || !file) {
            return;
        }

        const languages = selectedLanguages();

        if (languages.length === 0) {
            setStatus(config.text.ocrNoLanguage, true);

            return;
        }

        busy = true;
        scanEl.setAttribute('aria-busy', 'true');

        try {
            const image = await prepareImage(file);
            const ocr = await getWorker(languages);
            setStatus(config.text.ocrReading);
            const { data } = await ocr.recognize(image);

            textEl.hidden = false;
            textEl.querySelector('pre').textContent = data.text;

            const fields = parseText(data.text);
            const found = fields.value !== null || fields.date || fields.merchant || fields.items.length;

            if (!found) {
                setStatus(config.text.ocrNothing, true);

                return;
            }

            document.dispatchEvent(new CustomEvent('quick-add:prefill', { detail: fields }));
            setStatus(config.text.ocrFilled);
        } catch (error) {
            setStatus(config.text.ocrFailed, true);
        } finally {
            busy = false;
            scanEl.removeAttribute('aria-busy');
        }
    };

    inputs.forEach((input) => input.addEventListener('change', () => {
        scan(input.files[0]);
        input.value = '';
    }));

    restoreLanguages();
})();
