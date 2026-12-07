<?php
/**
 * SSL Checker - home page
 *
 * Data:    ../data/domains.json
 * Refresh: calls REFRESH_FUNCTION, defined in ../public/index.php
 */

// Change this to the name of your function in public/index.php
const REFRESH_FUNCTION = 'refresh';
const DATA_FILE        = __DIR__ . '/../data/domains.json';
const INDEX_FILE       = __DIR__ . '/../public/index.php';
const APP_FILE         = __DIR__ . '/../src/app.php';
const DISPLAY_TZ       = 'Asia/Colombo';

$error = null;

/* ---------- Refresh button ---------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'refresh') {
    if (!function_exists(REFRESH_FUNCTION) && is_file(APP_FILE)) {
        require APP_FILE;
    }

    if (function_exists(REFRESH_FUNCTION)) {
        try {
            call_user_func(REFRESH_FUNCTION);
            // Redirect so that reloading the page does not resubmit the form
            header('Location: ' . $_SERVER['REQUEST_URI'], true, 303);
            exit;
        } catch (Throwable $e) {
            error_log('SSL refresh failed: ' . $e->getMessage());
            $error = 'Refresh failed. Check the server log for details.';
        }
    } else {
        $error = 'Refresh function "' . REFRESH_FUNCTION . '" was not found in public/index.php.';
    }
}

/* ---------- Helpers ---------- */
if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

/** Return the first non-empty value among several possible keys. */
function pick(array $row, array $keys)
{
    foreach ($keys as $key) {
        if (isset($row[$key]) && $row[$key] !== '') {
            return $row[$key];
        }
    }
    return null;
}

/** Accepts a date string or a Unix timestamp. */
function toDate($value): ?DateTimeImmutable
{
    if ($value === null || !is_scalar($value)) {
        return null;
    }
    try {
        return is_numeric($value)
            ? (new DateTimeImmutable('@' . (int) $value))->setTimezone(new DateTimeZone(DISPLAY_TZ))
            : new DateTimeImmutable((string) $value, new DateTimeZone(DISPLAY_TZ));
    } catch (Exception $ex) {
        return null;
    }
}

function timeSpan(DateTimeImmutable $from, DateTimeImmutable $to): string
{
    $seconds = max(0, $to->getTimestamp() - $from->getTimestamp());
    return intdiv($seconds, 86400) . ' days, ' . intdiv($seconds % 86400, 3600) . ' hours';
}

/** Returns [label, css class]. A value stored in the JSON wins over the date check. */
function validity($stored, ?DateTimeImmutable $from, ?DateTimeImmutable $to): array
{
    $now = new DateTimeImmutable();

    if (is_bool($stored)) {
        return $stored ? ['Valid', 'valid'] : ['Invalid', 'invalid'];
    }
    if (is_string($stored)) {
        $lower = strtolower(trim($stored));
        if ($lower === 'valid')   return ['Valid', 'valid'];
        if ($lower === 'invalid' || $lower === 'expired') return [ucfirst($lower), 'invalid'];
        return [$stored, 'warning'];
    }
    if (!$from || !$to) return ['Unknown', 'warning'];
    if ($now > $to)     return ['Invalid', 'invalid'];
    if ($now < $from)   return ['Valid in ' . timeSpan($now, $from), 'warning'];
    return ['Valid', 'valid'];
}

/* ---------- Load data ---------- */
$rows        = [];
$lastUpdated = null;

