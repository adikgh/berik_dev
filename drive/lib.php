<?php
// Google Drive бөлімінің көмекшілері (dev/drive/). Админде бұрын files/drive.php мен files/migrate.php болған.
require_once DEV_ROOT . '/config/cfile.php';

// Хостингтегі фотолар админ сайтында жатыр. dev басқа сайттың папкасын оқымайды: файлды админнен HTTP арқылы алады.
// Домен ауысса — тек осы жерді өзгертіңіз.
function drv_adm_url() {
	return preg_match('~\.berik\.c$~', (string)@$_SERVER['HTTP_HOST']) ? 'http://adm.berik.c' : 'https://admb.gprog.kz';
}
const DRV_LH3 = 'https://lh3.googleusercontent.com/d/';
// кесте => [қысқа белгі, админдегі папка]
function drv_tables() { return ['product' => ['p', '/assets/uploads/products/'], 'product_catalog' => ['c', '/assets/uploads/catalog/']]; }

// Көшірілмегені: хостингтегі файл не сол компанияның Drive-ында жоқ lh3 сілтеме ($cmp = 0 — барлық компания)
function drv_pending($cmp = 0) {
	$l = DRV_LH3; $n = strlen($l) + 1;
	return ($cmp ? "t.company_id = '" . (int)$cmp . "' and " : '') . "t.img is not null and t.img <> '' and (t.img not like 'http%'
		or (t.img like '$l%' and not exists (select 1 from company_file f where f.company_id = t.company_id and f.drive_id = substring_index(substring(t.img, $n), '=', 1))))";
}
// Компаниялар бойынша көшірілмеген фото саны: [company_id => n]
function drv_left_all() {
	$a = [];
	foreach (array_keys(drv_tables()) as $t)
		foreach (dev::rows("select t.company_id, count(*) n from $t t where " . drv_pending() . " group by t.company_id") as $r) $a[(int)$r['company_id']] = (@$a[(int)$r['company_id']] ?: 0) + (int)$r['n'];
	return $a;
}
function drv_left($cmp) {
	$n = 0;
	foreach (array_keys(drv_tables()) as $t) $n += (int)dev::one("select count(*) from $t t where " . drv_pending($cmp));
	return $n;
}
function drv_lh3_id($img) { return explode('=', substr($img, strlen(DRV_LH3)))[0]; }

// Суреттің байттары: [bytes, mime, қате]. lh3 — түпнұсқа өлшемде, хостингтегісі — админ сайтынан
function drv_fetch($img, $dir) {
	$url = strpos($img, DRV_LH3) === 0 ? DRV_LH3 . drv_lh3_id($img) . '=s0' : drv_adm_url() . $dir . rawurlencode(basename($img));
	$ch = curl_init($url);
	curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_FOLLOWLOCATION => 1, CURLOPT_TIMEOUT => 60, CURLOPT_CONNECTTIMEOUT => 15]);
	$b = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); $mime = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
	curl_close($ch);
	if ($code != 200 || !$b || strpos($mime, 'image/') !== 0) return [null, null, ($code == 404 ? t::w('file not found', 'файл табылмады') : t::w('image did not open', 'сурет ашылмады')) . ' (' . $code . ')'];
	return [$b, trim(explode(';', $mime)[0]), ''];
}
