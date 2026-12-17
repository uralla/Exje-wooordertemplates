<?php
namespace EXJE\OrderMail;

defined('ABSPATH') || exit;

function menu(): void {
    $hook = add_submenu_page('woocommerce', 'Шаблоны писем', 'Шаблоны писем',
        'manage_woocommerce', PAGE, __NAMESPACE__ . '\settings_page');
    if ($hook) {
        add_action('load-' . $hook, __NAMESPACE__ . '\settings_assets');
    }
}

function admin_link(array $args = []): string {
    return add_query_arg(['page'=>PAGE] + $args, admin_url('admin.php'));
}

// WooCommerce uses this filter for both existing notes and notes added via AJAX.
add_filter('woocommerce_order_note_class', __NAMESPACE__ . '\personal_order_note_class', 10, 2);

function personal_order_note_class(array $classes, $note): array {
    $content = (string) ($note->content ?? '');
    if (empty($note->customer_note)
        && !empty($note->added_by) && 'system' !== $note->added_by
        && !in_array('system-note', $classes, true) && !in_array('customer-note', $classes, true)
        && strpos($content, 'exje-mail-note-template') === false
        && strpos(ltrim(wp_strip_all_tags($content)), 'Ручное письмо EXJE: ') !== 0) {
        $classes[] = 'exje-personal-order-note';
    }
    return $classes;
}

function notes_copy_assets(): void {
    $screen = get_current_screen();
    if (!$screen) {
        return;
    }
    $legacy = $screen->id === 'shop_order' && ($screen->action ?? '') !== 'add';
    $hpos = in_array($screen->id, ['woocommerce_page_wc-orders', 'admin_page_wc-orders'], true)
        && ($_GET['action'] ?? '') === 'edit';
    if (!$legacy && !$hpos) {
        return;
    }
    $entry = dirname(__DIR__) . '/exje-order-templates.php';
    wp_enqueue_style('exje-note-copy', plugins_url('assets/notes-copy.css', $entry), [], '0.1.9');
    wp_add_inline_style('exje-note-copy', '
        #woocommerce-order-notes ul.order_notes li.exje-personal-order-note > .note_content {
            background: gold !important; /* Override competing WooCommerce/admin note backgrounds. */
            border-color: gold;
            color: #242424;
        }
        #woocommerce-order-notes ul.order_notes li.exje-personal-order-note > .note_content::after {
            border-color: gold transparent;
        }
    ');
    wp_enqueue_script('exje-note-copy', plugins_url('assets/notes-copy.js', $entry), [], '0.1.9', true);
}

function settings_assets(): void {
    $entry = dirname(__DIR__) . '/exje-order-templates.php';
    wp_enqueue_style('exje-order-mail-settings', plugins_url('assets/settings.css', $entry), [], '0.1.5');
    wp_enqueue_script('exje-order-mail-settings', plugins_url('assets/settings.js', $entry), [], '0.1.0', true);
}

