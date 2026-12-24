<?php
declare(strict_types=1);
require __DIR__ . '/config.php';

ini_set('session.use_strict_mode', '1');
// Admin-Sitzung bleibt 14 Tage bestehen – auch wenn der Browser geschlossen wird.
// Beim Abmelden wird sie serverseitig beendet.
$sessionLifetime = 14 * 24 * 60 * 60;
ini_set('session.gc_maxlifetime', (string)$sessionLifetime);
session_set_cookie_params([
  'lifetime' => $sessionLifetime,
  'path' => '/',
  'httponly' => true,
  'samesite' => 'Lax',
  'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
]);
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

function out(array $data, int $status=200): never { http_response_code($status); echo json_encode($data, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); exit; }
function ensureStorage(): void { if (!is_dir(DORF_STORAGE) && !mkdir(DORF_STORAGE, 0750, true) && !is_dir(DORF_STORAGE)) throw new RuntimeException('Speicherverzeichnis kann nicht angelegt werden.'); }
function readJson(string $name): array { ensureStorage(); $p=DORF_STORAGE.'/'.$name; if(!is_file($p)) return []; $v=json_decode((string)file_get_contents($p),true); return is_array($v)?$v:[]; }
function writeJson(string $name,array $data): void { ensureStorage(); $p=DORF_STORAGE.'/'.$name; $tmp=$p.'.tmp'; if(file_put_contents($tmp,json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),LOCK_EX)===false) throw new RuntimeException('Daten konnten nicht gespeichert werden.'); if(!rename($tmp,$p)) throw new RuntimeException('Daten konnten nicht übernommen werden.'); @chmod($p,0640); }
function withLock(callable $fn): mixed { ensureStorage(); $f=fopen(DORF_STORAGE.'/write.lock','c'); if(!$f || !flock($f,LOCK_EX)) throw new RuntimeException('Datenbank ist momentan gesperrt.'); try{return $fn();}finally{flock($f,LOCK_UN);fclose($f);} }
function csrfCheck(): void { $token=$_SERVER['HTTP_X_CSRF_TOKEN']??''; if(!$token || !hash_equals($_SESSION['csrf']??'', $token)) out(['error'=>'Sitzung abgelaufen. Bitte Seite neu laden.'],403); }
function adminCheck(): void { if(empty($_SESSION['admin'])) out(['error'=>'Nicht angemeldet.'],401); }
function eventRows(): array {
  if(!is_file(DORF_CSV)) return [];
  $f=fopen(DORF_CSV,'r'); if(!$f)return [];
  $head=fgetcsv($f,0,','); if(!$head){fclose($f);return [];}
  $head=array_map(fn($x)=>strtolower(trim(preg_replace('/^\xEF\xBB\xBF/','',(string)$x))),$head); $rows=[];
  while(($r=fgetcsv($f,0,','))!==false){$a=[];foreach($head as $i=>$h)$a[$h]=trim((string)($r[$i]??''));$title=$a['veranstaltung']??$a['titel']??'';if(!$title)continue;
    $dateRaw=$a['datum']??'';preg_match('/(\d{1,2})\.(\d{1,2})\.(\d{2,4})/',$dateRaw,$m);$iso='';if($m){$y=(int)$m[3];if($y<100)$y+=2000;$iso=sprintf('%04d-%02d-%02d',$y,(int)$m[2],(int)$m[1]);}
    $key=hash('sha256',strtolower($title).'|'.$iso);
    $dateText=$dateRaw;
    if($iso){$d=DateTimeImmutable::createFromFormat('!Y-m-d',$iso);$dateText=$d? $d->format('d.m.Y'): $dateRaw; if(preg_match('/–\s*(\d{1,2}\.\d{1,2}\.\d{2,4})/',$dateRaw,$range))$dateText.=' – '.$range[1];}
    $rows[]=['key'=>$key,'art'=>$a['art']??'Termin','title'=>$title,'date'=>$iso,'dateText'=>$dateText,'time'=>$a['uhrzeit']??'','place'=>$a['ort']??'','bring'=>$a['bitte mitbringen']??$a['bitte mitbringen']??$a['mitbringen']??'','sheet'=>$a['schichtplan']??''];
  } fclose($f);
  usort($rows,fn($a,$b)=>strcmp($a['date']?:'9999-12-31',$b['date']?:'9999-12-31')); return $rows;
}
function readBody(): array { $x=json_decode((string)file_get_contents('php://input'),true); return is_array($x)?$x:[]; }
try {
  ensureStorage();
  if(empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(24));
  $action=$_GET['action']??'';
  if($action==='public_data'){
    $events=array_values(array_filter(eventRows(),fn($e)=>$e['date']===''||$e['date']>=date('Y-m-d')));
    $shifts=readJson('shifts.json');$signups=readJson('signups.json');$map=[];
    foreach($shifts as $s){$key=$s['eventKey'];$map[$key]??=[];$entries=array_values(array_filter($signups,fn($x)=>($x['shiftId']??'')===$s['id']&&($x['eventKey']??'')===$key));$map[$key][]=['id'=>$s['id'],'title'=>$s['title'],'time'=>$s['time'],'max'=>(int)$s['max'],'status'=>$s['status']??'open','entries'=>array_map(fn($x)=>['name'=>$x['name']],$entries)];}
    out(['csrf'=>$_SESSION['csrf'],'events'=>$events,'shifts'=>$map]);
  }
  if($action==='signup'){
    csrfCheck();$b=readBody();if(trim((string)($b['website']??''))!=='')out(['error'=>'Anmeldung konnte nicht verarbeitet werden.'],400);
    $key=trim((string)($b['eventKey']??''));$id=trim((string)($b['shiftId']??''));$name=trim((string)($b['name']??''));$note=trim((string)($b['note']??''));
    if(!$key||!$id||$name===''||strlen($name)>400||strlen($note)>800)out(['error'=>'Bitte einen gültigen Namen eingeben.'],422);
    $result=withLock(function()use($key,$id,$name,$note){$shifts=readJson('shifts.json');$signups=readJson('signups.json');$shift=null;foreach($shifts as $s)if($s['id']===$id&&$s['eventKey']===$key){$shift=$s;break;}if(!$shift)throw new DomainException('Diese Schicht wurde nicht gefunden.');if(($shift['status']??'open')!=='open')throw new DomainException('Diese Schicht ist geschlossen.');$count=0;foreach($signups as $x)if(($x['eventKey']??'')===$key&&($x['shiftId']??'')===$id)$count++;if($count>=(int)$shift['max'])throw new DomainException('Diese Schicht ist inzwischen leider voll.');$signups[]=['id'=>bin2hex(random_bytes(12)),'eventKey'=>$key,'shiftId'=>$id,'name'=>$name,'note'=>$note,'createdAt'=>date(DATE_ATOM)];writeJson('signups.json',$signups);return true;});
    out(['ok'=>$result]);
  }
  if($action==='admin_login'){
    csrfCheck();$b=readBody();$admin=readJson('admin.json');if(empty($admin['passwordHash'])||!password_verify((string)($b['password']??''),$admin['passwordHash']))out(['error'=>'Passwort ist nicht korrekt.'],403);session_regenerate_id(true);$_SESSION['admin']=true;$_SESSION['csrf']=bin2hex(random_bytes(24));out(['ok'=>true,'csrf'=>$_SESSION['csrf']]);
  }
  if($action==='admin_logout'){csrfCheck();unset($_SESSION['admin']);$_SESSION['csrf']=bin2hex(random_bytes(24));out(['ok'=>true]);}
  if($action==='admin_data'){
    adminCheck();$events=eventRows();$shifts=readJson('shifts.json');$signups=readJson('signups.json');out(['csrf'=>$_SESSION['csrf'],'events'=>$events,'shifts'=>$shifts,'signups'=>$signups]);
  }
  if($action==='save_shift'){
    adminCheck();csrfCheck();$b=readBody();$key=trim((string)($b['eventKey']??''));$id=trim((string)($b['id']??''));$title=trim((string)($b['title']??''));$time=trim((string)($b['time']??''));$max=(int)($b['max']??0);$status=($b['status']??'open')==='closed'?'closed':'open';$events=eventRows();$valid=false;foreach($events as $e)if($e['key']===$key)$valid=true;if(!$valid||!$title||!$time||$max<1||$max>100)out(['error'=>'Bitte Veranstaltung, Bezeichnung, Uhrzeit und eine Personenzahl zwischen 1 und 100 angeben.'],422);
    withLock(function()use($key,$id,$title,$time,$max,$status){$all=readJson('shifts.json');$signups=readJson('signups.json');$found=false;foreach($all as &$s){if($id&&$s['id']===$id){$count=0;foreach($signups as $entry)if(($entry['shiftId']??'')===$id&&($entry['eventKey']??'')===($s['eventKey']??''))$count++;if($count>$max)throw new DomainException('Die maximale Personenzahl kann nicht unter die bereits eingetragenen Helfer reduziert werden.');$s=['id'=>$id,'eventKey'=>$key,'title'=>$title,'time'=>$time,'max'=>$max,'status'=>$status];$found=true;}}unset($s);if(!$found)$all[]=['id'=>bin2hex(random_bytes(10)),'eventKey'=>$key,'title'=>$title,'time'=>$time,'max'=>$max,'status'=>$status];writeJson('shifts.json',$all);});out(['ok'=>true]);
  }
  if($action==='delete_shift'){
    adminCheck();csrfCheck();$b=readBody();$id=(string)($b['id']??'');withLock(function()use($id){$all=array_values(array_filter(readJson('shifts.json'),fn($s)=>$s['id']!==$id));$entries=array_values(array_filter(readJson('signups.json'),fn($x)=>$x['shiftId']!==$id));writeJson('shifts.json',$all);writeJson('signups.json',$entries);});out(['ok'=>true]);
  }
  if($action==='delete_signup'){
    adminCheck();csrfCheck();$b=readBody();$id=(string)($b['id']??'');withLock(function()use($id){$entries=array_values(array_filter(readJson('signups.json'),fn($x)=>$x['id']!==$id));writeJson('signups.json',$entries);});out(['ok'=>true]);
  }
  out(['error'=>'Unbekannte Aktion.'],404);
} catch(DomainException $e){out(['error'=>$e->getMessage()],409);} catch(Throwable $e){error_log((string)$e);out(['error'=>'Interner Fehler. Bitte später erneut versuchen.'],500);}
