<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $mode === 'setup' ? 'Set up two-factor authentication' : 'Verify your sign-in' }} | {{ config('app.name') }}</title>
    <style>
        :root { color-scheme: light; font-family: 'DM Sans', 'Segoe UI', sans-serif; color: #172b25; background: #f5f4ed; }
        * { box-sizing: border-box; }
        body { align-items: center; display: flex; justify-content: center; margin: 0; min-height: 100vh; padding: 24px; }
        main { background: #fff; border: 1px solid #dce2dc; border-radius: 12px; max-width: 470px; padding: 34px; width: 100%; }
        h1 { font-family: Georgia, serif; font-size: 1.8rem; line-height: 1.2; margin: 0 0 10px; }
        p { color: #52645d; line-height: 1.55; margin: 0 0 20px; }
        .qr { background: #fff; border: 1px solid #dce2dc; border-radius: 8px; display: block; height: 240px; margin: 0 auto 16px; width: 240px; }
        .secret { background: #f5f4ed; border-radius: 6px; display: block; font-size: .95rem; margin: 8px 0 20px; overflow-wrap: anywhere; padding: 12px; text-align: center; }
        label { display: block; font-size: .9rem; font-weight: 700; margin-bottom: 7px; }
        input { border: 1px solid #aebbb2; border-radius: 6px; font: inherit; font-size: 1.1rem; letter-spacing: .12em; padding: 12px; width: 100%; }
        input:focus { border-color: #235b48; outline: 3px solid #d6e756; }
        label.trust-device { align-items: center; display: flex; font-weight: 500; gap: 9px; margin-top: 15px; }
        label.trust-device input { accent-color: #235b48; flex: 0 0 16px; height: 16px; letter-spacing: 0; margin: 0; padding: 0; width: 16px; }
        button { background: #235b48; border: 0; border-radius: 6px; color: #fff; cursor: pointer; font: inherit; font-weight: 700; margin-top: 16px; padding: 13px 16px; width: 100%; }
        .error { color: #9b2828; font-size: .9rem; margin-top: 8px; }
        @media (max-width: 480px) { main { padding: 26px 20px; } }
    </style>
</head>
<body>
<main>
    @if ($mode === 'setup')
        <h1>Set up an authenticator</h1>
        <p>Scan this code with your authenticator app, then enter the six-digit code it displays.</p>
        @if (session('status')) <p role="status">{{ session('status') }}</p> @endif
        <img class="qr" src="{{ $qrCode }}" alt="Authenticator setup QR code">
        <p>If you cannot scan the code, enter this setup key in your authenticator app:</p>
        <code class="secret">{{ $secret }}</code>
        <form method="POST" action="{{ route('backpack.two-factor.enroll') }}">
    @else
        <h1>Verify your sign-in</h1>
        <p>Enter the current code from your authenticator app, or use one of your recovery codes.</p>
        <form method="POST" action="{{ route('backpack.two-factor.verify') }}">
    @endif
        @csrf
        <label for="code">{{ $mode === 'setup' ? 'Authenticator code' : 'Authenticator or recovery code' }}</label>
        <input id="code" name="code" autocomplete="one-time-code" autofocus required>
        @error('code') <div class="error">{{ $message }}</div> @enderror
        @if ($mode === 'challenge')
            <label class="trust-device" for="trust-device">
                <input id="trust-device" name="trust_device" type="checkbox" value="1">
                <span>Trust this device for 4 days</span>
            </label>
        @endif
        <button type="submit">{{ $mode === 'setup' ? 'Confirm and continue' : 'Verify and sign in' }}</button>
    </form>
    <form method="POST" action="{{ route('backpack.two-factor.cancel') }}">
        @csrf
        <button type="submit" style="background: transparent; color: #235b48; margin-top: 8px;">Cancel sign-in</button>
    </form>
</main>
</body>
</html>