function settings_page(): void {
    if (!current_user_can('manage_woocommerce')) {
        wp_die('Недостаточно прав.');
    }
    $items = templates();
    $key = sanitize_key(str_input($_GET, 'template'));
    $item = $items[$key] ?? ['name'=>'','subject'=>'','body'=>'','url'=>'','carrier'=>'','enabled'=>false];
    if (!isset($items[$key])) {
        $key = '';
    }
    $error_key = 'exje_order_mail_notice_' . get_current_user_id();
    $error = get_transient($error_key);
    if ($error !== false) {
        delete_transient($error_key);
    }
    ?>
    <div class="wrap">
      <h1>Шаблоны писем</h1>
      <?php if ($error): ?><div class="notice notice-error"><p><?php echo esc_html($error); ?></p></div>
      <?php elseif (isset($_GET['saved'])): ?><div class="notice notice-success"><p>Сохранено.</p></div><?php endif; ?>
      <p>Письма отправляются только вручную из карточки заказа. Черновики в заказах не показываются.</p>
      <form class="exje-send-mode" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="exje_order_mail_settings">
        <input type="hidden" name="operation" value="sending">
        <?php wp_nonce_field('exje_order_mail_settings'); ?>
        <label class="exje-send-mode-option">
          <input type="checkbox" name="sending" value="1" <?php checked((bool) get_option(SEND_KEY, false)); ?>>
          <span>Разрешить реальную отправку писем из заказов</span>
        </label>
        <button type="submit" class="button button-secondary">Сохранить режим отправки</button>
      </form>
      <h2>Шаблоны</h2>
      <ul>
        <?php foreach ($items as $id => $row): ?>
        <li><a href="<?php echo esc_url(admin_link(['template'=>$id])); ?>"><?php echo esc_html($row['name']); ?></a>
          <?php echo $row['enabled'] ? '' : ' (черновик)'; ?></li>
        <?php endforeach; ?>
      </ul>
      <p><a class="button" href="<?php echo esc_url(admin_link()); ?>">Новый шаблон</a></p>
      <h2><?php echo $key ? 'Редактировать шаблон' : 'Новый шаблон'; ?></h2>
      <form class="exje-template-editor" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="exje_order_mail_settings">
        <input type="hidden" name="template" value="<?php echo esc_attr($key); ?>">
        <?php wp_nonce_field('exje_order_mail_settings'); ?>
        <div class="exje-template-field">
          <label for="exje-template-name">Внутреннее название</label>
          <input type="text" id="exje-template-name" name="name" required value="<?php echo esc_attr($item['name']); ?>">
        </div>
        <div class="exje-template-field">
          <label for="exje-template-subject">Тема письма</label>
          <input type="text" id="exje-template-subject" name="subject" value="<?php echo esc_attr($item['subject']); ?>">
        </div>
        <div class="exje-template-field">
          <label for="exje-template-body">Текст письма</label>
          <textarea rows="12" id="exje-template-body" name="body"><?php echo esc_textarea($item['body']); ?></textarea>
        </div>
        <div class="exje-template-field">
          <label for="exje-placeholder-choice">Поле для вставки</label>
          <div class="exje-template-controls">
            <select id="exje-placeholder-choice">
            <?php foreach (placeholders() as $field => $label): ?>
              <option value="{{<?php echo esc_attr($field); ?>}}"><?php echo esc_html($label); ?></option>
            <?php endforeach; ?>
            </select>
            <button type="button" id="exje-placeholder-insert" class="button">Вставить поле</button>
          </div>
        </div>
        <div class="exje-template-field">
          <label for="exje-template-carrier">Перевозчик для подстановки трека</label>
          <div class="exje-template-controls">
            <select id="exje-template-carrier" name="carrier">
              <option value="" <?php selected($item['carrier'], ''); ?>>Без перевозчика</option>
              <option value="russian-post" <?php selected($item['carrier'], 'russian-post'); ?>>Почта России</option>
              <option value="cdek" <?php selected($item['carrier'], 'cdek'); ?>>СДЭК</option>
            </select>
          </div>
        </div>
        <div class="exje-template-field">
          <label for="exje-template-url">Шаблон ссылки отслеживания <span>(необязательно)</span></label>
          <input type="text" id="exje-template-url" name="url" aria-describedby="exje-template-url-help" value="<?php echo esc_attr($item['url']); ?>">
          <p class="description" id="exje-template-url-help">HTTPS-адрес с полем {{tracking_number}}. Нужен только для поля «Ссылка на отслеживание».</p>
        </div>
        <label class="exje-template-enabled"><input type="checkbox" name="enabled" value="1" <?php checked($item['enabled']); ?>>
          Показывать этот шаблон в заказах</label>
        <div><button type="submit" class="button button-primary" name="operation" value="save">Сохранить шаблон</button></div>
      </form>
      <?php if ($key): ?>
      <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="exje_order_mail_settings">
        <input type="hidden" name="template" value="<?php echo esc_attr($key); ?>">
        <?php wp_nonce_field('exje_order_mail_settings'); ?>
        <p><label><input type="checkbox" name="confirm_delete" required> Подтверждаю удаление этого шаблона</label>
        <button class="button" name="operation" value="delete">Удалить</button></p>
      </form>
      <?php endif; ?>
      <details>
        <summary>Импорт текстов EXJE</summary>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
          <input type="hidden" name="action" value="exje_order_mail_settings">
          <input type="hidden" name="operation" value="import">
          <?php wp_nonce_field('exje_order_mail_settings'); ?>
          <p>Вставьте содержимое JSON-файла. Импорт добавляет шаблоны, но не заменяет уже заполненные.</p>
          <textarea aria-label="JSON шаблонов" class="large-text code" name="payload" rows="6" required></textarea>
          <?php submit_button('Импортировать'); ?>
        </form>
      </details>
    </div>
    <?php
}

