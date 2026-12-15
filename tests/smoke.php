<?php
// Runs the production render/preview/send handlers with a fake order and no mail transport.
define('ABSPATH', __DIR__);
define('MINUTE_IN_SECONDS', 60);
class JsonReply extends Exception {
    public $ok, $data, $status;
    public function __construct($ok, $data, $status = 200) {$this->ok = $ok; $this->data = $data; $this->status = $status;}
}
class WooCommerce {}
class WP_Post { public $ID=12; public $post_type='shop_order'; }
class TestOrderUtil {
    public static function custom_orders_table_usage_is_enabled() { return $GLOBALS['hpos']; }
}
class_alias(TestOrderUtil::class, 'Automattic\\WooCommerce\\Utilities\\OrderUtil');
class WC_Order {
    public $id = 12;
    public $status = 'processing';
    public function get_status() { return $this->status; }
    public $email = 'test@example.invalid';
    public $notes = [];
    public function get_type() { return 'shop_order'; }
    public function get_id() { return $this->id; }
    public function get_billing_email() { return $this->email; }
    public function get_billing_first_name() { return 'Анна'; }
    public function get_order_number() { return 654; }
    public function add_order_note($note, $public, $user) {
        if ($public) throw new Exception('Public note');
        $this->notes[] = $note;
        return 1;
    }
    public function get_meta($key, $single) { return [['tracking_provider'=>'cdek', 'tracking_number'=>'AB 123']]; }
}
$options = $transients = $sent = [];
$allow = $deliver = true;
$hpos = $manager = $list_access = false;
$hooks = [];
$order = new WC_Order();
function get_option($k,$d=false){return $GLOBALS['options'][$k]??$d;}
function add_option($k,$v,$unused='',$autoload=false){if(isset($GLOBALS['options'][$k]))return false;$GLOBALS['options'][$k]=$v;return true;}
function delete_option($k){unset($GLOBALS['options'][$k]);return true;}
function get_transient($k){return $GLOBALS['transients'][$k]??false;}
function set_transient($k,$v,$ttl){$GLOBALS['transients'][$k]=$v;return true;}
function delete_transient($k){if(!isset($GLOBALS['transients'][$k]))return false;unset($GLOBALS['transients'][$k]);return true;}
function sanitize_text_field($v){return trim(preg_replace('/\s+/u',' ',strip_tags($v)));}
function sanitize_textarea_field($v){return trim(strip_tags($v));}
function wp_parse_url($v){return parse_url($v);}
function wp_generate_uuid4(){static $n=0;return sprintf('00000000-0000-4000-8000-%012x',++$n);}
function wp_json_encode($v){return json_encode($v);}
function wp_unslash($v){return $v;}
function wp_verify_nonce($v,$a){return $v==='yes' && $a==='exje_order_mail_12';}
function wc_get_order($v){return $v===12 ? $GLOBALS['order'] : null;}
function get_post_type_object($v){return (object)['cap'=>(object)['edit_post'=>'edit_shop_order','edit_posts'=>'edit_shop_orders']];}
function current_user_can($permission,...$args){
    if ($permission === 'manage_woocommerce') return $GLOBALS['manager'];
    if ($permission === 'edit_shop_orders') return $GLOBALS['list_access'];
    return $GLOBALS['allow'] && $permission==='edit_shop_order' && $args===[12];
}
function add_action($name,$callback,$priority=10,$accepted_args=1){$GLOBALS['hooks'][$name][]=$callback;}
function add_filter($name,$callback,$priority=10,$accepted_args=1){$GLOBALS['filters'][$name][]=$callback;}
function is_admin(){return $GLOBALS['on_admin'] ?? true;}
function wp_enqueue_script(...$args){}
function wp_enqueue_style(...$args){}
function plugins_url($path,$file){return 'https://example.invalid/' . $path;}
function admin_url($path){return 'https://example.invalid/wp-admin/' . $path;}
function add_query_arg($args,$url){return $url . '?' . http_build_query($args);}
function esc_attr($value){return htmlspecialchars((string) $value,ENT_QUOTES);}
function esc_url($value){return esc_attr($value);}
function esc_html($value){return esc_attr($value);}
function wp_create_nonce($action){return 'yes';}
function run_hook($name,...$args){
    ob_start();
    foreach($GLOBALS['hooks'][$name]??[] as $callback){$callback(...$args);}
    return ob_get_clean();
}
function is_email($e){return filter_var($e,FILTER_VALIDATE_EMAIL);}
function get_current_user_id(){return 15;}
function wp_get_current_user(){return (object)['user_login'=>'test-manager'];}
function wp_send_json_error($data,$status){throw new JsonReply(false,$data,$status);}
function wp_send_json_success($data){throw new JsonReply(true,$data);}
function wp_mail($to,$subject,$body,$headers){$GLOBALS['sent'][]=compact('to','subject','body','headers');return $GLOBALS['deliver'];}
function wp_date($format){return '2026-12-15 12:00:00 +05';}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
function apply_filters($k,$v,...$args){return $v;}
function same($a,$b){if($a!==$b){throw new Exception(var_export([$a,$b],true));}}
function endpoint($name,$data){
    $_POST=$data+['order_id'=>'12','nonce'=>'yes'];
    try { call_user_func('EXJE\\OrderMail\\ajax_' . $name); }
    catch (JsonReply $r) { return $r; }
    throw new Exception('No JSON reply');
}
require __DIR__.'/../exje-order-templates.php';
run_hook('plugins_loaded');
use function EXJE\OrderMail\normalize_template;
use function EXJE\OrderMail\manual_fields;
use function EXJE\OrderMail\track_from_order;

