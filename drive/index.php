<?php include "../config/core.php";
	// Google Drive: бүкіл жүйенің файл қоймасын қосу/ажырату (токен базада: sys_setting.gdrive_token, барлық сайтқа ортақ)
	// және тағам фотоларын компаниялар бойынша Drive-қа көшіру (migrate.php). Бұрын админде: files/drive.php, files/migrate.php.
	// Google OAuth Redirect URI: локалда http://localhost (Desktop client, сілтемені осында қоясыз),
	// live-та https://devb.gprog.kz/drive/ (Web client: Google ?code=... деп осы бетке өзі қайтарады). dev ▸ Кілттер ▸ Redirect URI.
	dev_only('drive');
	require __DIR__ . '/lib.php';
	cfile::install();

	// Ажырату (JSON, dev.js data-act)
	if (isset($_GET['off'])) {
		header('Content-Type: application/json; charset=utf-8');
		if (!dev_post_ok()) exit(json_encode(['ok' => false, 'msg' => t::w('Refresh the page and try again', 'Бетті жаңартып, қайта көріңіз')], JSON_UNESCAPED_UNICODE));
		cfile::disconnect();
		exit(json_encode(['ok' => true, 'msg' => t::w('Google Drive disconnected', 'Google Drive ажыратылды')], JSON_UNESCAPED_UNICODE));
	}

	$msg = ''; $err = '';
	// Google кіруден кейін: ?code=...&state=... (Web client) не қойылған сілтеме/код (Desktop client, localhost)
	$code = (string)@$_GET['code']; $state = (string)@$_GET['state'];
	if ($code === '' && isset($_POST['code'])) {
		if (!dev_post_ok()) $err = t::w('Refresh the page and try again', 'Бетті жаңартып, қайта көріңіз');
		else {
			$v = trim((string)$_POST['code']);
			if (preg_match('~[?&]code=([^&#\s]+)~', $v, $m)) $code = urldecode($m[1]); else $code = $v;
			if (preg_match('~[?&]state=([^&#\s]+)~', $v, $m)) $state = urldecode($m[1]);
		}
	}
	if ($code !== '' && !$err && cfile::drive_conf()) {
		if (empty($_SESSION['gd_state']) || !hash_equals($_SESSION['gd_state'], $state)) $err = t::w('The link is out of date. Press «Connect Google Drive» again.', 'Сілтеме ескірген. «Google Drive қосу» батырмасын қайта басыңыз.');
		elseif (cfile::connect($code)) { $msg = t::w('Google Drive connected', 'Google Drive қосылды'); unset($_SESSION['gd_state']); }
		else $err = cfile::$err;
	}
	if (isset($_GET['connect']) && cfile::drive_conf()) {
		$_SESSION['gd_state'] = bin2hex(random_bytes(12));
		header('location: ' . cfile::auth_url($_SESSION['gd_state'])); exit;
	}
	$tok = cfile::tok();
	$on = cfile::drive_on();
	// Redirect осы бетке келмесе (localhost не басқа сайт), сілтемені қолмен қою формасы көрсетіледі
	$self_redirect = (bool)preg_match('~/drive/?$~', rtrim(explode('?', GDRIVE_REDIRECT)[0], '/') . '/');

	// Фото көшіру: архивте емес компаниялар бойынша қалғаны
	$left = $on ? array_diff_key(drv_left_all(), dev::rows("select company_id from company_sub where arh = 1", 'company_id')) : [];
	$cmps = $left ? dev::rows("select id, name from company where id in (" . implode(',', array_map('intval', array_keys($left))) . ")", 'id') : [];

	$page_bases = true; // бір өнім базасының баптауы (жоғарыда база таңдалады)

	$menu = 'drive'; $page_title = 'Google Drive';
	$page_sub = t::w('Storage for the files of all companies (menu photos, waybills). The connection is shared by all sites.', 'Барлық компания файлдарының қоймасы (мәзір фотолары, накладнойлар). Қосылым барлық сайтқа ортақ.');