function save_settings(): void {
    if (!current_user_can('manage_woocommerce')) {
        wp_die('Недостаточно прав.', '', ['response'=>403]);
    }
    check_admin_referer('exje_order_mail_settings');
    $data = wp_unslash($_POST);
    $key = sanitize_key(str_input($data, 'template'));
    $op = str_input($data, 'operation');
    $items = templates();
    try {
        if ($op === 'sending') {
            update_option(SEND_KEY, !empty($data['sending']), false);
        } elseif ($op === 'save') {
            if ($key !== '' && !isset($items[$key])) {
                throw new \InvalidArgumentException('Шаблон уже удалён. Откройте настройки заново.');
            }
            $key = $key ?: wp_generate_uuid4();
            $items[$key] = normalize_template($data);
            update_option(TEMPLATE_KEY, $items, false);
        } elseif ($op === 'delete' && isset($items[$key]) && !empty($data['confirm_delete'])) {
            unset($items[$key]);
            $key = '';
            update_option(TEMPLATE_KEY, $items, false);
        } elseif ($op === 'import') {
            $payload = str_input($data, 'payload');
            $json = strlen($payload) <= 180000 ? json_decode($payload, true) : null;
            if (($json['version'] ?? null) !== 1 || !is_array($json['templates'] ?? null)
                    || count($json['templates']) < 1 || count($json['templates']) > 30) {
                throw new \InvalidArgumentException('Файл импорта не подходит.');
            }
            foreach ($json['templates'] as $id => $template) {
                if (!is_string($id) || !preg_match('/\A[a-z0-9-]{1,60}\z/D', $id) || !is_array($template)) {
                    throw new \InvalidArgumentException('Неверный ID импортируемого шаблона.');
                }
                if (isset($items[$id]) && ($items[$id]['body'] !== '' || $items[$id]['subject'] !== '')) {
                    throw new \InvalidArgumentException('Шаблон «' . $items[$id]['name'] . '» уже заполнен. Импорт не применён.');
                }
                $items[$id] = normalize_template($template);
            }
            update_option(TEMPLATE_KEY, $items, false);
        } else {
            throw new \InvalidArgumentException('Неизвестное действие.');
        }
        wp_safe_redirect(admin_link(['saved'=>1, 'template'=>$key]));
    } catch (\InvalidArgumentException $e) {
        set_transient('exje_order_mail_notice_' . get_current_user_id(), $e->getMessage(), 60);
        wp_safe_redirect(admin_link(['template'=>$key]));
    }
    exit;
}

function order_allowed($order): bool {
    if (!$order instanceof \WC_Order || $order->get_type() !== 'shop_order'
        || !$order->get_id() || $order->get_status() === 'trash') {
        return false;
    }
    $type = get_post_type_object('shop_order');
    if (!$type) {
        return false;
    }
    if (current_user_can($type->cap->edit_post, $order->get_id())) {
        return true;
    }
    // HPOS can have no corresponding WP_Post. Match the WooCommerce order editor's manager fallback.
    return class_exists(\Automattic\WooCommerce\Utilities\OrderUtil::class)
        && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()
        && current_user_can($type->cap->edit_posts) && current_user_can('manage_woocommerce');
}

function track_from_order(\WC_Order $order, string $carrier): string {
    $tracks = [];
    if ($carrier !== '') {
        $rows = $order->get_meta('_wc_shipment_tracking_items', true);
        $pattern = $carrier === 'cdek' ? '/cdek|сдэк/ui' : '/russian post|russia post|pochta|почта россии/ui';
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $provider = str_input($row, 'tracking_provider') . ' ' . str_input($row, 'custom_tracking_provider');
            $track = trim(str_input($row, 'tracking_number'));
            if (preg_match($pattern, $provider) && valid_track($track)) {
                $tracks[$track] = $track;
            }
        }
    }
    $track = apply_filters('exje_order_mail_tracking_number', count($tracks) === 1 ? reset($tracks) : '', $order, $carrier);
    return is_string($track) && valid_track($track) ? $track : '';
}

