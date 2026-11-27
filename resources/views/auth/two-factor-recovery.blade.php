<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Save your recovery codes | {{ config('app.name') }}</title>
    <style>
        :root { font-family: 'DM Sans', 'Segoe UI', sans-serif; color: #172b25; background: #f5f4ed; }
        * { box-sizing: border-box; }
        body { align-items: center; display: flex; justify-content: center; margin: 0; min-height: 100vh; padding: 24px; }
        main { background: #fff; border: 1px solid #dce2dc; border-radius: 12px; max-width: 470px; padding: 34px; width: 100%; }
        h1 { font-family: Georgia, serif; font-size: 1.8rem; line-height: 1.2; margin: 0 0 10px; }
        p { color: #52645d; line-height: 1.55; margin: 0 0 20px; }
        ul { background: #f5f4ed; border-radius: 6px; display: grid; gap: 10px; grid-template-columns: repeat(2, minmax(0, 1fr)); list-style: none; margin: 0 0 22px; padding: 16px; }
        li { font-family: ui-monospace, monospace; font-size: .95rem; }
        button { background: #235b48; border: 0; border-radius: 6px; color: #fff; cursor: pointer; font: inherit; font-weight: 700; padding: 13px 16px; width: 100%; }
        @media (max-width: 480px) { main { padding: 26px 20px; } }
    </style>
</head>
<body>
<main>
    <h1>Save your recovery codes</h1>
    <p>Each code works once if you lose access to your authenticator. Store them somewhere private. They will not be shown again.</p>
    <ul>
        @foreach ($codes as $code)
            <li>{{ $code }}</li>
        @endforeach
    </ul>
    <form method="POST" action="{{ route('backpack.two-factor.recovery.complete') }}">
        @csrf
        <button type="submit">I have saved these codes</button>
    </form>
</main>
</body>
</html>
