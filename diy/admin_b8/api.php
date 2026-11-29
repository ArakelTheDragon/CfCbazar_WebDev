<?php
/**
 * CfCbazar Generic 8-bit In / 8-bit Out Learning API — v3
 * Install as: /diy/admin_8bit/api.php
 *
 * Contract remains application-independent: one 8-bit input -> one 8-bit output.
 * Actions: ping, stats, predict, learn, batch_learn, retrain, reset.
 */
declare(strict_types=1);
ob_start();
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

$projectRoot = dirname(__DIR__, 2);
$reusablePath = $projectRoot . '/includes/reusable.php';
if (!is_file($reusablePath)) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success'=>false,'error'=>'Missing /includes/reusable.php']);
    exit;
}
require_once $reusablePath;

define('B8_DATA_DIR', __DIR__ . '/data');
define('B8_MODEL_FILE', B8_DATA_DIR . '/model_8bit.json');
define('B8_HISTORY_FILE', B8_DATA_DIR . '/history_8bit.json');
define('B8_VOCAB_FILE', B8_DATA_DIR . '/vocab_8bit.json');
define('B8_LOCK_FILE', B8_DATA_DIR . '/model.lock');
define('B8_HISTORY_LIMIT', 20000);

function b8_respond(int $status, array $data): never {
    while (ob_get_level() > 0) ob_end_clean();
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT);
    exit;
}
function b8_storage(): void {
    if (!is_dir(B8_DATA_DIR) && !@mkdir(B8_DATA_DIR, 0750, true) && !is_dir(B8_DATA_DIR))
        b8_respond(500,['success'=>false,'error'=>'Cannot create API data directory.']);
}
function b8_read(string $file, array $default): array {
    if (!is_file($file)) return $default;
    $raw=@file_get_contents($file);
    if (!is_string($raw)) b8_respond(500,['success'=>false,'error'=>'Cannot read data file: '.basename($file)]);
    $decoded=json_decode($raw,true);
    if (!is_array($decoded)) b8_respond(500,['success'=>false,'error'=>'Invalid JSON in '.basename($file).'; file preserved. Repair or restore it before writing.']);
    return $decoded;
}
function b8_write(string $file,array $data): bool {
    $json=json_encode($data,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT);
    if (!is_string($json)) return false;
    $tmp=$file.'.tmp.'.bin2hex(random_bytes(5));
    if (@file_put_contents($tmp,$json."\n",LOCK_EX)===false) return false;
    @chmod($tmp,0640);
    if (!@rename($tmp,$file)){@unlink($tmp);return false;}
    return true;
}
function b8_save(array $model,array $history,array $vocab): void {
    $model['updated_at']=gmdate('c');
    if (!b8_write(B8_MODEL_FILE,$model)||!b8_write(B8_HISTORY_FILE,$history)||!b8_write(B8_VOCAB_FILE,$vocab))
        b8_respond(500,['success'=>false,'error'=>'Could not save all model files. Check PHP write permissions.']);
}
function b8_defaults(): array {
    return [
      ['version'=>'3.0.0-8in8out','input_bits'=>8,'output_bits'=>8,'max_states'=>256,'total_updates'=>0,'updated_at'=>gmdate('c'),'state_mappings'=>[]],
      ['samples'=>[]],['chars'=>[]]
    ];
}
function b8_load(): array {
    b8_storage();[$dm,$dh,$dv]=b8_defaults();
    $m=b8_read(B8_MODEL_FILE,$dm);$h=b8_read(B8_HISTORY_FILE,$dh);$v=b8_read(B8_VOCAB_FILE,$dv);
    $m=array_merge($dm,$m);$h=array_merge($dh,$h);$v=array_merge($dv,$v);
    if(!is_array($m['state_mappings'])||!is_array($h['samples'])||!is_array($v['chars']))
       b8_respond(500,['success'=>false,'error'=>'Model data structure is invalid; files were not overwritten.']);
    return [$m,$h,$v];
}
function b8_parse_input(mixed $raw): ?string {
    if(is_int($raw)) return $raw>=0&&$raw<=255?str_pad(decbin($raw),8,'0',STR_PAD_LEFT):null;
    if(is_array($raw)){if(count($raw)!==8)return null;$s='';foreach($raw as $v){$v=(string)$v;if($v!=='0'&&$v!=='1')return null;$s.=$v;}return $s;}
    if(!is_string($raw))return null;$s=trim($raw);
    if(preg_match('/^[01]{8}$/',$s))return $s;
    $s=preg_replace('/^0x/i','',$s);
    if(preg_match('/^[a-f0-9]{1,2}$/i',$s))return str_pad(decbin(hexdec($s)),8,'0',STR_PAD_LEFT);
    return null;
}
function b8_parse_output(mixed $raw): ?int {
    if(is_int($raw))return $raw>=0&&$raw<=255?$raw:null;
    if(!is_string($raw))return null;
    if(strlen($raw)===1)return ord($raw);
    $s=trim($raw);
    if(preg_match('/^[01]{8}$/',$s))return bindec($s);
    if(preg_match('/^0x([a-f0-9]{1,2})$/i',$s,$m))return hexdec($m[1]);
    if(preg_match('/^[a-f0-9]{2}$/i',$s))return hexdec($s);
    if(strlen($s)===1)return ord($s);
    return null;
}
function b8_byte(int $v): array {
    $v&=255;return ['out_bits'=>str_pad(decbin($v),8,'0',STR_PAD_LEFT),'out_hex'=>strtoupper(str_pad(dechex($v),2,'0',STR_PAD_LEFT)),'out_dec'=>$v,'char'=>$v>=32&&$v<=126?chr($v):''];
}
function b8_rebuild(array $history): array {
    $counts=[];
    foreach($history['samples'] as $s){$v=(int)($s['out_dec']??-1);if($v>=32&&$v<=126)$counts[chr($v)]=($counts[chr($v)]??0)+1;}
    arsort($counts);$chars=[];
    foreach($counts as $ch=>$n)$chars[]=['char'=>$ch,'out_hex'=>strtoupper(str_pad(dechex(ord($ch)),2,'0',STR_PAD_LEFT)),'count'=>$n];
    return ['chars'=>$chars];
}
function b8_train(array &$model,array &$history,string $input,int $output,bool $overwrite=false): array {
    $key=$input;$old=$model['state_mappings'][$key]??['votes'=>[],'updates'=>0];
    $votes=is_array($old['votes']??null)?$old['votes']:[];
    if(!$votes && isset($old['out_dec']))$votes[(string)(int)$old['out_dec']]=max(1,(int)($old['updates']??1));
    if($overwrite)$votes=[(string)$output=>1];else $votes[(string)$output]=(int)($votes[(string)$output]??0)+1;
    arsort($votes,SORT_NUMERIC);$max=max($votes);$leaders=array_keys(array_filter($votes,fn($n)=>(int)$n===$max));
    $winner=(int)$leaders[0];$total=array_sum($votes);$payload=b8_byte($winner);
    $model['state_mappings'][$key]=array_merge($payload,[
      'in_dec'=>bindec($input),'votes'=>$votes,'updates'=>$total,
      'confidence'=>round($max/max(1,$total),3),'ambiguous'=>count($leaders)>1,
      'updated_at'=>gmdate('c')
    ]);
    $model['total_updates']=(int)$model['total_updates']+1;
    $history['samples'][]=['in_bits'=>$input,'in_dec'=>bindec($input),'out_dec'=>$output,'out_hex'=>b8_byte($output)['out_hex'],'learned_at'=>gmdate('c')];
    if(count($history['samples'])>B8_HISTORY_LIMIT)$history['samples']=array_slice($history['samples'],-B8_HISTORY_LIMIT);
    return ['winner'=>$winner,'ambiguous'=>count($leaders)>1,'confidence'=>round($max/max(1,$total),3),'updates'=>$total];
}
function b8_predict(array $model,string $input): array {
    if(isset($model['state_mappings'][$input])){
       $e=$model['state_mappings'][$input];$out=b8_byte((int)($e['out_dec']??0));
       return array_merge($out,['match_type'=>'exact','confidence'=>(float)($e['confidence']??1),'ambiguous'=>(bool)($e['ambiguous']??false),'hamming_distance'=>0,'matched_in_bits'=>$input]);
    }
    $best=null;$distBest=9;
    foreach($model['state_mappings'] as $bits=>$entry){
       if(!is_string($bits)||!preg_match('/^[01]{8}$/',$bits)||!is_array($entry))continue;
       $d=0;for($i=0;$i<8;$i++)if($bits[$i]!==$input[$i])$d++;
       if($d<$distBest){$distBest=$d;$best=[$bits,$entry];}
       elseif($d===$distBest&&$best!==null){
          // Equal-distance neighbors with different outputs are unsafe to infer from.
          if((int)($entry['out_dec']??0)!==(int)($best[1]['out_dec']??0))$best=['ambiguous'=>true];
       }
    }
    if($best===null||$distBest>1||!empty($best['ambiguous']))
       return array_merge(b8_byte(0),['match_type'=>'untrained_default','confidence'=>0.0,'ambiguous'=>false,'hamming_distance'=>$distBest===9?8:$distBest,'matched_in_bits'=>null]);
    $bits=$best[0];$entry=$best[1];
    return array_merge(b8_byte((int)($entry['out_dec']??0)),['match_type'=>'nearest_neighbor','confidence'=>round((8-$distBest)/8*(float)($entry['confidence']??1),3),'ambiguous'=>(bool)($entry['ambiguous']??false),'hamming_distance'=>$distBest,'matched_in_bits'=>$bits]);
}