$t=normalize_template(['name'=>'Трек', 'subject'=>'Заказ {{order_number}}',
    'body'=>"{{first_name}}: {{tracking_number}}\nСсылка: {{tracking_url}}\nВаш трек: {{tracking_number}}",
    'url'=>'https://example.invalid/track/{{tracking_number}}', 'carrier'=>'cdek', 'enabled'=>true]);
$options[EXJE\OrderMail\TEMPLATE_KEY]=['demo'=>$t];
same(array_keys(manual_fields($t)),['tracking_number']);
same(track_from_order($order,'cdek'),'AB 123');
same(track_from_order($order,'russian-post'),'');
same(endpoint('preview',['template'=>'demo','nonce'=>'no'])->status,403);
$allow=false;
same(endpoint('preview',['template'=>'demo'])->status,403);
$allow=true;
same(endpoint('preview',['template'=>'demo'])->status,422);
$preview=endpoint('preview',['template'=>'demo','fields'=>['tracking_number'=>'AB 123']]);
same($preview->ok,true);
same(isset($preview->data['manual_values']),false);
same(count($order->notes),0);
same($preview->data['subject'],'Заказ 654');
same(substr_count($preview->data['body'],'AB 123'),2);
same(strpos($preview->data['body'],'https://example.invalid/track/AB%20123')!==false,true);
same(count($sent),0);
$send=$preview->data;
$send['recipient']='other@example.invalid'; // Cannot override billing email.
$send['fields']=['tracking_number'=>'WRONG-TRACK']; // Cannot override preview values in the note.
$send['body'].="\nИндивидуальная строка менеджера.";
same(endpoint('send',$send)->status,403);
$options[EXJE\OrderMail\SEND_KEY]=true;
$order->email='new@example.invalid';
same(endpoint('send',$send)->status,409);
$order->email='test@example.invalid';
same(endpoint('send',array_replace($send,['subject'=>"Заказ\r\nBcc: other@example.invalid"]))->status,422);
same(endpoint('send',$send)->ok,true);
same($sent[0]['to'],'test@example.invalid');
same($sent[0]['body'],$send['body']);
same(count($order->notes),1);
same(strpos($order->notes[0],'Трек-номер: <strong>AB 123</strong>')!==false,true);
same(strpos($order->notes[0],'Поля предпросмотра:'),false);
same(strpos($order->notes[0],'exje-mail-note-template')!==false,true);
foreach (['почтовой системой','Менеджер:','GMT+0500','exje-mail-note-error'] as $unwanted) {
    same(strpos($order->notes[0],$unwanted),false);
}
same(strpos($order->notes[0],'WRONG-TRACK'),false);
same(strpos($order->notes[0],'example.invalid'),false);
same(strpos($order->notes[0],'Индивидуальная строка менеджера'),false);
same(endpoint('send',$send)->status,409);
same(count($sent),1);
$fail=endpoint('preview',['template'=>'demo','fields'=>['tracking_number'=>'AB 123']]);
$deliver=false;
same(endpoint('send',$fail->data)->status,502);
same(count($order->notes),2);
same(strpos($order->notes[1],'<strong class="exje-mail-note-error">Ошибка: почтовая система не подтвердила приём письма.</strong>')!==false,true);
same(endpoint('send',$fail->data)->status,409);
same(count($sent),2);
$options[EXJE\OrderMail\TEMPLATE_KEY]['pickup']=normalize_template([
    'name'=>'Самовывоз', 'subject'=>'Заказ {{order_number}}',
    'body'=>'{{pickup_address}}. {{pickup_hours}}', 'enabled'=>true,
]);
$pickup=endpoint('preview',['template'=>'pickup','fields'=>[
    'pickup_address'=>'Пункт & склад', 'pickup_hours'=>'11:00–20:00', 'first_name'=>'IGNORE',
]]);
$deliver=true;
same(endpoint('send',$pickup->data)->ok,true);
same(strpos($order->notes[2],"Адрес самовывоза: <strong>Пункт &amp; склад</strong>\nЧасы самовывоза: <strong>11:00–20:00</strong>")!==false,true);
same(strpos($order->notes[2],'IGNORE'),false);
same(strpos($order->notes[2],'Номер заказа:'),false);
try {
    normalize_template(['name'=>'Тест','body'=>'{{wrong}}']);
    throw new Exception('Unknown field accepted');
} catch (InvalidArgumentException $expected) {}
echo "OK: permissions, nonce, preview, fields, recipient changes, edited mail, duplicate, failure, internal notes\n";

