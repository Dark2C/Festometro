<?php
$init_params = array(
  'conditions' => array(
    'rol' => 0,
    'ferie' => 0,
    'incrementoRolMensile' => 8.666666,
    'incrementoFerieMensile' => 13.333333,
    'dataRiferimento' => date("Y-m-01\T12:00:00.000\Z"),
  ),
  //'password' => 'bcrypt hash of the password', // decommenta per abilitare il login
);

// NON MODIFICARE DA QUI
session_start();
$api = $_SERVER['REQUEST_METHOD'] === 'POST' && strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') === 0;
function reply($status, $data) {
  http_response_code($status);
  header('Content-Type: application/json; charset=utf-8');
  header('Cache-Control: no-store');
  echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);
  exit;
}
if (isset($_GET['logout']) && !$api) {
  session_unset();
  session_destroy();
  header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
  exit;
}
$loginRequired = isset($init_params['password']);
$loginError = false;
if ($loginRequired && empty($_SESSION['logged'])) {
  if ($api) reply(401, ['error' => 'Sessione scaduta. Ricarica la pagina e accedi di nuovo.']);
  if (isset($_POST['password'])) {
    if (is_string($_POST['password']) && password_verify($_POST['password'], $init_params['password'])) {
      session_regenerate_id(true);
      $_SESSION['logged'] = true;
      header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
      exit;
    }
    $loginError = true;
  }
}
$authenticated = !$loginRequired || !empty($_SESSION['logged']);
if (!isset($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['csrf'];
//REPLACE FROM HERE
$values = array(
  'rol' => $init_params['conditions']['rol'],
  'ferie' => $init_params['conditions']['ferie'],
  'incrementoRolMensile' => $init_params['conditions']['incrementoRolMensile'],
  'incrementoFerieMensile' => $init_params['conditions']['incrementoFerieMensile'],
  'dataRiferimento' => $init_params['conditions']['dataRiferimento'],
  'feste' => array(),
);
//REPLACE TO HERE
$values['feste'] = array_values($values['feste']);

function validDate($date) {
  return is_string($date) && preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $date, $m)
    && (int)$m[1] >= 1000 && checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
}
function validNumber($number) {
  return (is_int($number) || is_float($number) || (is_string($number) && is_numeric($number))) && is_finite((float)$number);
}
function validateConditions($data) {
  if (!is_array($data)) return null;
  // Compatibilità con i file JSON delle versioni precedenti.
  $legacy = ['rol','ferie','incrementoRolMensile','incrementoFerieMensile','dataRiferimento','feste'];
  if (count($data) === 6 && !array_diff($legacy,array_keys($data))) {
    foreach (array_slice($legacy,0,4) as $key) if (!validNumber($data[$key])) return null;
    $data = ['dataRiferimento'=>$data['dataRiferimento'],'feste'=>$data['feste'],'tipologie'=>[
      ['id'=>'rol','label'=>'ROL','color'=>'#90ee90','saldo'=>(float)$data['rol'],'incremento'=>(float)$data['incrementoRolMensile'],'tracked'=>true],
      ['id'=>'ferie','label'=>'Ferie','color'=>'#ffaaaa','saldo'=>(float)$data['ferie'],'incremento'=>(float)$data['incrementoFerieMensile'],'tracked'=>true],
      ['id'=>'festa','label'=>'Festività','color'=>'#ff0000','saldo'=>0,'incremento'=>0,'tracked'=>false]
    ]];
  }
  if (count($data)!==3 || array_diff(['dataRiferimento','feste','tipologie'],array_keys($data))) return null;
  $ref=$data['dataRiferimento'];
  if (!is_string($ref) || !preg_match('/^([0-9]{4}-[0-9]{2}-01)(?:T12:00:00\.000Z)?$/D',$ref,$m) || !validDate($m[1])) return null;
  $data['dataRiferimento']=$m[1].'T12:00:00.000Z';
  if (!is_array($data['tipologie']) || array_values($data['tipologie'])!==$data['tipologie']) return null;
  $ids=[];
  foreach ($data['tipologie'] as &$t) {
    if (!is_array($t) || count($t)!==6 || array_diff(['id','label','color','saldo','incremento','tracked'],array_keys($t)) || !is_string($t['id']) || !preg_match('/^[a-z][a-z0-9_-]{0,63}$/D',$t['id']) || $t['id']==='delete' || isset($ids[$t['id']]) || !is_string($t['label']) || trim($t['label'])==='' || strlen($t['label'])>200 || !is_string($t['color']) || !preg_match('/^#[0-9a-fA-F]{6}$/D',$t['color']) || !is_bool($t['tracked']) || !validNumber($t['saldo']) || !validNumber($t['incremento'])) return null;
    if ($t['id']==='festa' && $t['tracked']) return null;
    $ids[$t['id']]=true;$t['label']=trim($t['label']);$t['saldo']=$t['tracked']?(float)$t['saldo']:0;$t['incremento']=$t['tracked']?(float)$t['incremento']:0;
  }
  unset($t);
  if (!isset($ids['festa']) || !is_array($data['feste']) || array_values($data['feste'])!==$data['feste']) return null;
  $seen=[];
  foreach ($data['feste'] as &$event) {
    if (!is_array($event) || count($event)!==4 || array_diff(['date','hours','type','notes'],array_keys($event)) || !validDate($event['date']) || !validNumber($event['hours']) || (float)$event['hours']<0 || !is_string($event['type']) || !isset($ids[$event['type']]) || !is_string($event['notes']) || isset($seen[$event['date']])) return null;
    $seen[$event['date']]=true;$event['hours']=(float)$event['hours'];
  }
  unset($event);
  usort($data['feste'],function($a,$b){return strcmp($a['date'],$b['date']);});
  return $data;
}
$values = validateConditions($values);
if ($values === null) reply(500,['error'=>'Dati salvati non validi. Ripristina il backup.']);
function saveConditions($data) {
  // Sostituzione atomica: una scrittura fallita non modifica il file originale.
  $source = file_get_contents(__FILE__);
  if ($source === false) return false;
  // Supporta anche i marcatori indentati delle versioni precedenti.
  $pattern = '/^[ \t]*\/\/REPLACE FROM HERE\R.*?^[ \t]*\/\/REPLACE TO HERE[ \t]*$/ms';
  $next = preg_replace_callback($pattern, function () use ($data) {
    return "//REPLACE FROM HERE\n\$values = json_decode(" . var_export(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), true) . ", true);\n//REPLACE TO HERE";
  }, $source, 1, $count);
  if ($count !== 1 || $next === null) return false;
  $tmp = __DIR__ . '/.festometro-' . bin2hex(random_bytes(16)) . '.php';
  $ok = @file_put_contents($tmp, $next) === strlen($next)
    && @chmod($tmp, fileperms(__FILE__) & 0777) && @rename($tmp, __FILE__);
  if (!$ok) @unlink($tmp);
  if ($ok && function_exists('opcache_invalidate')) @opcache_invalidate(__FILE__, true);
  return $ok;
}
if ($api) {
  if (!$authenticated) reply(401, ['error' => 'Accesso richiesto.']);
  if (!hash_equals($csrf, $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) reply(403, ['error' => 'Sessione non valida. Ricarica la pagina.']);
  $body = json_decode(file_get_contents('php://input'), true);
  $data = validateConditions($body);
  if ($data === null) reply(422, ['error' => 'Dati non validi: controlla saldi, date, tipologie e registrazioni duplicate.']);
  if (!saveConditions($data)) reply(500, ['error' => 'Salvataggio non riuscito. Controlla i permessi di scrittura del file e della cartella.']);
  reply(200, ['conditions' => $data]);
}
header('Cache-Control: no-store');
?>
<!DOCTYPE html>
<html lang="it"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Festometro</title>
<style>
:root{font-family:system-ui,-apple-system,"Segoe UI",sans-serif;color:#212529;background:#f8f9fa;font-size:16px;--blue:#0d6efd;--line:#dee2e6}*{box-sizing:border-box}body{margin:0;min-height:100vh;display:flex;flex-direction:column}button,input,select,textarea{font:inherit}button,select{cursor:pointer}button:disabled{opacity:.55;cursor:not-allowed}button:focus-visible,input:focus-visible,select:focus-visible,textarea:focus-visible,summary:focus-visible{outline:3px solid #86b7fe;outline-offset:2px}.navbar{background:var(--blue);color:white;display:flex;align-items:center;justify-content:space-between;padding:10px 12px;gap:12px;min-height:56px}.navbar .brand{font-size:20px}.actions{display:flex;gap:8px;align-items:center}.btn,summary{display:inline-block;border:1px solid #ced4da;border-radius:6px;padding:7px 12px;background:white;color:#212529;text-decoration:none;line-height:1.5}.btn:hover,summary:hover{filter:brightness(.96)}.primary{background:var(--blue);border-color:var(--blue);color:white}.danger{background:#dc3545;border-color:#dc3545;color:white}.secondary{background:#6c757d;border-color:#6c757d;color:white}details{position:relative}summary{cursor:pointer;list-style:none}summary::-webkit-details-marker{display:none}.menu{position:absolute;right:0;top:calc(100% + 6px);z-index:3;min-width:215px;background:white;border:1px solid var(--line);border-radius:6px;padding:5px;box-shadow:0 6px 16px #0002}.menu button{display:block;width:100%;text-align:left;border:0;background:white;padding:8px 10px;border-radius:4px;color:#212529}.menu button:hover{background:#f1f3f5}.menu hr{border:0;border-top:1px solid var(--line);margin:4px 0}.container{width:100%;padding:0 12px;margin:26px auto 24px;flex:1}@media(min-width:576px){.container{max-width:540px}}@media(min-width:768px){.container{width:94%;max-width:960px}}@media(min-width:992px){.container{max-width:960px}}@media(min-width:1200px){.container{max-width:1140px}}@media(min-width:1400px){.container{max-width:1320px}}.controls{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:24px;text-align:center;align-items:start}label{display:block;margin-bottom:8px}.form-control{display:block;width:100%;padding:7px 12px;border:1px solid #ced4da;border-radius:6px;background:white;color:#212529;min-width:0;line-height:1.5}select.form-control,input[type=number].form-control{height:40px;}.badges{display:flex;flex-wrap:wrap;justify-content:center;gap:5px;padding-top:4px}.badge{display:inline-block;padding:4px 8px;border-radius:6px;font-size:.78rem;font-weight:700;overflow-wrap:anywhere;max-width:100%}.used{text-align:center;color:#6c757d;margin:12px 0 0;overflow-wrap:anywhere}.calendar-wrap{margin-top:30px;border-radius:5px;overflow:hidden;border:1px solid #d5d9de}.calendar{width:100%;table-layout:fixed;border-collapse:collapse;text-align:center;background:#fff}.calendar th{background:#212529;color:#fff;padding:11px 3px;border-right:1px solid #373b3e;font-weight:700}.calendar th:nth-child(6){color:#6ea8fe}.calendar th:nth-child(7){color:#ff7885}.calendar td{height:42px;padding:0;border-top:1px solid #d8dde2;border-right:1px solid #d8dde2}.calendar td:last-child,.calendar th:last-child{border-right:0}.day{display:block;width:100%;height:100%;min-height:42px;border:0;background:transparent;color:inherit;padding:9px 2px;position:relative}.day:hover:not(:disabled){box-shadow:inset 0 0 0 2px #0d6efd77}.calendar td:nth-child(6){color:blue;font-weight:bold}.calendar td:nth-child(7){color:red;font-weight:bold}.day.today::after{content:'';position:absolute;inset:4px;border:1.5px solid #0d6efd;border-radius:4px;pointer-events:none}.day:disabled{opacity:1}.legend{display:flex;gap:6px 15px;justify-content:center;flex-wrap:wrap;margin:10px 0 0;font-size:.8rem;color:#6c757d}.swatch{display:inline-block;width:11px;height:11px;border-radius:2px;border:1px solid #0002;margin-right:5px}footer{background:#212529;color:white;text-align:center;padding:18px 10px}footer a{color:white}.notice{padding:10px 12px;border:1px solid #badbcc;background:#d1e7dd;color:#0f5132;border-radius:6px;font-size:.9rem}.notice.error{background:#f8d7da;border-color:#f5c2c7;color:#842029}.warning{padding:12px;background:#fff3cd;color:#664d03;border:1px solid #ffecb5;border-radius:6px;font-size:.9rem}.muted{color:#6c757d;font-size:.88rem}.preview{font-size:.9rem;white-space:pre-line;overflow-wrap:anywhere}.field{margin-bottom:15px}.field-row{display:grid;grid-template-columns:1fr 1fr;gap:12px}dialog{border:1px solid #0003;border-radius:7px;padding:0;width:min(500px,calc(100% - 24px));max-height:90vh;color:#212529;background:white;box-shadow:0 10px 30px #0002}dialog::backdrop{background:#0007}.dialog-top{display:flex;justify-content:space-between;align-items:center;gap:12px;background:var(--blue);color:white;padding:14px 16px}.dialog-top h2{font-size:1.2rem;font-weight:500;margin:0}.close{border:0;background:none;color:white;font-size:1.5rem;line-height:1;cursor:pointer}.dialog-body{padding:16px}.dialog-body p:first-child{margin-top:0}.dialog-actions{display:flex;justify-content:flex-end;gap:8px;padding:12px 16px;border-top:1px solid var(--line);flex-wrap:wrap}.type-dialog{width:min(650px,calc(100% - 24px))}.type-row{border:1px solid var(--line);border-radius:6px;padding:12px;margin-bottom:10px}.type-head{display:grid;grid-template-columns:minmax(0,1fr) 64px auto;gap:10px;align-items:end}.type-head input[type=color]{height:38px;padding:3px}.type-head label,.type-row .field-row label{font-size:.85rem}.type-row .field-row{margin-top:12px}.type-row .field-row .field{margin:0}.check{display:flex;align-items:center;gap:7px;margin:10px 0 0;font-size:.9rem}.check input{width:16px;height:16px}.type-note{font-size:.78rem;color:#6c757d;margin:8px 0 0}.login{margin:auto;width:min(380px,calc(100% - 24px));border:1px solid var(--line);border-radius:6px;background:white;overflow:hidden}.login form{padding:16px}.login h1{font-size:1.2rem;font-weight:500;margin:0;background:var(--blue);color:white;padding:14px;text-align:center}[hidden]{display:none!important}@media(max-width:767px){.controls{grid-template-columns:1fr 1fr;gap:12px}.controls>div:last-child{grid-column:1/-1}.container{margin-top:20px}.calendar-wrap{margin-top:22px}.navbar .brand{font-size:18px}.calendar th{font-size:.8rem}.day{min-height:40px;padding:8px 2px}.actions .btn,.actions summary{font-size:.85rem;padding:6px 9px}}
dialog form{display:flex;flex-direction:column;max-height:calc(90vh - 2px)}.dialog-top,.dialog-actions{flex-shrink:0}.dialog-body{overflow-y:auto;min-height:0}.type-head .btn{font-size:.85rem;padding:7px 9px}.type-note{overflow-wrap:anywhere}@media(max-width:420px){.type-head{grid-template-columns:minmax(0,1fr) 50px auto;gap:6px}.type-row{padding:9px}.type-row .field-row{gap:7px}}
#importDialog{width:min(580px,calc(100% - 24px))}#importName,#importSettings{overflow-wrap:anywhere}#importBalanceChoices{margin:12px 0}#importBalanceDetails{white-space:pre-line}#importConflicts h3{font-size:1rem;margin:16px 0 6px}.conflict-row{min-width:0;border:1px solid var(--line);border-radius:6px;margin:12px 0;padding:8px 10px}.conflict-row legend{font-weight:600;padding:0 6px;font-size:.9rem}.conflict-option{display:flex;align-items:flex-start;gap:8px;padding:8px;margin:0;cursor:pointer;border-radius:4px;font-size:.9rem}.conflict-option:hover{background:#f8f9fa}.conflict-option:has(input:checked){background:#e8f1ff}.conflict-option input{flex-shrink:0;margin-top:4px}.conflict-option>span{min-width:0;overflow-wrap:anywhere}.conflict-option strong,.conflict-detail,.conflict-note{display:block}.conflict-detail .swatch{display:inline-block;margin-right:5px;vertical-align:middle}.conflict-note{font-size:.82rem;color:#6c757d;white-space:pre-wrap}
</style></head><body>
<?php if (!$authenticated) { ?>
<div class="login"><h1>Accedi a Festometro</h1><form method="post"><div class="field"><label for="password">Password</label><input id="password" name="password" type="password" class="form-control" required autocomplete="current-password" autofocus></div><?php if ($loginError) { ?><p class="notice error">Password errata.</p><?php } ?><button class="btn primary" style="width:100%">Accedi</button></form></div>
<?php } else { ?>
<header class="navbar"><span class="brand">Festometro</span><div class="actions"><details id="tools"><summary>Strumenti ▾</summary><div class="menu"><button id="manageTypes" type="button">Tipologie di permesso</button><hr><button id="export" type="button">Esporta in JSON</button><button id="import" type="button">Importa da JSON</button><hr><button id="consolidate" type="button">Consolida calendario</button></div></details><?php if ($loginRequired) { ?><form method="get"><button name="logout" value="1" class="btn">Logout</button></form><?php } ?></div></header>
<main class="container"><div class="controls"><div><label for="mese">Mese</label><select id="mese" class="form-control"></select></div><div><label for="anno">Anno</label><input id="anno" class="form-control" type="number" min="1000" max="9999" step="1"></div><div><label>Saldo</label><div id="balances" class="badges"></div></div></div><p class="used" id="used"></p><p id="status" class="notice" role="status" hidden></p><div class="calendar-wrap"><table class="calendar" id="calendar" aria-label="Calendario mensile"><thead><tr><th scope="col">LUN</th><th scope="col">MAR</th><th scope="col">MER</th><th scope="col">GIO</th><th scope="col">VEN</th><th scope="col">SAB</th><th scope="col">DOM</th></tr></thead><tbody></tbody></table></div><div id="legend" class="legend"></div></main>
<footer>Made with <span style="color:red">♥</span> by <a href="https://cirociampaglia.it" target="_blank" rel="noopener noreferrer">Ciro Ciampaglia</a></footer><input id="jsonFile" type="file" accept=".json,application/json" hidden>
<dialog id="eventDialog"><form id="eventForm"><div class="dialog-top"><h2>Imposta permesso / festività</h2><button class="close" type="button" data-close aria-label="Chiudi">×</button></div><div class="dialog-body"><p>Data selezionata: <b id="selectedDate"></b></p><div class="field"><label for="rolFerie">Motivazione</label><select id="rolFerie" class="form-control"></select></div><div class="field" id="hoursField"><label for="hours">Ore</label><input id="hours" class="form-control" type="number" min="0.25" max="8" step="0.25" required></div><div class="field" id="notesField"><label for="notes">Note</label><textarea id="notes" class="form-control" rows="3"></textarea></div><p class="notice error" data-error hidden></p></div><div class="dialog-actions"><button class="btn primary" type="submit">Salva</button><button class="btn secondary" type="button" data-close>Chiudi</button></div></form></dialog>
<dialog id="consolidateDialog"><form id="consolidateForm"><div class="dialog-top"><h2>Consolida calendario</h2><button class="close" type="button" data-close aria-label="Chiudi">×</button></div><div class="dialog-body"><p class="warning"><strong>Questa azione è irreversibile.</strong> Le registrazioni anteriori al mese scelto saranno eliminate e tutti i saldi iniziali ricalcolati. Esporta un backup prima di procedere.</p><div class="field-row"><div class="field"><label for="baseMonth">Nuovo mese</label><select id="baseMonth" class="form-control"></select></div><div class="field"><label for="baseYear">Nuovo anno</label><input id="baseYear" type="number" min="1000" max="9999" required class="form-control"></div></div><div id="consolidatePreview" class="preview"></div><p class="notice error" data-error hidden></p></div><div class="dialog-actions"><button class="btn secondary" type="button" data-close>Annulla</button><button class="btn danger" id="confirmConsolidate" type="submit">Consolida calendario</button></div></form></dialog>
<dialog id="exportDialog"><form id="exportForm"><div class="dialog-top"><h2>Esporta in JSON</h2><button class="close" type="button" data-close aria-label="Chiudi">×</button></div><div class="dialog-body">
<p class="muted">Seleziona il periodo da esportare (mesi inclusi).</p>
<div class="field-row"><div class="field"><label for="exportFromMonth">Da – mese</label><select id="exportFromMonth" class="form-control"></select></div><div class="field"><label for="exportFromYear">Anno</label><input id="exportFromYear" class="form-control" type="number" min="1000" max="9999" step="1" required></div></div>
<div class="field-row"><div class="field"><label for="exportToMonth">A – mese</label><select id="exportToMonth" class="form-control"></select></div><div class="field"><label for="exportToYear">Anno</label><input id="exportToYear" class="form-control" type="number" min="1000" max="9999" step="1" required></div></div>
<div id="exportPreview" class="preview" aria-live="polite"></div><p class="muted">Il JSON include data di riferimento, saldi iniziali e maturazioni. L'esportazione non modifica il calendario.</p><p class="notice error" data-error hidden></p></div><div class="dialog-actions"><button class="btn secondary" type="button" data-close>Annulla</button><button class="btn" id="exportAll" type="button">Esporta tutto</button><button class="btn primary" id="confirmExport" type="submit">Esporta periodo</button></div></form></dialog>
<dialog id="importDialog"><form id="importForm"><div class="dialog-top"><h2>Importa da JSON</h2><button class="close" type="button" data-close aria-label="Chiudi">×</button></div><div class="dialog-body"><p id="importName" class="muted"></p><p>Le registrazioni mancanti verranno aggiunte. Quelle già presenti resteranno invariate, salvo la tua scelta in caso di conflitto.</p><div id="importPreview" class="preview" aria-live="polite"></div><p id="importSettings" class="muted"></p><div id="importBalanceChoices" hidden><p class="warning" id="importBalanceDetails"></p><fieldset class="conflict-row"><legend>Quali conteggi vuoi mantenere?</legend><label class="conflict-option"><input type="radio" name="balanceMode" value="incoming"><span><strong>Usa i riferimenti dell'import</strong><span class="conflict-detail">Applica saldi iniziali e maturazioni del file; ricalcola con tutte le registrazioni unite.</span></span></label><label class="conflict-option"><input type="radio" name="balanceMode" value="local"><span><strong>Adatta i conteggi a ritroso</strong><span class="conflict-detail">Mantieni i saldi attuali e le maturazioni locali; ricava i saldi iniziali dal calendario unito.</span></span></label></fieldset></div><p id="importResult" class="preview" aria-live="polite"></p><div id="importConflicts" hidden><h3>Conflitti per data</h3><p class="muted">Scegli quale registrazione mantenere per ciascuna data.</p><div id="conflictList"></div></div><p class="notice error" data-error hidden></p></div><div class="dialog-actions"><button class="btn secondary" type="button" data-close>Annulla</button><button class="btn primary" id="confirmImport" type="submit">Importa</button></div></form></dialog>
<dialog id="typesDialog" class="type-dialog"><form id="typesForm"><div class="dialog-top"><h2>Tipologie di permesso</h2><button class="close" type="button" data-close aria-label="Chiudi">×</button></div><div class="dialog-body"><p class="muted">Personalizza nomi, colori e saldi. I saldi iniziali si riferiscono a <strong id="typesRef"></strong>. Le modifiche al saldo e alla maturazione ricalcolano anche i mesi precedenti al mese visualizzato, a partire dalla data di riferimento.</p><div id="typeList"></div><button class="btn" id="addType" type="button">+ Aggiungi tipologia</button><p class="notice error" data-error hidden></p></div><div class="dialog-actions"><button class="btn secondary" type="button" data-close>Annulla</button><button class="btn primary" type="submit">Salva</button></div></form></dialog>
<script>
'use strict';
let conditions = <?= json_encode($values, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
const csrf = <?= json_encode($csrf) ?>;
const $ = id => document.getElementById(id);
const months = ['Gennaio','Febbraio','Marzo','Aprile','Maggio','Giugno','Luglio','Agosto','Settembre','Ottobre','Novembre','Dicembre'];
const typeFor = (id,data=conditions) => data.tipologie.find(t=>t.id===id);
const format = new Intl.NumberFormat('it-IT',{minimumFractionDigits:2,maximumFractionDigits:2});
const fmt = value => format.format(value);
const pad = n => String(n).padStart(2,'0');
const monthKey = (year,month) => `${year}-${pad(month+1)}`;
const monthLabel = key => `${months[Number(key.slice(5,7))-1]} ${key.slice(0,4)}`;
const refMonth = data => data.dataRiferimento.slice(0,7);
const monthIndex = key => Number(key.slice(0,4))*12+Number(key.slice(5,7))-1;
const monthParts = index => [Math.floor(index/12),((index%12)+12)%12];
const validYear = value => Number.isInteger(Number(value)) && Number(value)>=1000 && Number(value)<=9999;
const today = new Date();
let viewYear = today.getFullYear(), viewMonth = today.getMonth(), selectedDate = '', pendingImport = null, saving = false;
for(const select of [$('mese'),$('baseMonth'),$('exportFromMonth'),$('exportToMonth')]) months.forEach((name,index)=>select.add(new Option(name,index)));
// Il saldo è quello all'apertura del mese. Prima del riferimento si procede a ritroso.
function computeBalances(key,data=conditions){
  const ref=refMonth(data),elapsed=monthIndex(key)-monthIndex(ref);
  const result=new Map(data.tipologie.filter(t=>t.tracked).map(t=>[t.id,{saldo:t.saldo+elapsed*t.incremento,used:0}]));
  for(const event of data.feste){
    const entry=result.get(event.type);if(!entry)continue;const month=event.date.slice(0,7);
    if(month>=ref&&month<key)entry.saldo-=event.hours;
    if(month>=key&&month<ref)entry.saldo+=event.hours;
    if(month===key)entry.used+=event.hours;
  }
  return result;
}
function referenceDate(key){return key+'-01T12:00:00.000Z';}
function localDateKey(now=new Date()){return monthKey(now.getFullYear(),now.getMonth())+'-'+pad(now.getDate());}
// Saldo effettivo alla data, senza addebitare i permessi futuri del mese.
function balancesAtDate(date,data){
  const key=date.slice(0,7),result=computeBalances(key,data);
  for(const event of data.feste)if(event.date.slice(0,7)===key&&event.date<=date&&result.has(event.type))result.get(event.type).saldo-=event.hours;
  return result;
}
function earliestMonth(events,key){return events.reduce((first,e)=>e.date.slice(0,7)<first?e.date.slice(0,7):first,key);}
function rebase(data,key){
  if(key===refMonth(data))return data;
  const balances=computeBalances(key,data);
  return {...data,dataRiferimento:referenceDate(key),tipologie:data.tipologie.map(t=>({...t,saldo:t.tracked?balances.get(t.id).saldo:0}))};
}
// Migrazione dei vecchi storici: il saldo al precedente riferimento non cambia.
conditions=rebase(conditions,earliestMonth(conditions.feste,refMonth(conditions)));
function contrast(hex){const rgb=hex.slice(1).match(/../g).map(v=>parseInt(v,16)/255).map(v=>v<=.04045?v/12.92:((v+.055)/1.055)**2.4);return .2126*rgb[0]+.7152*rgb[1]+.0722*rgb[2]>.179?'#000':'#fff';}
function readableColor(hex){let rgb=hex.slice(1).match(/../g).map(v=>parseInt(v,16));for(let i=0;i<20;i++){const c='#'+rgb.map(v=>v.toString(16).padStart(2,'0')).join('');if(contrast(c)==='#fff')return c;rgb=rgb.map(v=>Math.floor(v*.9));}return '#212529';}
function badgeColor(t){if(t.id==='rol'&&t.color.toLowerCase()==='#90ee90')return '#198754';if(t.id==='ferie'&&t.color.toLowerCase()==='#ffaaaa')return '#dc3545';return t.color;}
function setView(year,month){
  if(!validYear(year)||!Number.isInteger(month)||month<0||month>11)return;
  viewYear=Number(year);viewMonth=month;$('anno').value=viewYear;$('mese').value=viewMonth;goToMonth();
}
function shiftMonth(delta){const [year,month]=monthParts(viewYear*12+viewMonth+delta);setView(year,month);}
// Gestione esplicita di entrambe le frecce: dicembre/gennaio attraversano il confine dell'anno.
function cyclicKeys(select,yearInput,onChange){
  select.addEventListener('keydown',event=>{
    if(!['ArrowDown','ArrowUp'].includes(event.key)||event.altKey||event.ctrlKey||event.metaKey||!validYear(yearInput.value))return;
    event.preventDefault();
    const [year,month]=monthParts(Number(yearInput.value)*12+Number(select.value)+(event.key==='ArrowDown'?1:-1));
    if(!validYear(year))return;
    yearInput.value=year;select.value=month;onChange();
  });
}
cyclicKeys($('mese'),$('anno'),()=>setView(Number($('anno').value),Number($('mese').value)));
$('mese').addEventListener('change',()=>setView(validYear($('anno').value)?Number($('anno').value):viewYear,Number($('mese').value)));
$('anno').addEventListener('input',()=>{if(validYear($('anno').value))setView(Number($('anno').value),viewMonth);});
$('anno').addEventListener('change',()=>{if(!validYear($('anno').value))$('anno').value=viewYear;});
function goToMonth(){
  const key=monthKey(viewYear,viewMonth),balances=computeBalances(key);
  $('balances').replaceChildren();$('used').replaceChildren();$('legend').replaceChildren();
  for(const t of conditions.tipologie){
    const item=document.createElement('span'),swatch=document.createElement('i');swatch.className='swatch';swatch.style.backgroundColor=t.color;item.append(swatch,document.createTextNode(t.label));$('legend').append(item);
    if(!t.tracked)continue;
    const b=document.createElement('span');b.className='badge';b.style.backgroundColor=badgeColor(t);b.style.color=(t.id==='rol'&&t.color.toLowerCase()==='#90ee90')||(t.id==='ferie'&&t.color.toLowerCase()==='#ffaaaa')?'#fff':contrast(badgeColor(t));b.textContent=t.label+': '+fmt(balances.get(t.id).saldo);$('balances').append(b);
    $('used').append(document.createTextNode($('used').childNodes.length?', ':'Usati: '));const value=document.createElement('span');value.textContent=fmt(balances.get(t.id).used);value.style.color=t.id==='rol'&&t.color.toLowerCase()==='#90ee90'?'#0d6efd':readableColor(badgeColor(t));$('used').append(value,document.createTextNode(' ore ('+t.label+')'));
  }
  if(!balances.size){$('balances').textContent='—';$('used').textContent='Nessuna tipologia con saldo.';}
  const first=(new Date(viewYear,viewMonth,1).getDay()+6)%7,days=new Date(viewYear,viewMonth+1,0).getDate();
  const events=new Map(conditions.feste.map(event=>[event.date,event])),now=new Date(),nowKey=monthKey(now.getFullYear(),now.getMonth())+'-'+pad(now.getDate());
  const tbody=$('calendar').querySelector('tbody');tbody.replaceChildren();
  for(let offset=0;offset<Math.ceil((first+days)/7)*7;offset+=7){const tr=document.createElement('tr');for(let i=offset;i<offset+7;i++){
    const td=document.createElement('td'),day=i-first+1;tr.append(td);if(day<1||day>days)continue;
    const date=key+'-'+pad(day),event=events.get(date),button=document.createElement('button');button.type='button';button.className='day';button.disabled=saving;button.textContent=day;
    let description=day+' '+monthLabel(key);
    if(event){const t=typeFor(event.type);td.style.backgroundColor=t.color;button.style.color=contrast(t.color);description+=', '+t.label+', '+fmt(event.hours)+' ore'+(event.notes?', '+event.notes:'');button.title=description;}
    button.setAttribute('aria-label',description);if(date===nowKey){button.classList.add('today');button.setAttribute('aria-current','date');}button.addEventListener('click',()=>openEvent(date));td.append(button);
  }tbody.append(tr);}
}
function status(message,kind='success'){$('status').className='notice '+kind;$('status').textContent=message;$('status').hidden=!message;}
function dialogError(dialog,message=''){const node=dialog.querySelector('[data-error]');node.textContent=message;node.hidden=!message;}
function showDialog(dialog){dialogError(dialog);dialog.showModal();}
for(const dialog of document.querySelectorAll('dialog')){
  dialog.querySelectorAll('[data-close]').forEach(button=>button.addEventListener('click',()=>{if(!saving)dialog.close();}));
  dialog.addEventListener('cancel',event=>{if(saving)event.preventDefault();});
}
$('importDialog').addEventListener('close',()=>{pendingImport=null;});
async function persist(next,dialog,message,onSaved){
  if(saving)return;
  saving=true;dialogError(dialog);const submit=dialog.querySelector('button[type=submit]');submit.disabled=true;
  try{
    const response=await fetch(location.pathname+location.search,{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},body:JSON.stringify(next)});
    const result=await response.json();if(!response.ok||!result.conditions)throw new Error(result.error||'Salvataggio non riuscito.');
    conditions=result.conditions;dialog.close();if(onSaved)onSaved();status(message);
  }catch(error){dialogError(dialog,error instanceof SyntaxError?'Risposta del server non valida. I dati non sono stati confermati.':error.message||'Errore di rete. Riprova.');}
  finally{saving=false;submit.disabled=false;goToMonth();if(dialog===$('consolidateDialog'))updateConsolidation();if(dialog===$('importDialog')&&dialog.open)updateImportConfirm();}
}
function openEvent(date){
  selectedDate=date;const event=conditions.feste.find(item=>item.date===date);
  $('selectedDate').textContent=Number(date.slice(8))+' '+monthLabel(date.slice(0,7));
  $('rolFerie').replaceChildren(...conditions.tipologie.map(t=>new Option(t.label,t.id)),new Option('Elimina','delete'));$('rolFerie').value=event?.type??conditions.tipologie[0].id;$('hours').value=event?.hours??8;$('notes').value=event?.notes??'';
  updateEventFields();showDialog($('eventDialog'));
}
function updateEventFields(){const remove=$('rolFerie').value==='delete';$('hoursField').hidden=remove;$('notesField').hidden=remove;$('hours').disabled=remove;$('notes').disabled=remove;}
$('rolFerie').addEventListener('change',updateEventFields);
$('eventForm').addEventListener('submit',event=>{
  event.preventDefault();
  const type=$('rolFerie').value,hours=Number($('hours').value),feste=conditions.feste.filter(item=>item.date!==selectedDate);
  const key=selectedDate.slice(0,7),base=type!=='delete'&&key<refMonth(conditions)?rebase(conditions,key):conditions;
  if(type!=='delete')feste.push({date:selectedDate,hours,type,notes:$('notes').value});
  persist({...base,feste},$('eventDialog'),type==='delete'?'Registrazione eliminata.':'Registrazione salvata.');
});
function consolidation(){
  if(!validYear($('baseYear').value))return null;
  const key=monthKey(Number($('baseYear').value),Number($('baseMonth').value));
  if(key<=refMonth(conditions))return null;
  const balances=computeBalances(key),feste=conditions.feste.filter(item=>item.date.slice(0,7)>=key);
  const tipologie=conditions.tipologie.map(t=>({...t,saldo:t.tracked?balances.get(t.id).saldo:0}));
  if(tipologie.some(t=>!Number.isFinite(t.saldo)))return null;
  return {key,removed:conditions.feste.length-feste.length,next:{...conditions,tipologie,dataRiferimento:key+'-01T12:00:00.000Z',feste}};
}
function updateConsolidation(){
  const result=consolidation();$('confirmConsolidate').disabled=!result||saving;
  const preview=$('consolidatePreview');if(!result){preview.textContent='Scegli un mese successivo a '+monthLabel(refMonth(conditions))+'.';return;}
  preview.textContent='Nuovi saldi iniziali: '+(result.next.tipologie.filter(t=>t.tracked).map(t=>t.label+' '+fmt(t.saldo)+' h').join(' · ')||'nessun saldo')+'. '+result.removed+' registrazioni eliminate, '+result.next.feste.length+' conservate.';
}
$('consolidate').addEventListener('click',()=>{
  $('tools').open=false;const index=Math.max(viewYear*12+viewMonth,monthIndex(refMonth(conditions))+1);const [year,month]=monthParts(Math.min(index,9999*12+11));
  $('baseYear').value=year;$('baseMonth').value=month;updateConsolidation();showDialog($('consolidateDialog'));
});
cyclicKeys($('baseMonth'),$('baseYear'),updateConsolidation);$('baseMonth').addEventListener('change',updateConsolidation);$('baseYear').addEventListener('input',updateConsolidation);
$('consolidateForm').addEventListener('submit',event=>{event.preventDefault();const result=consolidation();if(!result)return;persist(result.next,$('consolidateDialog'),'Calendario consolidato.',()=>setView(Number(result.key.slice(0,4)),Number(result.key.slice(5,7))-1));});
// Esportazione di un intervallo inclusivo, con saldo di apertura ricalcolato.
function exportRange(){
  if(!validYear($('exportFromYear').value)||!validYear($('exportToYear').value))return {error:'Inserisci due anni validi.'};
  const from=monthKey(Number($('exportFromYear').value),Number($('exportFromMonth').value));
  const to=monthKey(Number($('exportToYear').value),Number($('exportToMonth').value));
  if(to<from)return {error:'Il mese finale non può precedere quello iniziale.'};
  const balances=computeBalances(from);
  const tipologie=conditions.tipologie.map(t=>({...t,saldo:t.tracked?balances.get(t.id).saldo:0}));
  if(tipologie.some(t=>!Number.isFinite(t.saldo)))return {error:'Impossibile calcolare i saldi iniziali.'};
  const feste=conditions.feste.filter(item=>item.date.slice(0,7)>=from&&item.date.slice(0,7)<=to);
  return {from,to,data:{...conditions,dataRiferimento:from+'-01T12:00:00.000Z',tipologie,feste}};
}
function updateExport(){
  const result=exportRange();$('confirmExport').disabled=!!result.error;
  $('exportPreview').textContent=result.error||`${result.data.feste.length} registrazioni · ${result.data.tipologie.length} tipologie. Saldi iniziali a ${monthLabel(result.from)}: ${result.data.tipologie.filter(t=>t.tracked).map(t=>t.label+' '+fmt(t.saldo)+' h').join(' · ')||'nessun saldo'}.`;
}
function downloadJSON(data,filename){
  const blob=new Blob([JSON.stringify(data,null,2)+'\n'],{type:'application/json'}),url=URL.createObjectURL(blob),link=document.createElement('a');
  link.href=url;link.download=filename;document.body.append(link);link.click();link.remove();setTimeout(()=>URL.revokeObjectURL(url),1000);
}
$('export').addEventListener('click',()=>{
  $('tools').open=false;
  const from=refMonth(conditions),current=localDateKey().slice(0,7);
  const to=conditions.feste.reduce((last,item)=>item.date.slice(0,7)>last?item.date.slice(0,7):last, [from,current,monthKey(viewYear,viewMonth)].sort().at(-1));
  for(const [prefix,key] of [['exportFrom',from],['exportTo',to]]){const [year,month]=monthParts(monthIndex(key));$(prefix+'Year').value=year;$(prefix+'Month').value=month;}
  updateExport();showDialog($('exportDialog'));
});
for(const prefix of ['exportFrom','exportTo']){
  cyclicKeys($(prefix+'Month'),$(prefix+'Year'),updateExport);
  $(prefix+'Month').addEventListener('change',updateExport);$(prefix+'Year').addEventListener('input',updateExport);
}
$('exportForm').addEventListener('submit',event=>{
  event.preventDefault();const result=exportRange();if(result.error)return;
  try{downloadJSON({...validateImport(result.data),periodoEsportazione:{dal:result.from,al:result.to}},`festometro-${result.from}_${result.to}.json`);$('exportDialog').close();}catch(error){dialogError($('exportDialog'),error.message);}
});
$('exportAll').addEventListener('click',()=>{
  const now=new Date();downloadJSON(conditions,`festometro-${monthKey(now.getFullYear(),now.getMonth())}-${pad(now.getDate())}.json`);$('exportDialog').close();
});
function validDate(date){if(typeof date!=='string'||!/^\d{4}-\d{2}-\d{2}$/.test(date))return false;const [y,m,d]=date.split('-').map(Number);return validYear(y)&&m>=1&&m<=12&&d>=1&&d<=new Date(y,m,0).getDate();}
function numeric(value){return (typeof value==='number'||(typeof value==='string'&&/^[+-]?(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?$/i.test(value.trim())))&&Number.isFinite(Number(value));}
function validateImport(data){
  const keys=['rol','ferie','incrementoRolMensile','incrementoFerieMensile','dataRiferimento','feste'];
  const exact=(obj,expected)=>obj&&typeof obj==='object'&&!Array.isArray(obj)&&Object.keys(obj).length===expected.length&&expected.every(key=>Object.hasOwn(obj,key));
  if(exact(data,keys)&&keys.slice(0,4).every(key=>numeric(data[key]))){data={dataRiferimento:data.dataRiferimento,feste:data.feste,tipologie:[{id:'rol',label:'ROL',color:'#90ee90',saldo:Number(data.rol),incremento:Number(data.incrementoRolMensile),tracked:true},{id:'ferie',label:'Ferie',color:'#ffaaaa',saldo:Number(data.ferie),incremento:Number(data.incrementoFerieMensile),tracked:true},{id:'festa',label:'Festività',color:'#ff0000',saldo:0,incremento:0,tracked:false}]};}
  if(!exact(data,['dataRiferimento','feste','tipologie'])||!Array.isArray(data.feste)||!Array.isArray(data.tipologie)||typeof data.dataRiferimento!=='string'||!/^\d{4}-\d{2}-01(?:T12:00:00\.000Z)?$/.test(data.dataRiferimento)||!validDate(data.dataRiferimento.slice(0,10)))throw new Error('Il JSON non contiene una struttura Festometro valida.');
  const ids=new Set();for(const t of data.tipologie){if(!exact(t,['id','label','color','saldo','incremento','tracked'])||typeof t.id!=='string'||!/^[a-z][a-z0-9_-]{0,63}$/.test(t.id)||t.id==='delete'||ids.has(t.id)||typeof t.label!=='string'||!t.label.trim()||new TextEncoder().encode(t.label).length>200||typeof t.color!=='string'||!/^#[0-9a-f]{6}$/i.test(t.color)||typeof t.tracked!=='boolean'||(t.id==='festa'&&t.tracked)||!numeric(t.saldo)||!numeric(t.incremento))throw new Error('Il JSON contiene una tipologia non valida.');ids.add(t.id);}
  if(!ids.has('festa'))throw new Error('Manca la tipologia obbligatoria Festività.');
  const seen=new Set();for(const event of data.feste){if(!exact(event,['date','hours','type','notes'])||!validDate(event.date)||!numeric(event.hours)||Number(event.hours)<0||!ids.has(event.type)||typeof event.notes!=='string'||seen.has(event.date))throw new Error('Il JSON contiene una registrazione non valida o una data duplicata.');seen.add(event.date);}
  return {...data,dataRiferimento:data.dataRiferimento.slice(0,10)+'T12:00:00.000Z',tipologie:data.tipologie.map(t=>({...t,label:t.label.trim(),saldo:t.tracked?Number(t.saldo):0,incremento:t.tracked?Number(t.incremento):0})),feste:data.feste.map(event=>({...event,hours:Number(event.hours)}))};
}
// I backup completi conservano il formato originale. I file parziali dichiarano il periodo.
function parseImportFile(raw){
  let period=null;
  if(raw&&Object.hasOwn(raw,'periodoEsportazione')){
    const {periodoEsportazione,...rest}=raw;raw=rest;period=periodoEsportazione;
    if(!period||typeof period!=='object'||typeof period.dal!=='string'||typeof period.al!=='string'||!validDate(period.dal+'-01')||!validDate(period.al+'-01')||period.dal>period.al)throw new Error('Periodo di esportazione non valido.');
  }
  const data=validateImport(raw);
  if(period&&(refMonth(data)!==period.dal||data.feste.some(e=>e.date.slice(0,7)<period.dal||e.date.slice(0,7)>period.al)))throw new Error('Le registrazioni non corrispondono al periodo esportato.');
  return {data,period};
}
// Unione per data; le note non determinano un conflitto.
function planImport(current,incoming,period=null,date=localDateKey()){
  const events=new Map(current.feste.map(e=>[e.date,{...e}])),conflicts=[];
  let added=0,duplicates=0,notesFilled=0,notesKept=0;
  for(const entry of incoming.feste){
    const local=events.get(entry.date);
    if(!local){events.set(entry.date,{...entry});added++;continue;}
    if(local.type===entry.type&&Number(local.hours)===Number(entry.hours)){
      duplicates++;
      if(!local.notes.trim()&&entry.notes.trim()){local.notes=entry.notes;notesFilled++;}
      else if(entry.notes.trim()&&local.notes!==entry.notes)notesKept++;
    }else conflicts.push({date:entry.date,local:{...local},incoming:{...entry}});
  }
  // Per un export parziale, completa l'evoluzione fuori intervallo con le date locali note.
  const comparable=period?{...incoming,feste:[...incoming.feste,...current.feste.filter(e=>(e.date.slice(0,7)<period.dal||e.date.slice(0,7)>period.al)&&typeFor(e.type,incoming))]}:incoming;
  const localBalances=balancesAtDate(date,current),incomingBalances=balancesAtDate(date,comparable),differences=[];
  const newTypes=incoming.tipologie.filter(t=>!typeFor(t.id,current));
  for(const t of incoming.tipologie){
    const local=typeFor(t.id,current);if(!local||(!local.tracked&&!t.tracked))continue;
    const a=localBalances.get(t.id)?.saldo,b=incomingBalances.get(t.id)?.saldo;
    // Tolleranza di mezzo centesimo d'ora per gli arrotondamenti delle maturazioni.
    if(local.tracked!==t.tracked||Math.abs(a-b)>=0.005||Math.abs(local.incremento-t.incremento)>=0.005)differences.push({local,incoming:t,a,b});
  }
  return {current,incoming,period,date,events,conflicts,added,duplicates,notesFilled,notesKept,newTypes,localBalances,incomingBalances,differences};
}
// Riferimento comune e saldi iniziali ricavati senza contare due volte le giornate.
function mergeImport(plan,selections=[],mode='local'){
  const {current,incoming}=plan,events=new Map(plan.events);let replaced=0;
  for(const [index,c] of plan.conflicts.entries()){
    if(!['local','incoming'].includes(selections[index]))throw new Error('Seleziona una registrazione per ogni conflitto.');
    if(selections[index]==='incoming'){events.set(c.date,c.incoming);replaced++;}
  }
  const feste=[...events.values()].sort((a,b)=>a.date.localeCompare(b.date));
  const preferred=mode==='incoming'?refMonth(incoming):[refMonth(current),refMonth(incoming)].sort()[0];
  const ref=earliestMonth(feste,preferred);
  const ids=[...new Set([...current.tipologie.map(t=>t.id),...incoming.tipologie.map(t=>t.id)])];
  const tipologie=ids.map(id=>{
    const local=typeFor(id,current),remote=typeFor(id,incoming);
    const useIncoming=!!remote&&(mode==='incoming'||!local),t=useIncoming?remote:local;
    if(!t.tracked)return {...t,saldo:0};
    if(useIncoming){
      // Mantiene il saldo dichiarato dal file al suo riferimento, anche se il calendario viene esteso indietro.
      const source={dataRiferimento:incoming.dataRiferimento,tipologie:[t],feste};
      return {...t,saldo:computeBalances(ref,source).get(id).saldo};
    }
    // Inverti l'evoluzione del calendario unito per conservare il saldo locale ad oggi.
    const zero={dataRiferimento:referenceDate(ref),tipologie:[{...t,saldo:0}],feste};
    return {...t,saldo:plan.localBalances.get(id).saldo-balancesAtDate(plan.date,zero).get(id).saldo};
  });
  return {next:validateImport({dataRiferimento:referenceDate(ref),tipologie,feste}),replaced};
}
function importSummary(plan){
  $('importPreview').textContent=`Nuove registrazioni: ${plan.added} · Duplicati: ${plan.duplicates} · Conflitti: ${plan.conflicts.length}.`+(plan.notesFilled?` Note mancanti completate: ${plan.notesFilled}.`:'')+(plan.notesKept?` Note locali conservate: ${plan.notesKept}.`:'');
  $('importSettings').textContent=`Confronto al ${plan.date.split('-').reverse().join('/')}, inclusi i consumi fino a oggi. Nuove tipologie: ${plan.newTypes.length}.`+(plan.period&&(plan.period.al<plan.date.slice(0,7)||plan.period.dal>plan.date.slice(0,7))?' Il file è parziale: fuori dal periodo esportato il confronto usa le registrazioni locali disponibili.':'')+(!plan.differences.length?' I conteggi comuni coincidono.':'');
  $('importBalanceChoices').hidden=!plan.differences.length;
  $('importBalanceDetails').textContent='I conteggi o le maturazioni non coincidono:\n'+plan.differences.map(d=>`${d.local.label}: attuale ${d.a===undefined?'senza saldo':fmt(d.a)+' h'} · import ${d.b===undefined?'senza saldo':fmt(d.b)+' h'}`+(d.local.tracked&&d.incoming.tracked&&Math.abs(d.local.incremento-d.incoming.incremento)>=0.005?` (maturazione: ${fmt(d.local.incremento)} / ${fmt(d.incoming.incremento)} h/mese)`:'')).join('\n');
}
function conflictOption(conflict,source,index,data){
  const event=conflict[source],type=typeFor(event.type,data),label=document.createElement('label');label.className='conflict-option';
  const radio=document.createElement('input');radio.type='radio';radio.name='conflict-'+index;radio.value=source;radio.required=true;
  const detail=document.createElement('span'),head=document.createElement('strong'),description=document.createElement('span');
  head.textContent=source==='local'?'Mantieni attuale':'Usa importata';description.className='conflict-detail';
  const swatch=document.createElement('i');swatch.className='swatch';swatch.style.backgroundColor=type.color;
  description.append(swatch,document.createTextNode(type.label+' · '+fmt(event.hours)+' h'));
  detail.append(head,description);if(event.notes){const note=document.createElement('span');note.className='conflict-note';note.textContent=event.notes;detail.append(note);}
  label.append(radio,detail);return label;
}
function importSelections(plan){return plan.conflicts.map((c,index)=>$('conflictList').querySelector(`input[name="conflict-${index}"]:checked`)?.value);}
function importMode(plan){return plan.differences.length?$('importBalanceChoices').querySelector('input:checked')?.value:'local';}
function updateImportConfirm(){
  if(!pendingImport)return;
  const plan=pendingImport.plan,mode=importMode(plan),selections=importSelections(plan);
  $('confirmImport').disabled=saving||!mode||selections.some(x=>!x);
  $('importResult').textContent='';
  if(!$('confirmImport').disabled){
    try{
      const {next}=mergeImport(plan,selections,mode),balances=balancesAtDate(plan.date,next);
      $('importResult').textContent=`Nuovo riferimento: ${monthLabel(refMonth(next))}. Saldi al ${plan.date.split('-').reverse().join('/')}: ${next.tipologie.filter(t=>t.tracked).map(t=>t.label+' '+fmt(balances.get(t.id).saldo)+' h').join(' · ')||'nessun saldo'}. Tutte le giornate saranno modificabili.`;
    }catch(error){$('importResult').textContent=error.message;$('confirmImport').disabled=true;}
  }
}
function showImport(file,data,period){
  const plan=planImport(conditions,data,period);pendingImport={plan};$('importName').textContent=file;
  $('importBalanceChoices').querySelectorAll('input').forEach(input=>input.checked=false);
  importSummary(plan);
  $('conflictList').replaceChildren();$('importConflicts').hidden=!plan.conflicts.length;
  plan.conflicts.forEach((conflict,index)=>{
    const group=document.createElement('fieldset'),legend=document.createElement('legend');group.className='conflict-row';legend.textContent=conflict.date.split('-').reverse().join('/');
    group.append(legend,conflictOption(conflict,'local',index,conditions),conflictOption(conflict,'incoming',index,data));$('conflictList').append(group);
  });
  updateImportConfirm();showDialog($('importDialog'));
  // Nessun conflitto: salva direttamente, lasciando la modale aperta soltanto in caso di errore.
  if(!plan.conflicts.length&&!plan.differences.length)submitImport();
}
$('importBalanceChoices').addEventListener('change',updateImportConfirm);
$('conflictList').addEventListener('change',updateImportConfirm);
$('import').addEventListener('click',()=>{$('tools').open=false;$('jsonFile').click();});
$('jsonFile').addEventListener('change',async()=>{
  const file=$('jsonFile').files[0];$('jsonFile').value='';if(!file||saving)return;
  try{const {data,period}=parseImportFile(JSON.parse(await file.text()));showImport(file.name,data,period);}
  catch(error){pendingImport=null;status(error instanceof SyntaxError?'Il file non è un JSON valido.':error.message,'error');}
});
function submitImport(){
  if(!pendingImport||saving)return;
  try{
    const plan=pendingImport.plan,mode=importMode(plan);if(!mode)throw new Error('Scegli quali conteggi mantenere.');
    const {next,replaced}=mergeImport(plan,importSelections(plan),mode);
    persist(next,$('importDialog'),`Importazione completata: ${plan.added} aggiunte, ${replaced} sostituite su tua scelta, ${plan.duplicates} duplicati senza nuove registrazioni.`);
  }catch(error){dialogError($('importDialog'),error.message);}
}
$('importForm').addEventListener('submit',event=>{event.preventDefault();submitImport();});
let draftTypes=[];
function makeField(labelText,input){const wrap=document.createElement('div'),label=document.createElement('label');wrap.className='field';label.textContent=labelText;label.htmlFor=input.id;wrap.append(label,input);return wrap;}
function makeInput(id,type,value){const input=document.createElement('input');input.id=id;input.type=type;input.value=value;input.className='form-control';return input;}
function renderTypes(){
  $('typeList').replaceChildren();
  for(const t of draftTypes){
    const row=document.createElement('div');row.className='type-row';const head=document.createElement('div');head.className='type-head';
    const name=makeInput('name-'+t.id,'text',t.label);name.required=true;name.maxLength=80;name.addEventListener('input',()=>t.label=name.value);
    const color=makeInput('color-'+t.id,'color',t.color);color.addEventListener('input',()=>t.color=color.value);
    const nameField=makeField('Nome',name),colorField=makeField('Colore',color);nameField.style.margin='0';colorField.style.margin='0';
    const del=document.createElement('button');del.type='button';del.className='btn';del.textContent='Elimina';
    const count=conditions.feste.filter(e=>e.type===t.id).length;del.disabled=t.id==='festa'||count>0;
    del.addEventListener('click',()=>{if(!confirm('Eliminare questa tipologia e il suo eventuale saldo? La modifica sarà effettiva al salvataggio.'))return;draftTypes=draftTypes.filter(item=>item.id!==t.id);renderTypes();});head.append(nameField,colorField,del);row.append(head);
    const check=document.createElement('input');check.type='checkbox';check.id='tracked-'+t.id;check.checked=t.tracked;check.disabled=t.id==='festa';const label=document.createElement('label');label.className='check';label.append(check,document.createTextNode('Gestisci saldo e maturazione mensile'));row.append(label);
    const fields=document.createElement('div');fields.className='field-row';fields.hidden=!t.tracked;
    const saldo=makeInput('saldo-'+t.id,'number',t.saldo),inc=makeInput('inc-'+t.id,'number',t.incremento);for(const input of [saldo,inc]){input.step='any';input.required=true;input.disabled=!t.tracked;}saldo.addEventListener('input',()=>t.saldo=saldo.value);inc.addEventListener('input',()=>t.incremento=inc.value);fields.append(makeField('Saldo iniziale (ore)',saldo),makeField('Maturazione mensile (ore)',inc));row.append(fields);
    check.addEventListener('change',()=>{t.tracked=check.checked;fields.hidden=!check.checked;saldo.disabled=inc.disabled=!check.checked;});
    const note=document.createElement('p');note.className='type-note';note.textContent=t.id==='festa'?'Tipologia obbligatoria · senza saldo.':count?`${count} registrazioni: elimina o modifica prima le giornate per rimuovere questa tipologia.`:'Nessuna registrazione associata.';row.append(note);$('typeList').append(row);
  }
}
$('manageTypes').addEventListener('click',()=>{$('tools').open=false;draftTypes=conditions.tipologie.map(t=>({...t}));$('typesRef').textContent=monthLabel(refMonth(conditions));renderTypes();showDialog($('typesDialog'));});
$('addType').addEventListener('click',()=>{let id;do{id='tipo_'+Array.from(crypto.getRandomValues(new Uint32Array(2)),n=>n.toString(16)).join('_');}while(draftTypes.some(t=>t.id===id)||typeFor(id));draftTypes.push({id,label:'',color:'#a9c7ff',saldo:0,incremento:0,tracked:true});renderTypes();$('name-'+id).focus();});
$('typesForm').addEventListener('submit',event=>{event.preventDefault();try{const next=validateImport({...conditions,tipologie:draftTypes.map(t=>({...t,saldo:t.tracked?t.saldo:0,incremento:t.tracked?t.incremento:0}))});persist(next,$('typesDialog'),'Tipologie aggiornate.');}catch(error){dialogError($('typesDialog'),error.message);}});
document.addEventListener('click',event=>{if(!$('tools').contains(event.target))$('tools').open=false;});
document.addEventListener('keydown',event=>{if(event.key==='Escape')$('tools').open=false;});
setView(viewYear,viewMonth);
</script>
<?php } ?>
</body>
</html>