// Parse request and authentication.
$raw=file_get_contents('php://input');$body=[];
if(is_string($raw)&&trim($raw)!==''){$body=json_decode($raw,true);if(!is_array($body))b8_respond(400,['success'=>false,'error'=>'Request body must be valid JSON.']);}
$input=array_merge($_POST,$body);
$action=strtolower(trim((string)($input['action']??$_GET['action']??'ping')));
$readActions=['ping','stats','predict'];
$writeActions=['learn','batch_learn','retrain','reset'];
if(!in_array($action,array_merge($readActions,$writeActions),true))
    b8_respond(400,['success'=>false,'error'=>'Unsupported action.','supported_actions'=>array_merge($readActions,$writeActions)]);

$provided=$_SERVER['HTTP_X_API_KEY']??'';
$secret=$APIMANAGEMENT??(defined('APIMANAGEMENT')?APIMANAGEMENT:'');
$keyOK=is_string($secret)&&$secret!==''&&is_string($provided)&&$provided!==''&&hash_equals($secret,$provided);
if(in_array($action,$writeActions,true)&&!$keyOK){
    if(!function_exists('bootstrap')||!function_exists('enforce_https')||!function_exists('checkSystemFlags'))
       b8_respond(401,['success'=>false,'error'=>'Write action requires an admin session or X-API-Key header.']);
    $NEED_SESSION=true;$NEED_LOGIN=true;$NEED_ADMIN=true;$NEED_CART=false;$IS_FRONTEND=false;$IS_BACKEND=true;
    enforce_https();checkSystemFlags();
    if(bootstrap()!==0)b8_respond(401,['success'=>false,'error'=>'Admin authentication required.']);
}

