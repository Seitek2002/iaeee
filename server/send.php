<?php
/**
 * Приём заявок с сайта МАЭСС и пересылка на почту Ассоциации.
 *
 * Сборка для хостинга (npm run build:hosting) кладёт этот файл в out/api/,
 * формы шлют сюда JSON: { kind, replyTo, fields: [[подпись, значение], …] }.
 * Отвечает JSON { ok: true } или { ok: false, error }.
 *
 * Совместим с PHP 7.4 (на хостинге hoster.kg стоит 7.4.33). Письмо уходит
 * через встроенную mail(): SPF домена iaeee.kg разрешает отправку с сервера
 * сайта, поэтому отправитель — адрес на этом домене, а адрес человека из
 * формы ставится в Reply-To.
 */

// ---------- Настройки ----------

const MAIL_TO = 'seismokg@mail.ru';
const MAIL_FROM = 'noreply@iaeee.kg';
const MAIL_FROM_NAME = 'Сайт МАЭСС';

// Формы шлют запросы только со своих страниц. Пустой Origin (старые
// браузеры) пропускаем, чужой — нет.
const ALLOWED_HOSTS = ['iaeee.kg', 'www.iaeee.kg', 'localhost', '127.0.0.1'];

const SUBJECTS = [
    'membership' => 'Заявка на вступление в МАЭСС',
    'contact'    => 'Обращение с сайта МАЭСС',
    'conference' => 'Регистрация на конференцию ICEE',
    'subscribe'  => 'Подписка на «Вестник МАЭСС»',
];

const MAX_BODY_BYTES = 32768;
const MAX_FIELDS = 20;
const MAX_LABEL = 100;
const MAX_VALUE = 5000;

// Не больше RATE_LIMIT писем с одного IP за RATE_WINDOW секунд.
const RATE_LIMIT = 5;
const RATE_WINDOW = 600;

// ---------- Обработка ----------

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function respond(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function fail(int $status, string $error): void
{
    respond($status, ['ok' => false, 'error' => $error]);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    fail(405, 'method_not_allowed');
}

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '') {
    $host = strtolower((string) parse_url($origin, PHP_URL_HOST));
    if (!in_array($host, ALLOWED_HOSTS, true)) {
        fail(403, 'forbidden_origin');
    }
}

$raw = file_get_contents('php://input', false, null, 0, MAX_BODY_BYTES + 1);
if ($raw === false || $raw === '' || strlen($raw) > MAX_BODY_BYTES) {
    fail(413, 'bad_size');
}

$data = json_decode($raw, true);
if (!is_array($data)) {
    fail(400, 'bad_json');
}

$kind = $data['kind'] ?? '';
if (!is_string($kind) || !array_key_exists($kind, SUBJECTS)) {
    fail(400, 'bad_kind');
}

// filter_var не пропускает переводы строк — подстановка заголовков исключена.
$replyTo = $data['replyTo'] ?? '';
if (!is_string($replyTo) || filter_var($replyTo, FILTER_VALIDATE_EMAIL) === false) {
    fail(400, 'bad_email');
}

$fields = $data['fields'] ?? null;
if (!is_array($fields) || count($fields) === 0 || count($fields) > MAX_FIELDS) {
    fail(400, 'bad_fields');
}

/** Убирает управляющие символы, кроме переводов строк в значениях. */
function clean(string $s, bool $multiline): string
{
    $s = str_replace("\r\n", "\n", $s);
    $pattern = $multiline ? '/[^\P{C}\n]/u' : '/\p{C}/u';
    $out = preg_replace($pattern, '', $s);
    return trim($out === null ? '' : $out);
}

function utf8_length(string $s): int
{
    return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : preg_match_all('/./us', $s);
}