function render_notes($screen, $object) {
    $id='woocommerce-order-notes';
    $callback=static function ($object, $args) {
        same($args['args'], ['native'=>true]);
        echo '<div id="native-note">Добавить примечание</div>';
    };
    $GLOBALS['wp_meta_boxes'][$screen]=['side'=>['default'=>[$id=>[
        'id'=>$id, 'title'=>'Примечания', 'callback'=>$callback, 'args'=>['native'=>true],
    ]]]];
    for ($i=0;$i<2;$i++) { same(run_hook('add_meta_boxes',$screen,$object),''); }
    $box=$GLOBALS['wp_meta_boxes'][$screen]['side']['default'][$id];
    same($box['title'],'Примечания');
    ob_start();
    $box['callback']($object,$box);
    $output=ob_get_clean();
    same(substr_count($output,'id="native-note"'),1);
    return $output;
}
$options[EXJE\OrderMail\SEND_KEY]=false;
$html=render_notes('shop_order',new WP_Post());
same(substr_count($html,'Написать покупателю'),1);
same(strpos($html,'type="button" class="button exje-order-mail-toggle"')!==false,true);
same(strpos($html,'aria-expanded="false" aria-controls="exje-order-mail"')!==false,true);
same(strpos($html,'id="exje-order-mail" hidden')!==false,true);
same(strpos($html,'data-exje-template')<strpos($html,'id="native-note"'),true);
same(strpos($html,'data-sending="0"')!==false,true);
$order->id=13;
$allow=false;
$manager=true;
$list_access=true;
same(strpos(render_notes('shop_order',$order),'Написать покупателю'),false);
$hpos=true;
$list_access=false;
same(strpos(render_notes('woocommerce_page_wc-orders',$order),'Написать покупателю'),false);
$list_access=true;
same(strpos(render_notes('woocommerce_page_wc-orders',$order),'data-exje-template')!==false,true);
$order->id=14;
$order->status='trash';
same(strpos(render_notes('woocommerce_page_wc-orders',$order),'Написать покупателю'),false);
$order->status='processing';
same(strpos(render_notes('post',$order),'Написать покупателю'),false);
$options[EXJE\OrderMail\TEMPLATE_KEY]=[];
$html=render_notes('admin_page_wc-orders',$order);
same(strpos($html,'Нет активных шаблонов')!==false,true);
same(strpos($html,'Открыть шаблоны писем')!==false,true);
echo "OK: composer inside native notes, no duplicates, legacy and HPOS access, empty templates\n";

$format_note=$GLOBALS['filters']['woocommerce_get_order_note'][0];
$legacy=['content'=>"Ручное письмо EXJE: принято почтовой системой.\nПоля предпросмотра: Трек-номер: 12345", 'customer_note'=>false];
same($format_note($legacy)['content'],"Ручное письмо EXJE: принято почтовой системой.\nТрек-номер: <strong>12345</strong>");
$legacy_pickup=['content'=>"Ручное письмо EXJE: тест.\nПоля предпросмотра: Адрес самовывоза: Пункт &amp; склад; Часы самовывоза: 11:00–20:00", 'customer_note'=>false];
same($format_note($legacy_pickup)['content'],"Ручное письмо EXJE: тест.\nАдрес самовывоза: <strong>Пункт &amp; склад</strong>\nЧасы самовывоза: <strong>11:00–20:00</strong>");
$public=array_replace($legacy,['customer_note'=>true]);
same($format_note($public),$public);
$third_party=array_replace($legacy,['content'=>"Иное уведомление.\nПоля предпросмотра: Трек-номер: 12345"]);
same($format_note($third_party),$third_party);
$old_header='Ручное письмо EXJE: принято почтовой системой. Шаблон: Почта России. Менеджер: test. Время: 2026-12-15 14:58:26 GMT+0500.';
$old_track=['content'=>$old_header . "\nТрек-номер: <strong>12345</strong>", 'customer_note'=>false];
same($format_note($old_track)['content'],"<span class=\"exje-mail-note-template\">Шаблон: Почта России</span>\nТрек-номер: <strong>12345</strong>");
$old_failure=array_replace($old_track,['content'=>str_replace('принято почтовой системой','почтовая система не подтвердила приём',$old_track['content'])]);
same(strpos($format_note($old_failure)['content'],'exje-mail-note-error')!==false,true);
$GLOBALS['on_admin']=false;
same($format_note($legacy),$legacy);
echo "OK: legacy display only for private EXJE notes in wp-admin\n";
