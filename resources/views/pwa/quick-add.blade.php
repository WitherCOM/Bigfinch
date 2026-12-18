<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ __('New transaction') }}</title>
    <link rel="manifest" href="{{ route('pwa.manifest') }}">
    <meta name="theme-color" content="#f59e0b">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="{{ __('New transaction') }}">
    <link rel="icon" href="{{ asset('icons/icon-192.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('icons/icon-192.png') }}">
    <style>
        :root {
            --bg: #fafafa; --card: #fff; --text: #27272a; --muted: #71717a; --border: #d4d4d8;
            --accent: #f59e0b; --accent-text: #fff; --danger: #dc2626; --ok: #16a34a;
        }
        @media (prefers-color-scheme: dark) {
            :root { --bg: #18181b; --card: #27272a; --text: #f4f4f5; --muted: #a1a1aa; --border: #3f3f46; }
        }
        * { box-sizing: border-box; }
        body {
            margin: 0; background: var(--bg); color: var(--text); font: 16px/1.4 system-ui, sans-serif;
            padding: env(safe-area-inset-top) env(safe-area-inset-right) env(safe-area-inset-bottom) env(safe-area-inset-left);
        }
        main { max-width: 32rem; margin: 0 auto; padding: 1rem; }
        header { display: flex; align-items: center; justify-content: space-between; gap: .5rem; margin-bottom: 1rem; }
        h1 { font-size: 1.25rem; margin: 0; }
        h2 { font-size: 1rem; margin: 1.5rem 0 .5rem; }
        .pill { font-size: .8rem; padding: .2rem .6rem; border-radius: 999px; background: var(--ok); color: #fff; }
        .pill.offline { background: var(--danger); }
        form, .card { background: var(--card); border: 1px solid var(--border); border-radius: .75rem; padding: 1rem; }
        label { display: block; font-size: .85rem; color: var(--muted); margin: .75rem 0 .25rem; }
        label:first-child { margin-top: 0; }
        input, select, button { width: 100%; font: inherit; color: inherit; border-radius: .5rem; min-height: 2.75rem; }
        input, select { background: var(--bg); border: 1px solid var(--border); padding: .5rem .75rem; }
        .row { display: grid; grid-template-columns: 1fr 1fr; gap: .75rem; }
        button.primary { margin-top: 1rem; border: 0; background: var(--accent); color: var(--accent-text); font-weight: 600; }
        button.secondary { background: transparent; border: 1px solid var(--border); }
        .message { margin: .75rem 0 0; font-size: .9rem; color: var(--muted); }
        .message.error { color: var(--danger); }
        .queue-item { display: flex; align-items: center; justify-content: space-between; gap: .5rem; padding: .6rem 0; border-top: 1px solid var(--border); }
        .queue-item:first-child { border-top: 0; }
        .queue-item small { display: block; color: var(--muted); }
        .queue-item small.error { color: var(--danger); }
        .queue-item button { width: auto; padding: .25rem .75rem; min-height: 2rem; }
        .empty { color: var(--muted); margin: 0; }
        a { color: var(--muted); }
    </style>
</head>
<body>
<main>
    <header>
        <h1>{{ __('New transaction') }}</h1>
        <span id="connection" class="pill">{{ __('Online') }}</span>
    </header>

    <form id="transaction-form" autocomplete="off">
        <label for="description">{{ __('Description') }}</label>
        <input id="description" name="description" type="text" maxlength="255" required>

        <div class="row">
            <div>
                <label for="value">{{ __('Value') }}</label>
                <input id="value" name="value" type="number" inputmode="decimal" step="any" min="0" required>
            </div>
            <div>
                <label for="currency_id">{{ __('Currency') }}</label>
                <select id="currency_id" name="currency_id" required>
                    @foreach ($currencies as $currency)
                        <option value="{{ $currency->id }}" @selected($currency->id === $defaultCurrencyId)>{{ $currency->iso_code }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="row">
            <div>
                <label for="direction">{{ __('Direction') }}</label>
                <select id="direction" name="direction" required>
                    @foreach ($directions as $direction)
                        <option value="{{ $direction['value'] }}" @selected($direction['value'] === 'expense')>{{ $direction['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="category_id">{{ __('Category') }}</label>
                <select id="category_id" name="category_id">
                    <option value="">—</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}">{{ $category->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <label for="date">{{ __('Date') }}</label>
        <input id="date" name="date" type="datetime-local" required>

        <label for="merchant">{{ __('Merchant') }}</label>
        <input id="merchant" name="merchant" type="text" maxlength="255">

        <label for="tags">{{ __('Tags') }} <span>({{ __('comma separated') }})</span></label>
        <input id="tags" name="tags" type="text">

        <button type="submit" class="primary">{{ __('Save') }}</button>
        <p id="message" class="message" role="status"></p>
    </form>

    <h2>{{ __('Waiting to sync') }} <span id="queue-count"></span></h2>
    <div class="card">
        <div id="queue"></div>
        <p id="queue-empty" class="empty">{{ __('Everything is synced.') }}</p>
        <button id="sync-now" type="button" class="secondary" hidden>{{ __('Sync now') }}</button>
    </div>

    <p class="message"><a href="{{ url('/') }}">{{ __('Open full app') }}</a></p>
</main>

<script>
    window.quickAdd = {
        storeUrl: @json(route('quick-add.store')),
        tokenUrl: @json(route('quick-add.token')),
        pageUrl: @json(route('quick-add', absolute: false)),
        loginUrl: @json(route('filament.app.auth.login')),
        serviceWorkerUrl: @json(asset('sw.js')),
        cacheName: 'bigfinch-pwa-v3',
        text: {
            saved: @json(__('Saved. It will sync automatically.')),
            savedOffline: @json(__('Saved on this device. It will sync when you are back online.')),
            online: @json(__('Online')),
            offline: @json(__('Offline')),
            syncFailed: @json(__('Could not sync, will retry.')),
            loginRequired: @json(__('Your session expired. Log in again to sync.')),
            remove: @json(__('Remove')),
            pending: @json(__('Pending')),
        },
    };
</script>
<script src="{{ asset('js/quick-add-queue.js') }}" defer></script>
<script src="{{ asset('js/quick-add.js') }}" defer></script>
</body>
</html>
