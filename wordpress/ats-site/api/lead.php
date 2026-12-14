<?php
declare(strict_types=1);

// Public endpoint for the four contact forms. Keep mail credentials in the server environment.
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function reply(int $status, string $message, ?string $invalidField = null): void
{
    http_response_code($status);
    $response = ['message' => $message];
    if ($invalidField !== null) {
        $response['field'] = $invalidField;
    }
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    exit;
}

function field(string $name, int $maxBytes): string
{
    $labels = [
        'name' => 'имя',
        'contact' => 'email',
        'phone' => 'телефон',
        'company' => 'организация',
        'region' => 'регион',
        'institution' => 'тип учреждения',
        'students' => 'число учащихся',
        'project' => 'срок и бюджет',
        'demo' => 'формат демонстрации',
        'document' => 'документ',
        'pricing' => 'КП для обоснования цены',
        'message' => 'комментарий',
        'product' => 'продукт',
    ];
    $label = $labels[$name] ?? 'данные формы';
    $value = $_POST[$name] ?? '';
    if (!is_string($value)) {
        reply(422, 'Проверьте поле «' . $label . '».', $name);
    }
    $value = trim(str_replace(["\r\n", "\r"], "\n", $value));
    if (strlen($value) > $maxBytes || preg_match('//u', $value) !== 1) {
        reply(422, 'Поле «' . $label . '» заполнено некорректно или слишком длинное.', $name);
    }
    return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', ' ', $value);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    reply(405, 'Используйте форму на сайте.');
}

if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 16000 || !empty($_FILES)) {
    reply(413, 'Слишком большой запрос.');
}

$host = strtolower(explode(':', $_SERVER['HTTP_HOST'] ?? '')[0]);
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && strtolower((string) parse_url($origin, PHP_URL_HOST)) !== $host) {
    reply(403, 'Запрос отклонён.');
}

// A hidden field catches basic automated submissions without revealing the filter.
if (field('website', 200) !== '') {
    reply(200, 'Спасибо! Заявка отправлена.');
}

// Signed Time-to-Submit token: the footer stamps ts and HMAC-signs it with the host.
// Fresh signed tokens pass; stale, premature, unsigned or foreign tokens fail silently.
require_once __DIR__ . '/recaptcha.php';
$privateConfig = ats_lead_config();
$timingSecret = trim((string) (getenv('ATS_LEAD_TIMING_SECRET') ?: ($privateConfig['lead_timing_secret'] ?? '')));
if ($timingSecret === '') {
    error_log('ATS lead timing secret is not configured.');
    reply(503, 'Отправка временно недоступна. Попробуйте позже.');
}
$tokenTime = $_POST['ts'] ?? '';
$tokenSignature = $_POST['sig'] ?? '';
if (!is_string($tokenTime) || !is_string($tokenSignature) || !ctype_digit($tokenTime)) {
    reply(200, 'Спасибо! Заявка отправлена.');
}
$expectedSignature = hash_hmac('sha256', $tokenTime . '|' . $host, $timingSecret);
if (!hash_equals($expectedSignature, $tokenSignature)) {
    reply(200, 'Спасибо! Заявка отправлена.');
}
$tokenAge = time() - (int) $tokenTime;
if ($tokenAge < 3 || $tokenAge > 86400) {
    reply(200, 'Спасибо! Заявка отправлена.');
}

$types = [
    'f1' => ['label' => 'Получить КП'],
    'f2' => ['label' => 'Рассчитать класс'],
    'f3' => ['label' => 'Запросить демонстрацию'],
    'f4' => ['label' => 'Получить документацию'],
];
$type = field('type', 2);
if (!isset($types[$type])) {
    reply(422, 'Неизвестный тип заявки. Обновите страницу и попробуйте снова.');
}
if (field('consent', 1) !== '1') {
    reply(422, 'Подтвердите согласие на обработку персональных данных.', 'consent');
}

$data = [
    'cta' => field('cta', 200),
    'page' => field('page', 1000),
    'product' => field('product', 200),
    'name' => field('name', 200),
    'contact' => field('contact', 320),
    'phone' => field('phone', 60),
    'company' => field('company', 300),
    'region' => field('region', 200),
    'institution' => field('institution', 300),
    'students' => field('students', 6),
    'project' => field('project', 600),
    'demo' => field('demo', 40),
    'document' => field('document', 300),
    'pricing' => field('pricing', 3),
    'message' => field('message', 4000),
];

if ($data['name'] === '') {
    reply(422, 'Укажите имя.', 'name');
}
if ($data['contact'] === '') {
    reply(422, 'Укажите email.', 'contact');
}
if (filter_var($data['contact'], FILTER_VALIDATE_EMAIL) === false) {
    reply(422, 'Укажите корректный email.', 'contact');
}
if ($data['phone'] !== '' && !preg_match('/^[0-9()+\-\s]{5,20}$/', $data['phone'])) {
    reply(422, 'Проверьте телефон: допускаются цифры, скобки, «+», дефисы и пробелы.', 'phone');
}
if ($data['company'] === '') {
    reply(422, 'Укажите организацию.', 'company');
}
if ($type === 'f2' && $data['institution'] === '') {
    reply(422, 'Укажите тип учреждения.', 'institution');
}
if ($data['students'] !== '' && (!ctype_digit($data['students']) || (int) $data['students'] < 1 || (int) $data['students'] > 10000)) {
    reply(422, 'Число учащихся должно быть от 1 до 10 000.', 'students');
}
if ($type === 'f3' && !in_array($data['demo'], ['Онлайн', 'Очно', 'Обсудить'], true)) {
    reply(422, 'Выберите формат демонстрации.', 'demo');
}
if ($type === 'f4' && $data['document'] === '') {
    reply(422, 'Укажите запрашиваемый документ.', 'document');
}
if (!in_array($data['pricing'], ['', '1', 'on'], true)) {
    reply(422, 'Проверьте поле «КП для обоснования цены».', 'pricing');
}