function extend_order_notes(string $screen, $object): void {
    global $wp_meta_boxes;
    if (!in_array($screen, ['shop_order', 'woocommerce_page_wc-orders', 'admin_page_wc-orders'], true)) {
        return;
    }
    $order = $object instanceof \WC_Order ? $object
        : ($object instanceof \WP_Post && $object->post_type === 'shop_order' ? wc_get_order($object->ID) : null);
    if (!order_allowed($order) || empty($wp_meta_boxes[$screen])) {
        return;
    }
    // WooCommerce does not emit a hook inside its notes panel on all supported versions.
    // Decorate just the existing box, keeping its position, title and original renderer.
    foreach (array_keys($wp_meta_boxes[$screen]) as $context) {
        foreach (array_keys($wp_meta_boxes[$screen][$context]) as $priority) {
            $box = $wp_meta_boxes[$screen][$context][$priority]['woocommerce-order-notes'] ?? null;
            if (!is_array($box) || !empty($box['exje_order_mail']) || !is_callable($box['callback'] ?? null)) {
                continue;
            }
            $original = $box['callback'];
            $box['callback'] = static function ($value, $meta_box) use ($original, $order): void {
                order_box($order);
                call_user_func($original, $value, $meta_box);
            };
            $box['exje_order_mail'] = true;
            $wp_meta_boxes[$screen][$context][$priority]['woocommerce-order-notes'] = $box;
        }
    }
}

function order_box($order): void {
    static $shown = [];
    if (!order_allowed($order) || isset($shown[$order->get_id()])) {
        return;
    }
    $shown[$order->get_id()] = true;
    $items = array_filter(templates(), static function ($item) {return !empty($item['enabled']);});
    if (!$items) {
        echo '<div class="notice notice-info inline"><p><strong>Сообщение покупателю.</strong> Нет активных шаблонов.';
        if (current_user_can('manage_woocommerce')) {
            echo ' <a href="' . esc_url(admin_link()) . '">Открыть шаблоны писем</a>.';
        }
        echo '</p></div>';
        return;
    }
    $entry = dirname(__DIR__) . '/exje-order-templates.php';
    wp_enqueue_style('exje-order-mail-order', plugins_url('assets/order.css', $entry), [], '0.1.3');
    wp_enqueue_script('exje-order-mail-order', plugins_url('assets/order.js', $entry), [], '0.1.3', true);
    $json = [];
    foreach ($items as $id => $item) {
        $fields = manual_fields($item);
        $json[$id] = ['fields'=>$fields, 'track'=>isset($fields['tracking_number'])
            ? track_from_order($order, $item['carrier']) : ''];
    }
    ?>
    <div class="exje-order-mail-control">
      <button type="button" class="button exje-order-mail-toggle" id="exje-order-mail-toggle"
              aria-expanded="false" aria-controls="exje-order-mail" disabled>Шаблоны писем</button>
    <div id="exje-order-mail" hidden data-order="<?php echo esc_attr($order->get_id()); ?>"
         data-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
         data-nonce="<?php echo esc_attr(wp_create_nonce('exje_order_mail_' . $order->get_id())); ?>"
         data-sending="<?php echo get_option(SEND_KEY, false) ? '1' : '0'; ?>"
         data-templates="<?php echo esc_attr(wp_json_encode($json)); ?>">
      <?php if (!get_option(SEND_KEY, false)): ?>
        <p>Сейчас разрешён только предпросмотр. Отправка отключена в настройках шаблонов.</p>
      <?php endif; ?>
      <p><label>Шаблон <select data-exje-template style="max-width:100%">
        <option value="">Выберите…</option>
        <?php foreach ($items as $id => $item): ?>
          <option value="<?php echo esc_attr($id); ?>"><?php echo esc_html($item['name']); ?></option>
        <?php endforeach; ?>
      </select></label></p>
      <div data-exje-fields></div>
      <p><button type="button" class="button" data-exje-preview disabled>Предпросмотр</button></p>
      <div data-exje-message hidden>
        <p>Получатель: <strong data-exje-to></strong></p>
        <p><label>Тема<br><input type="text" class="large-text" data-exje-subject></label></p>
        <p><label>Текст письма<br><textarea class="large-text" rows="12" data-exje-body></textarea></label></p>
        <p><button type="button" class="button button-primary" data-exje-send disabled>Отправить покупателю</button></p>
      </div>
      <p data-exje-status role="status" aria-live="polite"></p>
    </div>
    </div>
    <?php
}

