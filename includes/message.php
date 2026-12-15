<?php
namespace EXJE\OrderMail;

defined('ABSPATH') || exit;

const TEMPLATE_KEY = 'exje_order_mail_templates_v1';
const SEND_KEY = 'exje_order_mail_enabled_v1';
const PAGE = 'exje-order-mail';
const TRACK_PATTERN = '[A-Za-z0-9][A-Za-z0-9 -]{0,79}';

function placeholders(): array {
    return [
        'first_name' => 'Имя покупателя',
        'order_number' => 'Номер заказа',
        'tracking_number' => 'Трек-номер',
        'tracking_url' => 'Ссылка на отслеживание',
        'pickup_address' => 'Адрес самовывоза',
        'pickup_hours' => 'Часы самовывоза',
    ];
}

function tokens(string $text): array {
    preg_match_all('/\{\{([^{}]*)\}\}/u', $text, $matches);
    $left = preg_replace('/\{\{[^{}]*\}\}/u', '', $text);
    if ($left === null || strpos($left, '{{') !== false || strpos($left, '}}') !== false) {
        throw new \InvalidArgumentException('Проверьте скобки в полях шаблона.');
    }
    $keys = array_unique($matches[1]);
    foreach ($keys as $key) {
        if (!array_key_exists($key, placeholders())) {
            throw new \InvalidArgumentException('Неизвестное поле: ' . $key);
        }
    }
    return array_values($keys);
}

function defaults(): array {
    $names = [
        'russian-post' => 'Почта России',
        'cdek' => 'СДЭК',
        'unpaid' => 'Неоплаченный заказ',
        'pickup' => 'Самовывоз',
        'ebook' => 'Электронная книга Олега',
        'general' => 'Обычное сообщение',
    ];
    $items = [];
    foreach ($names as $id => $label) {
        $items[$id] = ['name'=>$label, 'subject'=>'', 'body'=>'', 'url'=>'',
            'carrier'=>in_array($id, ['russian-post','cdek'], true) ? $id : '', 'enabled'=>false];
    }
    return $items;
}

function templates(): array {
    $saved = get_option(TEMPLATE_KEY, null);
    return is_array($saved) ? $saved : defaults();
}

function str_input(array $data, string $key): string {
    return is_string($data[$key] ?? null) ? $data[$key] : '';
}

function normalize_template(array $raw): array {
    $name = sanitize_text_field(str_input($raw, 'name'));
    $subject = sanitize_text_field(str_input($raw, 'subject'));
    $body = sanitize_textarea_field(str_input($raw, 'body'));
    $url = trim(str_input($raw, 'url'));
    $carrier = str_input($raw, 'carrier');
    $enabled = !empty($raw['enabled']);
    if ($name === '' || strlen($name) > 400 || strlen($subject) > 1000
            || strlen($body) > 30000 || strlen($url) > 2000) {
        throw new \InvalidArgumentException('Проверьте название и длину полей шаблона.');
    }
    if (!in_array($carrier, ['', 'russian-post', 'cdek'], true)) {
        throw new \InvalidArgumentException('Неизвестный перевозчик.');
    }
    $keys = tokens($subject . "\n" . $body);
    if ($url !== '') {
        $parsed = wp_parse_url(str_replace('{{tracking_number}}', '123', $url));
        if (tokens($url) !== ['tracking_number'] || !is_array($parsed)
                || ($parsed['scheme'] ?? '') !== 'https' || empty($parsed['host'])
                || isset($parsed['user']) || isset($parsed['pass']) || preg_match('/[\x00-\x20]/', $url)) {
            throw new \InvalidArgumentException('Ссылка отслеживания должна начинаться с https:// и содержать {{tracking_number}}.');
        }
    }
    if ($enabled && ($subject === '' || $body === ''
            || (in_array('tracking_url', $keys, true) && $url === ''))) {
        throw new \InvalidArgumentException('Для готового шаблона заполните тему, текст и ссылку, если она используется.');
    }
    return compact('name', 'subject', 'body', 'url', 'carrier', 'enabled');
}

function manual_fields(array $template): array {
    $keys = tokens($template['subject'] . "\n" . $template['body']);
    $needed = [];
    foreach (['tracking_number', 'pickup_address', 'pickup_hours'] as $name) {
        if (in_array($name, $keys, true) || ($name === 'tracking_number' && in_array('tracking_url', $keys, true))) {
            $needed[$name] = placeholders()[$name];
        }
    }
    return $needed;
}

function valid_track(string $track): bool {
    return preg_match('/\A' . TRACK_PATTERN . '\z/D', $track) === 1;
}

function render_message(array $template, array $automatic, array $given): array {
    $values = [
        'first_name' => sanitize_text_field(str_input($automatic, 'first_name')),
        'order_number' => sanitize_text_field(str_input($automatic, 'order_number')),
    ];
    $manual = manual_fields($template);
    foreach ($manual as $key => $label) {
        $value = sanitize_text_field(str_input($given, $key));
        if ($value === '' || strlen($value) > 1000 || ($key === 'tracking_number' && !valid_track($value))) {
            throw new \InvalidArgumentException('Заполните поле «' . $label . '» корректным значением.');
        }
        $values[$key] = $value;
    }
    if (isset($values['tracking_number']) && $template['url'] !== '') {
        $values['tracking_url'] = str_replace('{{tracking_number}}', rawurlencode($values['tracking_number']), $template['url']);
    }
    $replace = [];
    foreach (tokens($template['subject'] . "\n" . $template['body']) as $key) {
        if ($key === 'first_name' && $values[$key] === '') {
            throw new \InvalidArgumentException('В заказе нет имени. Используйте шаблон без поля «Имя покупателя».');
        }
        if (!isset($values[$key]) || $values[$key] === '') {
            throw new \InvalidArgumentException('Не заполнено поле «' . placeholders()[$key] . '».');
        }
        $replace['{{' . $key . '}}'] = $values[$key];
    }
    return validate_message(strtr($template['subject'], $replace), strtr($template['body'], $replace))
        + ['manual_values'=>array_intersect_key($values, $manual)];
}

function validate_message(string $subject, string $body): array {
    $subject = trim($subject);
    $body = trim(str_replace(["\r\n", "\r"], "\n", $body));
    if ($subject === '' || $body === '' || strlen($subject) > 1000 || strlen($body) > 30000
            || preg_match('/[\x00-\x1F\x7F]/', $subject)
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $body)) {
        throw new \InvalidArgumentException('Проверьте тему и текст: пустые поля и управляющие символы не допускаются.');
    }
    if (tokens($subject . "\n" . $body)) {
        throw new \InvalidArgumentException('В письме остались неподставленные поля.');
    }
    return compact('subject', 'body');
}
