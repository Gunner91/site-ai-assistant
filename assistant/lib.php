<?php
// site-ai-assistant — helpers: config, limits, LLM call, knowledge search, lead delivery.
declare(strict_types=1);

function sa_cfg(): array
{
    static $c;
    if ($c === null) {
        $f = __DIR__ . '/config.php';
        if (!is_file($f)) throw new RuntimeException('config.php is missing — copy config.example.php to config.php');
        $c = include $f;
    }
    return $c;
}

function sa_data_dir(): string
{
    $d = __DIR__ . '/data';
    if (!is_dir($d)) mkdir($d, 0750, true);
    return $d;
}

function sa_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!empty(sa_cfg()['trust_proxy']) && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $first = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        if (filter_var($first, FILTER_VALIDATE_IP)) $ip = $first;
    }
    return $ip;
}

/** Anonymous visitor id: hashed IP, rotates daily, never stores the raw IP. */
function sa_visitor(): string
{
    return substr(hash('sha256', sa_ip() . '|' . date('Y-m-d') . '|' . __DIR__), 0, 20);
}

/** Atomically checks and increments today's counters. Returns null when allowed, or 'visitor' / 'global'. */
function sa_take_message(): ?string
{
    $L = sa_cfg()['limits'];
    $h = fopen(sa_data_dir() . '/usage-' . date('Y-m-d') . '.json', 'c+');
    flock($h, LOCK_EX);
    $u = json_decode((string)stream_get_contents($h), true) ?: ['msgs' => 0, 'tokens' => 0, 'v' => []];
    $v = sa_visitor();
    $mine = $u['v'][$v] ?? 0;
    $reason = null;
    if ($u['tokens'] >= $L['global_tokens'] || $u['msgs'] >= $L['global_messages']) $reason = 'global';
    elseif ($mine >= $L['visitor_messages']) $reason = 'visitor';
    if ($reason === null) {
        $u['msgs']++;
        $u['v'][$v] = $mine + 1;
        ftruncate($h, 0); rewind($h); fwrite($h, json_encode($u));
    }
    flock($h, LOCK_UN); fclose($h);
    return $reason;
}

function sa_add_tokens(int $n): void
{
    $h = fopen(sa_data_dir() . '/usage-' . date('Y-m-d') . '.json', 'c+');
    flock($h, LOCK_EX);
    $u = json_decode((string)stream_get_contents($h), true) ?: ['msgs' => 0, 'tokens' => 0, 'v' => []];
    $u['tokens'] += $n;
    ftruncate($h, 0); rewind($h); fwrite($h, json_encode($u));
    flock($h, LOCK_UN); fclose($h);
}

/** Calls an OpenAI-compatible chat endpoint. Returns [message, totalTokens]. */
function sa_complete(array $messages, array $tools = []): array
{
    $c = sa_cfg();
    if (empty($c['api_key'])) throw new RuntimeException('api_key is not set');
    $body = ['model' => $c['model'], 'messages' => $messages, 'temperature' => 0.3,
        'max_tokens' => $c['limits']['max_answer_tokens']] + ($c['extra_body'] ?? []);
    if ($tools) $body['tools'] = $tools;
    $ch = curl_init($c['api_url']);
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 45,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $c['api_key']],
        CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
    ]);
    $raw = (string)curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $d = json_decode($raw, true);
    if ($code !== 200 || empty($d['choices'][0]['message'])) {
        throw new RuntimeException("LLM HTTP $code: " . substr($raw, 0, 200));
    }
    $tokens = (int)($d['usage']['total_tokens'] ?? 0);
    sa_add_tokens($tokens);
    return [$d['choices'][0]['message'], $tokens];
}

// ---------------- Knowledge base: Markdown files split by headings, keyword search ----------------

function sa_words(string $s): array
{
    preg_match_all('/[\p{L}\p{N}]{3,}/u', mb_strtolower(strip_tags($s)), $m);
    // crude stemming: compare the first 5 letters, which works well enough for most languages
    return array_map(fn($w) => mb_substr($w, 0, 5), $m[0]);
}

/** Splits knowledge/*.md into sections by "## " headings. Optional first line "url: https://…" per file. */
function sa_chunks(): array
{
    $chunks = [];
    foreach (glob(__DIR__ . '/knowledge/*.md') ?: [] as $file) {
        $text = (string)file_get_contents($file);
        $url = '';
        if (preg_match('/^url:\s*(\S+)\s*$/mi', $text, $m)) { $url = $m[1]; $text = str_replace($m[0], '', $text); }
        $title = preg_match('/^#\s+(.+)$/m', $text, $m) ? trim($m[1]) : basename($file, '.md');
        foreach (preg_split('/^##\s+/m', $text) as $i => $part) {
            $part = trim($part);
            if (mb_strlen($part) < 20) continue;
            $head = $i === 0 ? $title : $title . ' — ' . trim(strtok($part, "\n"));
            $chunks[] = ['title' => $head, 'url' => $url, 'text' => mb_substr(preg_replace('/\s+/u', ' ', $part), 0, 1500)];
        }
    }
    return $chunks;
}

function sa_search(string $query, int $k = 4): array
{
    $q = array_unique(sa_words($query));
    $scored = [];
    foreach (sa_chunks() as $c) {
        $w = array_count_values(sa_words($c['title'] . ' ' . $c['text']));
        $s = 0.0;
        foreach ($q as $t) if (isset($w[$t])) $s += 1 + log(1 + $w[$t]);
        if ($s > 0) $scored[] = [$s, $c];
    }
    usort($scored, fn($a, $b) => $b[0] <=> $a[0]);
    return array_map(fn($x) => $x[1], array_slice($scored, 0, $k));
}

// ---------------- Leads ----------------

function sa_save_lead(array $lead): bool
{
    $c = sa_cfg();
    $lead['time'] = date('c');
    if (!empty($c['leads_file'])) {
        @file_put_contents($c['leads_file'], json_encode($lead, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
    }
    if (empty($c['telegram_token']) || empty($c['telegram_chat'])) return !empty($c['leads_file']);
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $text = "🔥 <b>New lead from the website assistant</b>\n\n👤 " . $e($lead['name'] ?? '—') . "\n📞 " . $e($lead['contact'] ?? '')
        . "\n💬 " . $e($lead['need'] ?? '') . (!empty($lead['page']) ? "\n🌐 " . $e($lead['page']) : '');
    $ch = curl_init('https://api.telegram.org/bot' . $c['telegram_token'] . '/sendMessage');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
        CURLOPT_POSTFIELDS => ['chat_id' => $c['telegram_chat'], 'text' => $text, 'parse_mode' => 'HTML', 'disable_web_page_preview' => 'true']]);
    $r = curl_exec($ch);
    curl_close($ch);
    return (bool)(json_decode((string)$r, true)['ok'] ?? false);
}
