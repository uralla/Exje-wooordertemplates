<?php
// Runs the production render/preview/send handlers with a fake order and no mail transport.
define('ABSPATH', __DIR__);
define('MINUTE_IN_SECONDS', 60);
class JsonReply extends Exception {
    public $ok, $data, $status;
    public function __construct($ok, $data, $status = 200) {$this->ok = $ok; $this->data = $data; $this->status = $status;}
}
class WC_Order {
    public $email = 'test@example.invalid';
    public $notes = [];
    public function get_type() { return 'shop_order'; }
    public function get_id() { return 12; }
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
function get_post_type_object($v){return (object)['cap'=>(object)['edit_post'=>'edit_shop_order']];}
function current_user_can($permission,...$args){return $GLOBALS['allow'] && $permission==='edit_shop_order' && $args===[12];}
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
require __DIR__.'/../includes/message.php';
require __DIR__.'/../includes/admin.php';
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
same($preview->data['subject'],'Заказ 654');
same(substr_count($preview->data['body'],'AB 123'),2);
same(strpos($preview->data['body'],'https://example.invalid/track/AB%20123')!==false,true);
same(count($sent),0);
$send=$preview->data;
$send['recipient']='other@example.invalid'; // Cannot override billing email.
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
same(endpoint('send',$send)->status,409);
same(count($sent),1);
$fail=endpoint('preview',['template'=>'demo','fields'=>['tracking_number'=>'AB 123']]);
$deliver=false;
same(endpoint('send',$fail->data)->status,502);
same(count($order->notes),2);
same(endpoint('send',$fail->data)->status,409);
same(count($sent),2);
try {
    normalize_template(['name'=>'Тест','body'=>'{{wrong}}']);
    throw new Exception('Unknown field accepted');
} catch (InvalidArgumentException $expected) {}
echo "OK: permissions, nonce, preview, fields, recipient changes, edited mail, duplicate, failure, internal notes\n";
