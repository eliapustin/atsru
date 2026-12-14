<?php
// Private mail settings for the contact forms (wp-content/themes/ats-site/api/lead.php).
// Save as atsru-lead-config.php one level ABOVE the WordPress root, never inside it:
//   /www/atsru-lead-config.php          <- this file
//   /www/aviatechnosoft.ru/wp-config.php <- WordPress root
// Do not commit the real file. ATS_LEAD_TO / ATS_LEAD_FROM / ATS_LEAD_TIMING_SECRET environment variables override it.
return [
    // Where requests are delivered.
    'to' => 'liap1990@gmail.com',
    // Sender: a mailbox on the site's own domain that the hosting may send from (SPF/DKIM).
    // Never use @gmail.com or @yandex.ru here.
    'from' => 'no-reply@aviatechnosoft.ru',
    // Time-to-Submit антибот-токен (обязательно): HMAC-подпись формы. Секрет не публиковать.
    // Без секрета отправка форм отвечает 503 (api/lead.php).
    // Переменная окружения ATS_LEAD_TIMING_SECRET переопределяет это значение.
    'lead_timing_secret' => '',
    // reCAPTCHA: заполните ВСЕ три значения для включения. Секрет не публиковать.
    // Переменные окружения: ATS_RECAPTCHA_SITE_KEY, ATS_RECAPTCHA_SECRET_KEY,
    // ATS_RECAPTCHA_HOSTNAMES (домены через запятую, без протокола и пути).
    'recaptcha_site_key' => '',
    'recaptcha_secret_key' => '',
    'recaptcha_hostnames' => '',
];