?>
<? include "../block/header.php"; ?>
<style>
	.gd_page{display:flex;flex-direction:column;gap:16px;max-width:860px}
	.gd_page .card{margin:0;display:flex;flex-direction:column;gap:12px}
	.gd_page .card_h{margin-bottom:0}
	.gd_page p{margin:0;line-height:1.5}
	.gd_ok{color:#1a9b4b}.gd_no{color:var(--mut)}.gd_err{color:var(--red)}
	.gd_paste{display:grid;gap:8px}
	.gd_row{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;padding:10px 0;border-top:1px solid var(--line)}
	.gd_row b{display:block}.gd_row span{color:var(--mut);font-size:13px;font-weight:600}
</style>
<div class="gd_page">
	<? if ($msg): ?><p class="hint"><i class="fal fa-check"></i> <?=dev::h($msg)?></p><? endif ?>
	<? if ($err): ?><p class="hint gd_err"><i class="fal fa-exclamation-triangle"></i> <?=dev::h($err)?></p><? endif ?>
	<? if ($gd_dead = cfile::dead()): // Google токенді қабылдамады (2026-12-08) ?>
		<p class="hint gd_err"><i class="fal fa-exclamation-triangle"></i> <?=dev::h(sprintf(t::w('Google stopped accepting the connection (%s). Files are not saved to Drive. Connect again below. If the Google app is in Testing mode, the connection lasts 7 days: publish it in Google Cloud Console ▸ OAuth consent screen ▸ Publish app.', 'Google қосылымды қабылдамай қойды (%s). Файлдар Drive-қа сақталмайды. Төменде қайта қосыңыз. Google қосымшасы Testing режимінде болса, қосылым 7 күн ғана тұрады: Google Cloud Console ▸ OAuth consent screen ▸ Publish app басыңыз.'), $gd_dead['dead']))?></p>
	<? endif ?>

	<div class="card">
		<div class="card_h"><h2><i class="fab fa-google-drive"></i> Google Drive</h2>
			<small class="<?=$on ? 'gd_ok' : 'gd_no'?>"><?=$on ? t::w('Connected', 'Қосулы') : t::w('Not connected', 'Қосылмаған')?></small>
		</div>
		<? if (!cfile::drive_conf()): ?>
			<p><?=t::w('Keys are missing. Fill in Client ID and Client secret in Keys ▸ Google Drive.', 'Кілттер жоқ. Кілттер ▸ Google Drive бөлімінде Client ID мен Client secret жазыңыз.')?></p>
			<? if (dev::can('keys')): ?><div><a class="btn btn_l" href="/keys/"><i class="fal fa-key"></i><?=t::w('Keys', 'Кілттер')?></a></div><? endif ?>
		<? elseif (!$on): ?>
			<p><?=t::w('Press the button and sign in with the Google account where the files will be kept.', 'Батырманы басып, файлдар сақталатын Google аккаунтымен кіріңіз.')?></p>
			<div><a class="btn btn_g" href="?connect=1"><i class="fab fa-google"></i><?=t::w('Connect Google Drive', 'Google Drive қосу')?></a></div>
			<? if (!empty($_SESSION['gd_state']) && !$self_redirect): ?>
				<form method="post" class="gd_paste" autocomplete="off">
					<input type="hidden" name="csrf" value="<?=dev::h($csrf)?>">
					<p class="note"><?=t::w('After you allow access, Google opens the «localhost» page (it may not open, that is normal). Copy the whole address of that page and paste it here:', 'Google-да рұқсат бергеннен кейін браузер «localhost» бетіне өтеді (ол ашылмауы мүмкін, бұл қалыпты). Сол беттің мекенжайын (address bar) толық көшіріп, осында қойыңыз:')?></p>
					<input type="text" name="code" placeholder="http://localhost/?state=...&code=...">
					<div><button class="btn btn_l" type="submit"><i class="fal fa-check"></i><?=t::w('Confirm', 'Растау')?></button></div>
				</form>
			<? endif ?>
		<? else: ?>
			<p><?=t::w('Account', 'Аккаунт')?>: <b><?=dev::h(@$tok['email'] ?: '—')?></b>. <?=t::w('Files go to the Drive folder', 'Файлдар Drive-тағы мына папкаға жиналады')?> «<?=dev::h(GDRIVE_ROOT)?>», <?=t::w('they are not kept on the hosting.', 'хостингте сақталмайды.')?></p>
			<div><button class="btn btn_r" type="button" data-act="?off" data-ask="<?=dev::h(t::w('Disconnect Google Drive? Files stay on Drive, new ones are not saved until you connect again.', 'Google Drive-ты ажыратамыз ба? Файлдар Drive-та қалады, қайта қосқанша жаңалары сақталмайды.'))?>"><i class="fal fa-unlink"></i><?=t::w('Disconnect', 'Ажырату')?></button></div>
		<? endif ?>
	</div>

	<? if ($on): ?>
	<div class="card">
		<div class="card_h"><h2><i class="fal fa-cloud-upload"></i> <?=t::w('Move menu photos to Drive', 'Мәзір фотоларын Drive-қа көшіру')?></h2></div>
		<p class="note"><?=t::w('Dish and category photos kept on the hosting or on another Drive are copied to the Drive folder of the company. Choose a company.', 'Хостингтегі не басқа Drive-тағы тағам мен санат фотолары компанияның Drive папкасына көшеді. Компанияны таңдаңыз.')?></p>
		<? if (!$left): ?>
			<p class="gd_ok"><i class="fal fa-check"></i> <?=t::w('All photos are already on Drive', 'Барлық фото Drive-та')?></p>
		<? else: foreach ($left as $cid => $n): ?>
			<div class="gd_row">
				<div><b><?=dev::h(@$cmps[$cid]['name'] ?: 'c' . $cid)?></b><span>#<?=$cid?> · <?=t::w('Photos left', 'Көшірілмеген фото')?>: <?=$n?></span></div>
				<a class="btn btn_l btn_s" href="migrate.php?c=<?=$cid?>"><i class="fal fa-cloud-upload"></i><?=t::w('Move', 'Көшіру')?></a>
			</div>
		<? endforeach; endif ?>
	</div>
	<? endif ?>
</div>
<? include "../block/footer.php"; ?>