// A small file-based limit is sufficient for the expected traffic and needs no database.
$rateDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'atsru-lead-rate';
if (!is_dir($rateDirectory) && !mkdir($rateDirectory, 0700, true) && !is_dir($rateDirectory)) {
    reply(503, 'Отправка временно недоступна. Попробуйте позже.');
}
$rateKey = hash('sha256', $host . '|' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
$rateFile = $rateDirectory . DIRECTORY_SEPARATOR . $rateKey;
$handle = @fopen($rateFile, 'c+');
if ($handle === false || !flock($handle, LOCK_EX)) {
    reply(503, 'Отправка временно недоступна. Попробуйте позже.');
}
$history = json_decode(stream_get_contents($handle), true);
$now = time();
$history = array_values(array_filter(is_array($history) ? $history : [], static function ($timestamp) use ($now): bool {
    return is_int($timestamp) && $timestamp > $now - 600;
}));
if (count($history) >= 10) {
    flock($handle, LOCK_UN);
    fclose($handle);
    reply(429, 'Слишком много заявок. Повторите попытку позже.');
}
$history[] = $now;
rewind($handle);
ftruncate($handle, 0);
fwrite($handle, json_encode($history));
fflush($handle);
flock($handle, LOCK_UN);
fclose($handle);

$recaptchaStatus = ats_recaptcha_verify(ats_recaptcha_config($privateConfig), $_POST['g-recaptcha-response'] ?? null);
if ($recaptchaStatus !== 200) {
    reply($recaptchaStatus, $recaptchaStatus === 503
        ? 'Проверка защиты временно недоступна. Попробуйте позже.'
        : 'Пройдите проверку защиты ещё раз.');
}
$recipient = trim((string) (getenv('ATS_LEAD_TO') ?: ($privateConfig['to'] ?? 'liap1990@gmail.com')));
$localHost = $host === 'localhost' || str_ends_with($host, '.local');
$sender = trim((string) (getenv('ATS_LEAD_FROM') ?: ($privateConfig['from'] ?? ($localHost ? 'noreply@atsru.local' : ''))));
if (filter_var($recipient, FILTER_VALIDATE_EMAIL) === false || filter_var($sender, FILTER_VALIDATE_EMAIL) === false) {
    error_log('ATS lead mail addresses are not configured.');
    reply(503, 'Отправка временно недоступна. Попробуйте позже.');
}

$data['pricing'] = in_array($data['pricing'], ['1', 'on'], true) ? 'Да' : '';
$canReply = filter_var($data['contact'], FILTER_VALIDATE_EMAIL) !== false;

// Letter blocks: heading => [label => data key]. Empty fields and empty blocks are skipped.
$blocks = [
    'КЛИЕНТ' => [
        'Имя' => 'name',
        'Email' => 'contact',
        'Телефон' => 'phone',
        'Организация' => 'company',
        'Регион' => 'region',
    ],
    'ЗАПРОС' => [
        'Продукт' => 'product',
        'Тип учреждения' => 'institution',
        'Число учащихся' => 'students',
        'Срок и бюджет' => 'project',
        'Формат демонстрации' => 'demo',
        'Документ' => 'document',
        'КП для обоснования цены' => 'pricing',
        'Комментарий' => 'message',
    ],
    'ИСТОЧНИК' => [
        'Кнопка' => 'cta',
        'Страница' => 'page',
    ],
];
$lines = ['Новая заявка: ' . $types[$type]['label']];
foreach ($blocks as $heading => $fields) {
    $rows = [];
    foreach ($fields as $label => $key) {
        if ($data[$key] !== '') {
            $rows[] = $label . ': ' . $data[$key];
        }
    }
    if ($rows !== []) {
        array_push($lines, '', $heading, ...$rows);
    }
}
if ($canReply) {
    array_push($lines, '', 'Ответить клиенту можно кнопкой «Ответить».');
}
$body = str_replace("\n", "\r\n", implode("\n", $lines));

// mail() does not encode headers: a Cyrillic subject must be sent as a MIME encoded word.
$company = preg_replace('/\s+/u', ' ', $data['company']);
if (preg_match('/^.{60}./us', $company) === 1) {
    $company = preg_replace('/^(.{60}).*$/us', '$1…', $company);
}
$subject = '=?UTF-8?B?' . base64_encode('Заявка с сайта: ' . $types[$type]['label'] . ' — ' . $company) . '?=';

$headers = [
    'From' => $sender,
    'MIME-Version' => '1.0',
    'Content-Type' => 'text/plain; charset=UTF-8',
];
if ($canReply) {
    $headers['Reply-To'] = $data['contact'];
}

// The envelope sender (-f) must match From: otherwise the hosting's system user is used,
// SPF/DMARC fail for the site domain and Gmail silently rejects the message.
if (!@mail($recipient, $subject, $body, $headers, '-f' . $sender)) {
    error_log('ATS lead mail() returned false.');
    reply(503, 'Не удалось отправить заявку. Попробуйте позже.');
}

reply(200, 'Спасибо! Заявка отправлена.');