function ajax_context(): array {
    $d = wp_unslash($_POST);
    $raw = str_input($d, 'order_id');
    $id = preg_match('/\A[0-9]+\z/D', $raw) ? (int) $raw : 0;
    $nonce = str_input($d, 'nonce');
    $order = $id && wp_verify_nonce($nonce, 'exje_order_mail_' . $id) ? wc_get_order($id) : null;
    if (!order_allowed($order)) {
        wp_send_json_error('Нет доступа к заказу. Обновите страницу.', 403);
    }
    $recipient = trim($order->get_billing_email());
    if (!is_email($recipient)) {
        wp_send_json_error('В заказе нет корректного email покупателя.', 422);
    }
    return [$d, $order, $recipient];
}

function ajax_preview(): void {
    [$d, $order, $recipient] = ajax_context();
    $id = sanitize_key(str_input($d, 'template'));
    $item = templates()[$id] ?? null;
    if (!$item || empty($item['enabled'])) {
        wp_send_json_error('Этот шаблон сейчас недоступен.', 422);
    }
    try {
        $given = is_array($d['fields'] ?? null) ? $d['fields'] : [];
        $message = render_message($item, ['first_name'=>$order->get_billing_first_name(),
            'order_number'=>(string) $order->get_order_number()], $given);
        $token = wp_generate_uuid4();
        if (!set_transient('exje_order_mail_preview_' . $token, [
            'user'=>get_current_user_id(), 'order'=>$order->get_id(),
            'recipient'=>$recipient, 'template'=>$id,
            'template_hash'=>hash('sha256', wp_json_encode($item)),
            'manual_values'=>$message['manual_values'],
        ], 15 * MINUTE_IN_SECONDS)) {
            throw new \InvalidArgumentException('Не удалось создать предпросмотр. Попробуйте ещё раз.');
        }
        unset($message['manual_values']);
        wp_send_json_success($message + compact('recipient', 'token'));
    } catch (\InvalidArgumentException $e) {
        wp_send_json_error($e->getMessage(), 422);
    }
}

function note_field_line(string $label, string $value): string {
    return esc_html($label) . ': <strong>' . esc_html($value) . '</strong>';
}

function mail_note_heading(string $template, bool $accepted): string {
    $heading = '<span class="exje-mail-note-template">Шаблон: ' . esc_html($template) . '</span>';
    if (!$accepted) {
        $heading .= "\n<strong class=\"exje-mail-note-error\">Ошибка: почтовая система не подтвердила приём письма.</strong>";
    }
    return $heading;
}

function format_legacy_mail_fields(string $content): string {
    $marker = "\nПоля предпросмотра: ";
    $position = strrpos($content, $marker);
    if ($position === false) {
        return $content;
    }

    $labels = placeholders();
    $labels = array_intersect_key($labels, array_flip(['tracking_number', 'pickup_address', 'pickup_hours']));
    $alternatives = implode('|', array_map(static function (string $label): string {
        return preg_quote($label, '/');
    }, $labels));
    $tail = substr($content, $position + strlen($marker));
    $parts = preg_split('/; (?=(?:' . $alternatives . '): )/u', $tail);
    if (!$parts || count($parts) > count($labels)) {
        return $content;
    }
    $lines = [];
    foreach ($parts as $part) {
        if (!preg_match('/\A(' . $alternatives . '): ([^\r\n]+)\z/uD', $part, $match)
            || isset($lines[$match[1]])) {
            return $content;
        }
        $lines[$match[1]] = note_field_line($match[1], html_entity_decode($match[2], ENT_QUOTES, 'UTF-8'));
    }
    return substr($content, 0, $position) . "\n" . implode("\n", $lines);
}

