/**
 * Heuristic receipt text parser (Hungarian and English receipts) used by the quick-add OCR.
 * Pure functions only: text in, guessed form fields out. Anything that cannot be found is left out.
 */
(() => {
    const strip = (text) => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

    const AMOUNT = /-?\d{1,3}(?:[ \u00a0.]\d{3})+(?:[.,]\d{1,2})?(?!\d)|-?\d+(?:[.,]\d{1,2})?(?!\d)/g;
    const TOTAL_KEYWORDS = /\b(osszesen|fizetendo|vegosszeg|total|grand total|amount due|balance due|to pay)\b/;
    const NOT_TOTAL = /(subtotal|reszosszeg|afa|vat|tax|netto|kedvezmeny|discount|visszaj|change)/;
    const ITEM_SKIP = /(osszesen|fizetendo|vegosszeg|total|subtotal|afa|vat|tax|netto|brutto|kerekites|rounding|kedvezmeny|discount|visszaj|change|keszpenz|cash|kartya|card|nyugta|szamla|receipt|invoice|adoszam|datum|date|kassza|penztar|utca|\but\b|\bter\b|krt|korut|budapest|street|tel[:.]|www|http|@|%)/;
    const HEADER_SKIP = /(nyugta|szamla|adoszam|ado szam|tax|vat|receipt|invoice|tel[:.]|www|http|@|\bkft\b.*adosz|cim|address)/;
    const CURRENCY_SYMBOLS = { '€': 'EUR', '$': 'USD', '£': 'GBP', ft: 'HUF' };

    /** "12 345", "1.234,50", "1,234.50", "3,5", "1.234" -> Number, or null. */
    const parseAmount = (raw) => {
        let text = raw.replace(/[\s\u00a0]/g, '');
        const negative = text.startsWith('-');
        text = text.replace('-', '');
        const lastComma = text.lastIndexOf(',');
        const lastDot = text.lastIndexOf('.');

        if (lastComma !== -1 && lastDot !== -1) {
            const decimal = lastComma > lastDot ? ',' : '.';
            const thousands = decimal === ',' ? /\./g : /,/g;
            text = text.replace(thousands, '').replace(decimal, '.');
        } else if (lastComma !== -1 || lastDot !== -1) {
            const separator = lastComma !== -1 ? ',' : '.';
            const parts = text.split(separator);
            const looksLikeThousands = parts.length > 2 || (parts[1].length === 3 && parts[0].length <= 3);
            text = looksLikeThousands ? parts.join('') : `${parts[0]}.${parts[1]}`;
        }

        const number = Number(text);

        return Number.isFinite(number) ? (negative ? -number : number) : null;
    };

    /** Removes date, time and "2 x 329" quantity parts so their digits are not read as amounts. */
    const withoutDates = (line) => line
        .replace(/\d{4}[.\-/ ]\s?\d{1,2}[.\-/ ]\s?\d{1,2}\.?/g, ' ')
        .replace(/\d{1,2}[.\-/]\d{1,2}[.\-/]\d{2,4}\.?/g, ' ')
        .replace(/\d{1,2}:\d{2}(?::\d{2})?/g, ' ')
        .replace(/\d+\s*(?:x|×|db|pcs)\s*\d+(?:[.,]\d{1,2})?(?!\d)/gi, ' ');

    const amountsIn = (line) => (withoutDates(line).match(AMOUNT) || [])
        .map(parseAmount)
        .filter((amount) => amount !== null);

    const findTotal = (lines) => {
        const candidates = [];

        lines.forEach((line, index) => {
            const plain = strip(line);

            if (!TOTAL_KEYWORDS.test(plain) || NOT_TOTAL.test(plain)) {
                return;
            }

            let amounts = amountsIn(line);

            if (amounts.length === 0 && lines[index + 1]) {
                amounts = amountsIn(lines[index + 1]);
            }

            if (amounts.length) {
                candidates.push({ index, amount: amounts[amounts.length - 1] });
            }
        });

        if (candidates.length) {
            return candidates.reduce((best, current) => (current.amount > best.amount ? current : best));
        }

        const all = lines.flatMap((line, index) => {
            const plain = strip(line);

            return NOT_TOTAL.test(plain) || plain.includes('%')
                ? []
                : amountsIn(line).map((amount) => ({ index, amount }));
        });

        return all.length ? all.reduce((best, current) => (current.amount > best.amount ? current : best)) : null;
    };

    const findCurrency = (text, isoCodes) => {
        const counts = new Map();
        const count = (iso) => isoCodes.includes(iso) && counts.set(iso, (counts.get(iso) || 0) + 1);

        isoCodes.forEach((iso) => {
            (text.match(new RegExp(`\\b${iso}\\b`, 'gi')) || []).forEach(() => count(iso));
        });
        (text.match(/\d\s*ft\b|\bft\b/gi) || []).forEach(() => count(CURRENCY_SYMBOLS.ft));
        (text.match(/[€$£]/g) || []).forEach((symbol) => count(CURRENCY_SYMBOLS[symbol]));

        return [...counts.entries()].sort((a, b) => b[1] - a[1])[0]?.[0] ?? null;
    };

    const isValidDate = (year, month, day, now) => {
        const date = new Date(year, month - 1, day);

        return year >= 2000
            && date.getFullYear() === year && date.getMonth() === month - 1 && date.getDate() === day
            && date.getTime() <= now.getTime() + 86400000;
    };

    const findDate = (lines, now) => {
        for (const line of lines) {
            let year; let month; let day;
            let match = line.match(/(\d{4})[.\-/ ]\s?(\d{1,2})[.\-/ ]\s?(\d{1,2})(?!\d)/);

            if (match) {
                [year, month, day] = [Number(match[1]), Number(match[2]), Number(match[3])];
            } else if ((match = line.match(/(?:^|\D)(\d{1,2})[.\-/](\d{1,2})[.\-/](\d{4})(?!\d)/))) {
                const [first, second] = [Number(match[1]), Number(match[2])];
                [year, month, day] = second > 12 && first <= 12 ? [Number(match[3]), first, second] : [Number(match[3]), second, first];
            }

            if (match && isValidDate(year, month, day, now)) {
                const time = line.match(/(?:^|\D)([01]?\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?(?!\d)/)
                    || lines.join('\n').match(/(?:^|\D)([01]?\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?(?!\d)/);
                const pad = (number) => String(number).padStart(2, '0');

                return {
                    date: `${year}-${pad(month)}-${pad(day)}`,
                    time: time ? `${pad(Number(time[1]))}:${time[2]}` : null,
                };
            }
        }

        return null;
    };

    const findMerchant = (lines) => {
        for (const line of lines.slice(0, 8)) {
            const plain = strip(line);
            const letters = (plain.match(/[a-z]/g) || []).length;
            const digits = (plain.match(/\d/g) || []).length;

            if (letters >= 3 && digits <= letters * 0.3 && !HEADER_SKIP.test(plain) && !TOTAL_KEYWORDS.test(plain)) {
                return line.replace(/^[^\p{L}\p{N}]+|[^\p{L}\p{N}.)]+$/gu, '').slice(0, 100);
            }
        }

        return null;
    };

    const findCategory = (text, categories) => {
        const plain = strip(text);
        const matches = categories.filter((category) => category.name.length >= 4 && plain.includes(strip(category.name)));

        return matches.length === 1 ? matches[0].id : null;
    };

    /** Item lines above the total line: "Name   1 234" -> {name, value}. */
    const findItems = (lines, totalIndex, total) => {
        const end = totalIndex === null ? lines.length : totalIndex;
        const items = [];

        for (const line of lines.slice(0, end)) {
            const plain = strip(line);

            if (ITEM_SKIP.test(plain)) {
                continue;
            }

            const amounts = amountsIn(line);
            const name = line
                .replace(/\s+\d+\s*(?:x|db|pcs)\s*[\d .,]+\s*(?:ft)?\s*[\d .,]*\s*$/i, '')
                .replace(/[\s\d.,\-:*]+(?:ft|huf|eur|usd|gbp)?\s*[*a-z]?$/i, '')
                .trim();

            if (amounts.length && (name.match(/\p{L}/gu) || []).length >= 2 && amounts[amounts.length - 1] > 0) {
                items.push({ name: name.slice(0, 255), value: amounts[amounts.length - 1] });
            }
        }

        const sum = Math.round(items.reduce((carry, item) => carry + item.value, 0) * 100) / 100;

        return items.length >= 2 && (total === null || sum <= total + 0.005) ? items : [];
    };

    /**
     * @param {string} text OCR output
     * @param {{currencies?: string[], categories?: {id: string, name: string}[], now?: Date}} context
     */
    const parse = (text, { currencies = [], categories = [], now = new Date() } = {}) => {
        const lines = text.split(/\r?\n/).map((line) => line.trim()).filter(Boolean);
        const total = findTotal(lines);
        const date = findDate(lines, now);

        return {
            merchant: findMerchant(lines),
            value: total ? total.amount : null,
            currency: findCurrency(text, currencies),
            date: date ? date.date : null,
            time: date ? date.time : null,
            categoryId: findCategory(text, categories),
            items: findItems(lines, total ? total.index : null, total ? total.amount : null),
        };
    };

    self.ReceiptParser = { parse, parseAmount };
})();
