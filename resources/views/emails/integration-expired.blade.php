<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
</head>
<body>
    <p>Hello,</p>

    <p>
        Your integration <strong>{{ $integration->name }}</strong>
        @if ($integration->institution_name)
            ({{ $integration->institution_name }})
        @endif
        expired on <strong>{{ $integration->expires_at->format('d M Y H:i') }}</strong>.
    </p>

    <p>Transactions will no longer be synchronized until you renew the integration.</p>

    <p>
        <a href="{{ url('/') }}">Open Bigfinch</a>
    </p>
</body>
</html>