function format_legacy_mail_note(array $note): array {
    $content = str_input($note, 'content');
    if (!is_admin() || ($note['customer_note'] ?? true) || strpos($content, 'Ручное письмо EXJE: ') !== 0) {
        return $note;
    }

    $content = format_legacy_mail_fields($content);
    $lines = explode("\n", $content, 2);
    $pattern = '/\AРучное письмо EXJE: (принято почтовой системой|почтовая система не подтвердила приём)'
        . '\. Шаблон: (.+)\. Менеджер: .+\. Время: \d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2} [^\r\n]+\.\z/uD';
    if (preg_match($pattern, $lines[0], $match)) {
        $lines[0] = mail_note_heading(html_entity_decode($match[2], ENT_QUOTES, 'UTF-8'),
            $match[1] === 'принято почтовой системой');
    }
    $note['content'] = implode("\n", $lines);
    return $note;
}

function ajax_send(): void {
    [$d, $order, $recipient] = ajax_context();
    if (!get_option(SEND_KEY, false)) {
        wp_send_json_error('Отправка отключена в настройках.', 403);
    }
    $token = str_input($d, 'token');
    if (!preg_match('/\A[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}\z/D', $token)) {
        wp_send_json_error('Сначала сделайте предпросмотр.', 422);
    }
    try {
        $message = validate_message(str_input($d, 'subject'), str_input($d, 'body'));
    } catch (\InvalidArgumentException $e) {
        wp_send_json_error($e->getMessage(), 422);
    }
    $key = 'exje_order_mail_preview_' . $token;
    $preview = get_transient($key);
    $item = is_array($preview) ? (templates()[$preview['template']] ?? null) : null;
    if (!$item || empty($item['enabled']) || $preview['user'] !== get_current_user_id()
        || $preview['order'] !== $order->get_id() || $preview['recipient'] !== $recipient
        || !hash_equals($preview['template_hash'], hash('sha256', wp_json_encode($item)))) {
        wp_send_json_error('Предпросмотр истёк, уже использован или данные изменились. Проверьте письмо заново.', 409);
    }
    $lock = 'exje_order_mail_lock_' . $token;
    if (!add_option($lock, '1', '', false)) {
        wp_send_json_error('Письмо уже обрабатывается. Проверьте заметки заказа.', 409);
    }
    $accepted = false;
    $logged = false;
    $consumed = false;
    try {
        // A replay cannot send after another worker consumes this one-time preview.
        if (get_transient($key) === $preview && delete_transient($key)) {
            $consumed = true;
            try {
                $accepted = wp_mail($recipient, $message['subject'], $message['body'],
                    ['Content-Type: text/plain; charset=UTF-8']);
            } catch (\Throwable $e) {
                $accepted = false;
            }
            $note = mail_note_heading($item['name'], $accepted);
            // Use the validated input bound to this preview, never fields submitted with Send.
            // The final text is editable; the note identifies these as preview values.
            $fields = [];
            $values = is_array($preview['manual_values'] ?? null) ? $preview['manual_values'] : [];
            foreach (manual_fields($item) as $field => $label) {
                $value = str_input($values, $field);
                if ($value !== '') {
                    $fields[] = note_field_line($label, $value);
                }
            }
            if ($fields) {
                $note .= "\n" . implode("\n", $fields);
            }
            try {
                $logged = (bool) $order->add_order_note($note, 0, true);
            } catch (\Throwable $e) {
                $logged = false;
            }
        }
    } finally {
        delete_option($lock);
    }
    if ($accepted) {
        wp_send_json_success($logged ? 'Письмо принято почтовой системой. В заказе есть внутренняя заметка.'
            : 'Письмо принято почтовой системой, но заметка не сохранена. Не отправляйте его повторно.');
    }
    if (!$consumed) {
        wp_send_json_error('Этот предпросмотр уже использован. Проверьте заметки заказа.', 409);
    }
    wp_send_json_error('Почтовая система не подтвердила приём. Проверьте журнал почты перед повтором.', 502);
}
