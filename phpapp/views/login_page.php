<?php $lg = logo_html();
  // Wayfinding: only offer the marketplace door when Connect is actually available here
  // (cloud with the add-on on). On a private licence copy there is no marketplace to point to.
  $mktOn = function_exists('install_marketplace_enabled') && install_marketplace_enabled();
  // Offer the "start your own workspace" door only on the cloud control site, and
  // only when online registration has been switched on.
  // Either way of joining counts: the request form, or self-serve sign-up.
  $ssOn = function_exists('selfserve_enabled') && selfserve_enabled() && function_exists('selfserve_ready') && selfserve_ready();
  $wsOn = ((function_exists('tenant_signup_enabled') && tenant_signup_enabled()) || $ssOn)
          && !(function_exists('install_is_licence') && install_is_licence());
?><!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(app_name()) ?> — Sign in</title>
<link rel="stylesheet" href="/assets/css/app.css<?= function_exists('asset_v') ? asset_v() : '' ?>">
<?= theme_style_tag() ?>
<style>
  html,body{height:100%}
  body{margin:0;display:flex;min-height:100%;background:var(--bg)}
  .stage{display:grid;grid-template-columns:1.12fr .88fr;width:100%;min-height:100vh}
  .brand-side{position:relative;overflow:hidden;color:#fff;padding:52px 54px;
    display:flex;flex-direction:column;justify-content:space-between;
    background:radial-gradient(1100px 560px at 10% -10%, color-mix(in srgb,var(--accent) 45%, transparent) 0%, transparent 55%),
               linear-gradient(155deg, var(--brand) 0%, color-mix(in srgb,var(--brand) 55%, #05070f) 60%, color-mix(in srgb,var(--brand) 30%, #05070f) 100%)}
  .grid-motif{position:absolute;inset:0;opacity:.13;pointer-events:none;
    background-image:linear-gradient(#ffffff33 1px,transparent 1px),linear-gradient(90deg,#ffffff33 1px,transparent 1px);
    background-size:40px 40px;-webkit-mask-image:radial-gradient(circle at 30% 20%,#000 0%,transparent 70%);mask-image:radial-gradient(circle at 30% 20%,#000 0%,transparent 70%)}
  .glow{position:absolute;width:340px;height:340px;border-radius:50%;filter:blur(64px);opacity:.5;pointer-events:none;background:var(--accent)}
  .glow.a{right:-70px;top:120px}.glow.b{left:-90px;bottom:-50px;opacity:.4}
  .wm{display:flex;align-items:center;gap:12px;position:relative;z-index:2}
  .wm .mk{width:42px;height:42px;border-radius:12px;background:rgba(255,255,255,.16);border:1px solid rgba(255,255,255,.25);
    display:grid;place-items:center;font-weight:900;font-size:19px}
  .wm b{font-size:17px;letter-spacing:.01em}.wm span{display:block;font-size:11px;letter-spacing:.16em;text-transform:uppercase;color:rgba(255,255,255,.7);margin-top:2px}
  .pitch{position:relative;z-index:2}
  .pitch h1{font-size:clamp(28px,3.2vw,42px);line-height:1.09;letter-spacing:-.02em;margin:0 0 14px;color:#fff;text-wrap:balance;max-width:15ch}
  .pitch h1 em{font-style:normal;color:color-mix(in srgb,var(--accent) 70%, #fff)}
  .pitch p{font-size:16px;line-height:1.6;color:rgba(255,255,255,.82);margin:0 0 24px;max-width:40ch}
  .chips{display:flex;flex-wrap:wrap;gap:9px}
  .chip{font-size:12.5px;font-weight:600;padding:7px 13px;border-radius:999px;background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.18);color:#eef3ff}
  .foot{position:relative;z-index:2;font-size:12px;color:rgba(255,255,255,.62)}
  .foot b{color:rgba(255,255,255,.85);font-weight:600}

  .auth-side{display:flex;align-items:center;justify-content:center;padding:40px 30px}
  .card{width:100%;max-width:392px;background:var(--card);border:1px solid var(--line);border-radius:18px;box-shadow:var(--shadow);padding:34px 32px}
  .card .hi{font-size:13px;color:var(--brand);font-weight:700}
  .card h2{font-size:24px;letter-spacing:-.01em;margin:6px 0 4px;color:var(--ink)}
  .card .s{color:var(--muted);font-size:14px;margin:0 0 22px}
  .fld{margin-bottom:15px}
  .fld label{font-size:12.5px;font-weight:600;color:var(--muted);display:block;margin-bottom:6px}
  .fld .wrap{position:relative}
  .fld input{width:100%;font-size:15px;padding:12px 14px;border-radius:11px;border:1px solid var(--field-line);background:var(--field);color:var(--ink)}
  .fld input:focus{outline:none;border-color:var(--brand);box-shadow:0 0 0 3px color-mix(in srgb,var(--brand) 22%,transparent);background:var(--card)}
  .eye{position:absolute;right:10px;top:50%;transform:translateY(-50%);border:none;background:none;color:var(--muted);cursor:pointer;font-size:11px;font-weight:700;padding:6px;letter-spacing:.03em}
  .go{width:100%;margin-top:6px;background-image:linear-gradient(180deg,rgba(255,255,255,.18),transparent);background-color:var(--brand);color:#fff;border:none;padding:13px;border-radius:11px;font-size:15px;font-weight:700;cursor:pointer;box-shadow:0 8px 20px color-mix(in srgb,var(--brand) 34%,transparent)}
  .go:hover{filter:brightness(1.06)}.go:active{transform:translateY(1px)}
  .help{font-size:12.5px;color:var(--muted);text-align:center;line-height:1.6;margin-top:20px}
  .ver{margin-top:20px;text-align:center;font-size:11.5px;color:var(--muted)}
  .err{background:#fee2e2;color:#991b1b;border-radius:10px;padding:10px 13px;font-size:13.5px;margin-bottom:16px}
  .note{background:#fef3c7;color:#92400e;border-radius:10px;padding:10px 13px;font-size:13.5px;margin-bottom:16px}
  /* Mobile: the login box is the centrepiece. A slim brand strip on top, the sign-in
     card in the middle, and the pitch/footer below. We flatten the brand panel
     (display:contents) so its pieces become direct items of the column, then reorder
     them around the card and give the brand pieces their own solid background. */
  @media (max-width:900px){
    body{display:block}
    .stage{display:flex;flex-direction:column;min-height:auto}
    .brand-side{display:contents}
    .grid-motif,.glow{display:none!important}
    .wm{order:1;background:color-mix(in srgb,var(--brand) 88%,#060a12);padding:18px 22px}
    .auth-side{order:2;background:var(--bg);padding:26px 18px 22px}
    .pitch{order:3;background:color-mix(in srgb,var(--brand) 88%,#060a12);margin:0;padding:24px 22px 10px}
    .pitch h1{font-size:26px;max-width:none}
    .foot{order:4;background:color-mix(in srgb,var(--brand) 88%,#060a12);margin:0;padding:2px 22px 30px}
    .card{max-width:none}
  }
  @media (prefers-reduced-motion:reduce){*{transition:none!important}}
</style>
</head><body>
<div class="stage">
  <aside class="brand-side">
    <div class="grid-motif"></div><div class="glow a"></div><div class="glow b"></div>
    <div class="wm"><?php if ($lg): ?><?= $lg ?><?php else: ?><div class="mk">◈</div><?php endif; ?>
      <div><b><?= e(app_name()) ?></b><span>Operations Workspace</span></div></div>
    <div class="pitch">
      <h1>Run every office. <em>See every rupee.</em></h1>
      <p>The private operations &amp; finance workspace for your team — calls, jobs, inspector vouchers, reports and profitability, one system for independent inspection offices.</p>
      <div class="chips"><span class="chip">Call &amp; Job register</span><span class="chip">Inspector vouchers</span><span class="chip">Contract profitability</span><span class="chip">Live dashboards</span></div>
    </div>
    <div class="foot"><b>Staff sign-in</b> · your role decides what you see<?php if ($mktOn): ?> · <a href="/connect" style="color:rgba(255,255,255,.9);font-weight:600">Marketplace →</a><?php endif; ?></div>
  </aside>

  <main class="auth-side">
    <div class="card">
      <?php if (($stage ?? 'password') === 'code'): ?>
      <?php // The password was right. Nobody is signed in yet — the session only
            // knows who is half-way through, and drops that after five minutes. ?>
      <div class="hi">One more step</div>
      <h2>Enter your code</h2>
      <p class="s">Open your authenticator app and type the six digits showing for
        <strong><?= e(app_name()) ?></strong>. If your phone is not with you, use one of your recovery codes instead.</p>
      <?php if (!empty($error)): ?><div class="err"><?= e($error) ?></div><?php endif; ?>
      <form method="post" action="/login">
        <input type="hidden" name="stage" value="code">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <div class="fld"><label for="c">Six-digit code</label>
          <div class="wrap"><input id="c" name="code" type="text" inputmode="numeric" autocomplete="one-time-code"
            autofocus required placeholder="000000" style="letter-spacing:.34em;font-size:20px;text-align:center"></div></div>
        <button class="go" type="submit">Verify →</button>
      </form>
      <p class="help">Lost the phone and the recovery codes? Your <strong>office administrator</strong> can turn the second step off for your account.</p>
      <?php else: ?>
      <div class="hi">Welcome back</div>
      <h2>Sign in to continue</h2>
      <p class="s">Enter your credentials to reach your office dashboard.</p>
      <?php if (!empty($note)): ?><div class="note" role="status"><?= e($note) ?></div><?php endif; ?>
      <?php if (!empty($error)): ?><div class="err"><?= e($error) ?></div><?php endif; ?>
      <form method="post" action="/login">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <div class="fld"><label for="u">Username</label>
          <div class="wrap"><input id="u" name="username" type="text" autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false" autofocus required placeholder="e.g. m.prajapati"></div></div>
        <div class="fld"><label for="p" style="display:flex;justify-content:space-between;align-items:center">Password
          <a href="/forgot" style="font-weight:600;color:var(--brand);text-transform:none;letter-spacing:0;font-size:12px">Forgot password?</a></label>
          <div class="wrap"><input id="p" name="password" type="password" autocomplete="current-password" required placeholder="••••••••">
            <button class="eye" id="eye" type="button" aria-label="Show password">SHOW</button></div></div>
        <button class="go" type="submit">Sign in →</button>
      </form>
      <p class="help">No account? Ask your <strong>office administrator</strong> to create one.</p>
      <?php if ($mktOn): ?><p class="help" style="margin-top:10px;padding-top:12px;border-top:1px solid var(--line)">Not staff? Looking for freelance work or to hire inspectors? <a href="/connect" style="color:var(--brand);font-weight:700">Go to the marketplace →</a></p><?php endif; ?>
      <?php if ($wsOn): ?><p class="help" style="margin-top:<?= $mktOn ? '8' : '10' ?>px;<?= $mktOn ? '' : 'padding-top:12px;border-top:1px solid var(--line)' ?>">Run an inspection company and want your own workspace? <a href="<?= $ssOn ? '/start' : '/get-started' ?>" style="color:var(--brand);font-weight:700"><?= $ssOn ? 'Start your free trial →' : 'Start here →' ?></a></p><?php endif; ?>
      <?php endif; ?>
      <div class="ver"><?= e(app_name()) ?> · v<?= e(defined('APP_VERSION') ? APP_VERSION : '1.0') ?></div>
    </div>
  </main>
</div>
<script>
  var e=document.getElementById('eye'),p=document.getElementById('p');
  e&&e.addEventListener('click',function(){var s=p.type==='password';p.type=s?'text':'password';e.textContent=s?'HIDE':'SHOW';});
</script>
</body></html>