if (is_readable(DATA_FILE)) {
    $data = json_decode(file_get_contents(DATA_FILE), true);

    if (is_array($data)) {
        $list = $data['domains'] ?? $data['certificates'] ?? $data;
        $now  = new DateTimeImmutable();

        foreach ($list as $key => $item) {
            if (!is_array($item)) {
                continue;
            }
            $from = toDate(pick($item, ['not_before', 'notBefore', 'valid_from']));
            $to   = toDate(pick($item, ['not_after', 'notAfter', 'valid_to']));
            [$label, $class] = validity(pick($item, ['validity', 'status', 'valid']), $from, $to);

            $rows[] = [
                'domain'   => pick($item, ['domain', 'name']) ?? (is_string($key) ? $key : '-'),
                'subject'  => pick($item, ['subject', 'common_name', 'cn']) ?? '-',
                'from'     => $from ? $from->format('Y-m-d H:i:s') : '-',
                'to'       => $to ? $to->format('Y-m-d H:i:s') : '-',
                'label'    => $label,
                'class'    => $class,
                'duration' => pick($item, ['duration', 'remaining']) ?? ($to ? timeSpan($now, $to) : '-'),
            ];
        }

        $lastUpdated = toDate(pick($data, ['last_updated', 'lastUpdated', 'updated_at']));
    } else {
        $error = $error ?? 'domains.json is not valid JSON.';
    }

    // Fall back to the file's modification time
    $lastUpdated = $lastUpdated ?? toDate(filemtime(DATA_FILE));
} else {
    $error = $error ?? 'Could not read data/domains.json.';
}

$updatedText = $lastUpdated
    ? $lastUpdated->setTimezone(new DateTimeZone(DISPLAY_TZ))->format('M j, Y • H:i')
    : 'Never';

