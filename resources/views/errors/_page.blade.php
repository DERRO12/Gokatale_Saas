{{-- One plain page for every error. It reads nothing from the database, so it also shows when the database is down. --}}
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ $title }} | Gokatale POS</title>
<style>
*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:#f2f5f3;color:#10251a;font:16px/1.6 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif}
main{width:100%;max-width:460px;background:#fff;border:1px solid #e3ece7;border-radius:18px;padding:36px 28px;text-align:center}
img{width:64px;height:64px;border-radius:14px}h1{font-size:25px;line-height:1.25;margin:16px 0 8px}p{margin:0 0 22px;color:#4b5a52}
nav{display:flex;flex-wrap:wrap;gap:10px;justify-content:center}a{display:inline-block;padding:11px 18px;border-radius:10px;font-weight:700;text-decoration:none;background:#065f46;color:#fff}a.b{background:#fff;color:#065f46;border:1px solid #b9cdc3}
small{display:block;margin-top:20px;color:#5f6f66}
</style>
</head>
<body>
<main>
  <img src="/assets/gokatale/icon-192.png" alt="">
  <h1>{{ $title }}</h1>
  <p>{{ $text }}</p>
  <nav>
    @if ($back ?? false)<a href="javascript:history.back()">Go back</a><a class="b" href="/Authentication/index">Log in</a>
    @elseif ($retry ?? false)<a href="">Try again</a><a class="b" href="/">Home page</a>
    @else<a href="/">Home page</a><a class="b" href="/Authentication/index">Log in</a>@endif
  </nav>
  <small>Error {{ $code }}</small>
</main>
</body>
</html>
