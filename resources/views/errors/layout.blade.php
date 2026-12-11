<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('code') · @yield('title')</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-akp.png') }}">
    <style>
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:#f4f7fb;color:#0f1c33;font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;-webkit-font-smoothing:antialiased}
        .card{width:100%;max-width:460px;background:#fff;border:1px solid #e2e8f1;border-radius:16px;box-shadow:0 1px 2px rgba(16,38,74,.04),0 18px 40px -20px rgba(16,38,74,.25);padding:40px 32px;text-align:center}
        .logo{height:36px;margin-bottom:24px}
        .code{font-size:3.25rem;font-weight:800;letter-spacing:-.03em;line-height:1;background:linear-gradient(135deg,#29aae1,#1f6fb5 60%,#10264a);-webkit-background-clip:text;background-clip:text;color:transparent}
        h1{margin:14px 0 8px;font-size:1.25rem;color:#10264a}
        p{margin:0 0 24px;color:#5b6b82;font-size:.95rem;line-height:1.55}
        .actions{display:flex;gap:10px;justify-content:center;flex-wrap:wrap}
        a.btn{display:inline-flex;align-items:center;justify-content:center;min-height:42px;padding:0 18px;border-radius:10px;font-weight:600;font-size:.9rem;text-decoration:none;border:1px solid #d6deea;background:#fff;color:#0f1c33}
        a.btn:hover{background:#f5f8fc}
        a.btn.primary{background:linear-gradient(180deg,#2b80c8,#1f6fb5);border-color:rgba(16,38,74,.12);color:#fff}
        a.btn:focus-visible{outline:3px solid #29aae1;outline-offset:2px}
    </style>
</head>
<body>
    <main class="card" role="main">
        <img class="logo" src="{{ asset('images/logo-akp.png') }}" alt="AKP">
        <div class="code" aria-hidden="true">@yield('code')</div>
        <h1>@yield('title')</h1>
        <p>@yield('message')</p>
        <div class="actions">
            <a class="btn primary" href="{{ url('/admin') }}">Ke Dashboard</a>
            <a class="btn" href="javascript:history.length>1?history.back():location.assign('{{ url('/admin') }}')">Kembali</a>
        </div>
    </main>
</body>
</html>