// Lock around the complete read-modify-write cycle to prevent lost updates.
b8_storage();$lock=@fopen(B8_LOCK_FILE,'c');
if(!$lock||!flock($lock,LOCK_EX))b8_respond(503,['success'=>false,'error'=>'Could not acquire model lock. Retry shortly.']);
[$model,$history,$vocab]=b8_load();

if($action==='ping')b8_respond(200,['success'=>true,'service'=>'cfcbazar-8bit-api','mode'=>'generic_8in_8out','version'=>$model['version'],'status'=>'online','time'=>gmdate('c')]);
if($action==='stats'){
 $n=count($model['state_mappings']);
 b8_respond(200,['success'=>true,'stats'=>['version'=>$model['version'],'input_bits'=>8,'output_bits'=>8,'possible_states'=>256,'learned_states'=>$n,'coverage_percent'=>round($n/256*100,2),'total_updates'=>(int)$model['total_updates'],'history_samples'=>count($history['samples']),'updated_at'=>$model['updated_at']]]);
}
if($action==='predict'){
 $bits=b8_parse_input($input['inputs']??$input['input']??$input['hex']??null);
 if($bits===null)b8_respond(400,['success'=>false,'error'=>'Provide one 8-bit binary input or byte value 00..FF.']);
 $p=b8_predict($model,$bits);
 b8_respond(200,array_merge(['success'=>true,'in_bits'=>$bits,'in_hex'=>b8_byte(bindec($bits))['out_hex'],'in_dec'=>bindec($bits)],$p));
}
if($action==='learn'||$action==='batch_learn'){
 $samples=$action==='learn'?[$input]:($input['samples']??null);
 if(!is_array($samples)||!count($samples)||count($samples)>500)b8_respond(400,['success'=>false,'error'=>'Supply 1-500 training samples.']);
 $overwrite=filter_var($input['overwrite']??false,FILTER_VALIDATE_BOOLEAN);$trained=0;$conflicts=[];
 foreach($samples as $i=>$s){
   if(!is_array($s))b8_respond(400,['success'=>false,'error'=>'Each sample must be an object.']);
   $bits=b8_parse_input($s['inputs']??$s['input']??$s['hex']??null);
   $out=b8_parse_output($s['char']??$s['output']??$s['out_hex']??$s['out_bits']??null);
   if($bits===null||$out===null)b8_respond(400,['success'=>false,'error'=>'Invalid sample at index '.$i.'.']);
   $before=$model['state_mappings'][$bits]['out_dec']??null;
   $r=b8_train($model,$history,$bits,$out,$overwrite);
   if($before!==null&&(int)$before!==$out)$conflicts[]=['input'=>$bits,'previous'=>(int)$before,'new'=>$out,'resolution'=>$overwrite?'overwritten':'majority_vote','ambiguous'=>$r['ambiguous']];
   $trained++;
 }
 $vocab=b8_rebuild($history);b8_save($model,$history,$vocab);
 b8_respond(200,['success'=>true,'trained_count'=>$trained,'conflicts'=>$conflicts,'learned_states'=>count($model['state_mappings']),'total_updates'=>$model['total_updates']]);
}
if($action==='retrain'){
 if(!$history['samples'])b8_respond(400,['success'=>false,'error'=>'No training history to retrain.']);
 $samples=$history['samples'];[$fresh,$freshHistory,$freshVocab]=b8_defaults();
 foreach($samples as $s){$bits=b8_parse_input($s['in_bits']??null);$out=b8_parse_output((int)($s['out_dec']??-1));if($bits!==null&&$out!==null)b8_train($fresh,$freshHistory,$bits,$out);}
 $freshVocab=b8_rebuild($freshHistory);b8_save($fresh,$freshHistory,$freshVocab);
 b8_respond(200,['success'=>true,'retrained_from'=>count($freshHistory['samples']),'learned_states'=>count($fresh['state_mappings']),'total_updates'=>$fresh['total_updates']]);
}
if($action==='reset'){
 [$fresh,$freshHistory,$freshVocab]=b8_defaults();b8_save($fresh,$freshHistory,$freshVocab);
 b8_respond(200,['success'=>true,'message'=>'Generic 8-bit model reset.']);
}
b8_respond(400,['success'=>false,'error'=>'Unhandled action.']);