$icons = ['valid' => '✓', 'invalid' => '✕', 'warning' => '!'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>SSL Checker</title>
<script>
  try { if (localStorage.getItem('theme') === 'dark') document.documentElement.dataset.theme = 'dark'; } catch (e) {}
</script>
<style>
  :root {
    --bg: #fcfdfc; --card: #fff; --text: #111418; --muted: #5b6072;
    --green: #1e8e2e; --green-soft: #e3f3e5; --border: #e3e8e4;
    --shield: #15181b; --blob: rgba(46,160,67,.08);
  }
  :root[data-theme="dark"] {
    --bg: #101312; --card: #181c1a; --text: #eef2ef; --muted: #a3aab5;
    --green: #3fbf55; --green-soft: #1d3322; --border: #2b332e;
    --shield: #2c332f; --blob: rgba(63,191,85,.07);
  }
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body {
    font-family: "Source Sans 3", "Segoe UI", Roboto, Arial, sans-serif;
    background: var(--bg); color: var(--text); min-height: 100vh;
    display: flex; flex-direction: column; position: relative; overflow-x: hidden;
  }
  .blob { position: absolute; border-radius: 50%; background: var(--blob); z-index: -1; }
  .b1 { width: 220px; height: 220px; left: -150px; top: 140px; }
  .b2 { width: 480px; height: 480px; right: -220px; top: 140px; }
  .b3 { width: 280px; height: 280px; left: -80px; bottom: 0; }
  body { z-index: 0; }

  header {
    display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between;
    gap: 16px; padding: 14px 28px; border-bottom: 2px solid var(--green-soft);
    position: sticky; top: 0; z-index: 10; background: var(--bg);
  }
  .brand { display: flex; align-items: center; gap: 22px; flex-wrap: wrap; }
  .brand strong { font-size: 30px; }
  .green { color: var(--green); }
  .tagline { color: var(--muted); font-size: 21px; border-left: 1px solid var(--muted); padding-left: 28px; line-height: 2; }
  .actions { display: flex; gap: 16px; flex-wrap: wrap; }
  .btn {
    display: inline-flex; align-items: center; gap: 8px; height: 42px; padding: 0 16px;
    border: 1px solid var(--muted); border-radius: 9px; background: var(--card);
    color: var(--text); font: inherit; font-size: 16px; cursor: pointer;
  }
  .btn.primary { border-color: var(--green); background: var(--green-soft); }
  .btn:disabled { opacity: .6; cursor: wait; }
  .theme { display: flex; gap: 4px; padding: 3px; border: 1px solid var(--border); border-radius: 12px; background: var(--card); }
  .theme button { width: 34px; height: 34px; border: 0; border-radius: 9px; background: none; color: var(--text); font-size: 18px; cursor: pointer; }
  :root:not([data-theme="dark"]) #light, :root[data-theme="dark"] #dark { background: var(--green); color: #fff; }

  main { flex: 1; padding: 0 22px; }
  .hero { display: flex; align-items: center; gap: 44px; padding: 28px 56px 26px; }
  .hero h1 { font-size: clamp(28px, 3.2vw, 48px); border: 0; }
  .hero p { color: var(--muted); font-size: 22px; margin-top: 4px; }
  .hero-text { border-left: 3px solid var(--green); padding: 6px 0 6px 44px; }

  .card { background: var(--card); border: 1px solid var(--border); border-radius: 14px; padding: 20px 18px; max-width: 1100px; margin: 0 auto; box-shadow: 0 4px 18px rgba(0,0,0,.04); }
  .card-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 14px; }
  .card h2 { font-size: 22px; border-left: 7px solid var(--green); padding-left: 22px; margin-left: 6px; }
  .updated { background: var(--green-soft); border: 1px solid var(--border); border-radius: 30px; padding: 8px 14px; font-size: 14px; }

  .alert { margin-bottom: 14px; padding: 12px 18px; border-radius: 10px; background: #fde4e2; color: #a41c12; }
  .table-wrap { overflow-x: auto; border: 1px solid var(--border); border-radius: 12px; }
  table { width: 100%; border-collapse: collapse; font-size: 15px; white-space: nowrap; }
  th, td { text-align: left; padding: 9px 12px; border-right: 1px solid var(--border); border-bottom: 1px solid var(--border); }
  th { background: var(--green-soft); font-size: 15px; }
  th:last-child, td:last-child { border-right: 0; }
  tbody tr:last-child td { border-bottom: 0; }
  .empty { text-align: center; color: var(--muted); }

  .badge { display: inline-flex; align-items: center; gap: 8px; padding: 3px 12px 3px 8px; border-radius: 30px; border: 1px solid; }
  .badge i { width: 18px; height: 18px; border-radius: 50%; color: #fff; display: grid; place-items: center; font: bold 11px Arial; }
  .valid   { color: #1565b0; background: #e6f2fd; border-color: #b9dbf7; }
  .invalid { color: #b42318; background: #fde8e6; border-color: #f6c1bc; }
  .warning { color: #a87400; background: #fef4d9; border-color: #f7df9c; }
  .valid i { background: #3b8fd0; } .invalid i { background: #d0453e; } .warning i { background: #dca109; }

  footer { text-align: center; padding: 70px 22px 60px; color: var(--muted); font-size: 20px; }
  .rule { display: flex; align-items: center; justify-content: center; gap: 24px; margin-bottom: 14px; }
  .rule span { width: min(390px, 30vw); height: 2px; background: var(--green); }
  .wave { position: absolute; right: 0; bottom: 0; width: 380px; max-width: 40%; z-index: -1; }

  @media (max-width: 800px) {
    .tagline, .hero > svg { display: none; }
    .hero { padding: 32px 8px; }
    .hero-text { padding-left: 20px; }
    .hero p { font-size: 20px; }
  }
</style>
</head>
<body>

<svg width="0" height="0" style="position:absolute" aria-hidden="true">
  <symbol id="shield" viewBox="0 0 100 110">
    <path d="M50 3 93 17v36c0 27-20 45-43 54C27 98 7 80 7 53V17z"/>
  </symbol>
  <symbol id="lock" viewBox="0 0 100 110">
    <path d="M36 52V40a14 14 0 0 1 28 0v12" fill="none" stroke="#fff" stroke-width="8"/>
    <rect x="28" y="50" width="44" height="32" rx="4" fill="#fff"/>
    <circle cx="50" cy="63" r="5" fill="#15181b"/>
    <path d="M47 65h6v10h-6z" fill="#15181b"/>
  </symbol>
</svg>

<div class="blob b1"></div>
<div class="blob b2"></div>
<div class="blob b3"></div>

<header>
  <div class="brand">
    <svg width="66" height="74" viewBox="0 0 100 110" aria-hidden="true">
      <use href="#shield" fill="#2e9e44" stroke="#15181b" stroke-width="8"/>
      <use href="#lock"/>
    </svg>
    <strong>SSL <span class="green">Checker</span></strong>
    <span class="tagline">Validate. Verify. Stay Secure.</span>
  </div>

  <div class="actions">
    <form method="post"  id="refreshForm">
      <input type="hidden" name="action" value="refresh">
      <button type="submit" class="btn primary" id="refreshBtn">&#x21bb; <span>Refresh</span></button>
    </form>
    <!-- Settings: to be implemented -->
    <button type="button" class="btn">&#9881; Settings</button>
    <div class="theme">
      <button type="button" id="light" aria-label="Light theme">&#9728;</button>
      <button type="button" id="dark" aria-label="Dark theme">&#9790;</button>
    </div>
  </div>
</header>

<main>
  <section class="hero">
    <svg width="165" height="142" viewBox="-30 0 160 110" aria-hidden="true">
      <use href="#shield" x="0" y="0" width="100" height="110" fill="var(--shield)"/>
      <use href="#lock" x="0" y="0" width="100" height="110"/>
      <path d="M2 55C-40 78-22 95 30 86S135 45 105 33" fill="none" stroke="#2e9e44" stroke-width="5" stroke-linecap="round"/>
    </svg>
    <div class="hero-text">
      <h1>SSL <span class="green">Certification</span> Validation</h1>
      <p>Check and verify SSL certificates for your domains</p>
    </div>
  </section>

  <section class="card">
    <div class="card-head">
      <h2>Certificate Details</h2>
      <div class="updated">&#10004; Last Updated: <?= e($updatedText) ?></div>
    </div>

    <?php if ($error): ?>
      <div class="alert" role="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Domain</th><th>Subject</th><th>Not Before</th>
            <th>Not After</th><th>Validity</th><th>Duration</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$rows): ?>
            <tr><td colspan="6" class="empty">No certificate data available.</td></tr>
          <?php endif; ?>
          <?php foreach ($rows as $row): ?>
            <tr>
              <td><?= e($row['domain']) ?></td>
              <td><?= e($row['subject']) ?></td>
              <td><?= e($row['from']) ?></td>
              <td><?= e($row['to']) ?></td>
              <td><span class="badge <?= e($row['class']) ?>"><i><?= $icons[$row['class']] ?></i><?= e($row['label']) ?></span></td>
              <td><?= e($row['duration']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
</main>

<footer>
  <div class="rule">
    <span></span>
    <svg width="34" height="38" viewBox="0 0 100 110" aria-hidden="true">
      <use href="#shield" fill="#2e9e44" stroke="#15181b" stroke-width="8"/>
      <path d="m30 55 14 14 27-28" fill="none" stroke="#fff" stroke-width="10"/>
    </svg>
    <span></span>
  </div>
  SSL Certification Validation &nbsp;•&nbsp; Secure Today, Safer Tomorrow
</footer>

<svg class="wave" viewBox="0 0 380 130" aria-hidden="true">
  <path d="M0 130C150 100 250 20 380 0v130z" fill="#4cb05c"/>
  <path d="M40 130C190 115 270 45 380 38v92z" fill="#15181b"/>
</svg>

<script>
  function setTheme(theme) {
    document.documentElement.dataset.theme = theme;
    try { localStorage.setItem('theme', theme); } catch (e) {}
  }
  document.getElementById('light').onclick = () => setTheme('light');
  document.getElementById('dark').onclick = () => setTheme('dark');

  document.getElementById('refreshForm').addEventListener('submit', () => {
    const btn = document.getElementById('refreshBtn');
    btn.disabled = true;
    btn.querySelector('span').textContent = 'Refreshing…';
  });
</script>
</body>
</html>