$lines = [];
foreach ($fields as $pair) {
    if (!is_array($pair) || count($pair) !== 2 || !is_string($pair[0]) || !is_string($pair[1])) {
        fail(400, 'bad_fields');
    }
    if (!preg_match('//u', $pair[0]) || !preg_match('//u', $pair[1])) {
        fail(400, 'bad_encoding');
    }
    $label = clean($pair[0], false);
    $value = clean($pair[1], true);
    if ($label === '' || utf8_length($label) > MAX_LABEL || utf8_length($value) > MAX_VALUE) {
        fail(400, 'bad_fields');
    }
    if ($value === '') {
        continue;
    }
    // Многострочное значение — с новой строки и с отступом, чтобы не
    // смешивалось со следующими полями.
    $lines[] = strpos($value, "\n") === false
        ? "$label: $value"
        : "$label:\n    " . str_replace("\n", "\n    ", $value);
}

// ---------- Ограничение частоты ----------

$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$rateFile = rtrim(sys_get_temp_dir(), '/\\') . '/iaeee-form-' . sha1($ip);
$now = time();
$fh = @fopen($rateFile, 'c+');
if ($fh !== false && flock($fh, LOCK_EX)) {
    $stamps = json_decode((string) stream_get_contents($fh), true);
    $stamps = array_values(array_filter(
        is_array($stamps) ? $stamps : [],
        function ($t) use ($now) {
            return is_int($t) && $t > $now - RATE_WINDOW;
        }
    ));
    if (count($stamps) >= RATE_LIMIT) {
        flock($fh, LOCK_UN);
        fclose($fh);
        fail(429, 'too_many_requests');
    }
    $stamps[] = $now;
    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, json_encode($stamps));
    flock($fh, LOCK_UN);
    fclose($fh);
}

// ---------- Письмо ----------

/**
 * Заголовок в кодировке RFC 2047: кириллица — base64-словами не длиннее
 * 75 символов, многобайтовые символы не разрываются.
 */
function encode_header(string $text): string
{
    $words = [];
    $chunk = '';
    foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) as $char) {
        if (strlen($chunk . $char) > 45) {
            $words[] = '=?UTF-8?B?' . base64_encode($chunk) . '?=';
            $chunk = '';
        }
        $chunk .= $char;
    }
    if ($chunk !== '') {
        $words[] = '=?UTF-8?B?' . base64_encode($chunk) . '?=';
    }
    return implode("\r\n ", $words);
}

// В теме — первое поле формы (организация или имя), чтобы письма
// различались в списке входящих.
$firstValue = '';
foreach ($fields as $pair) {
    $v = clean($pair[1], false);
    if ($v !== '') {
        $firstValue = $v;
        break;
    }
}
if (utf8_length($firstValue) > 60) {
    $firstValue = function_exists('mb_substr')
        ? mb_substr($firstValue, 0, 60, 'UTF-8') . '…'
        : implode('', array_slice(preg_split('//u', $firstValue, -1, PREG_SPLIT_NO_EMPTY), 0, 60)) . '…';
}
$subject = SUBJECTS[$kind] . ($kind === 'subscribe' || $firstValue === '' ? '' : " — $firstValue");

$page = $_SERVER['HTTP_REFERER'] ?? '';
$body = implode("\n", $lines)
    . "\n\n—\n"
    . 'Отправлено с сайта iaeee.kg ' . gmdate('d.m.Y H:i', $now + 6 * 3600) . " (Бишкек)\n"
    . ($page !== '' ? 'Страница: ' . clean($page, false) . "\n" : '')
    . "Чтобы ответить, нажмите «Ответить» — письмо уйдёт на $replyTo\n";

$headers = implode("\r\n", [
    'From: ' . encode_header(MAIL_FROM_NAME) . ' <' . MAIL_FROM . '>',
    'Reply-To: ' . $replyTo,
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'Content-Transfer-Encoding: base64',
    'X-Mailer: iaeee.kg',
]);

$encodedBody = chunk_split(base64_encode(str_replace("\n", "\r\n", $body)));
$encodedSubject = encode_header($subject);

// -f задаёт адрес возврата недоставленных писем. Часть хостингов его не
// разрешает — тогда пробуем без него.
$sent = @mail(MAIL_TO, $encodedSubject, $encodedBody, $headers, '-f' . MAIL_FROM)
    || @mail(MAIL_TO, $encodedSubject, $encodedBody, $headers);

if (!$sent) {
    error_log('iaeee send.php: mail() вернула false, kind=' . $kind);
    fail(502, 'mail_failed');
}

respond(200, ['ok' => true]);
