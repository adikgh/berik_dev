<?php include "../config/core.php";
	// Бір компанияның тағам мен санат фотоларын оның Google Drive папкасына көшіру (бұрын админде files/migrate.php). Екі түрі көшіріледі:
	//  - хостингтегі файл (админнің assets/uploads/products/ не catalog/) — dev оны админ сайтынан HTTP арқылы алады (drv_adm_url);
	//  - басқа Drive-тағы ашық сурет (lh3.googleusercontent.com/d/<id>), мысалы басқа жүйеден импортталған мәзір.
	// Әр басқанда 5 фото: Drive-қа жүктейді, «сілтемесі барлар көреді» қылады, img-ге жаңа Drive сілтемесін жазады.
	// Бұрынғы мәні company_file.path-та қалады (қажет болса қайтаруға). Хостингтегі файл өшірілмейді.
	dev_only('drive');
	require __DIR__ . '/lib.php';
	cfile::install();
	$cmp = (int)@$_GET['c'];
	$c = $cmp ? dev::row("select id, name from company where id = '$cmp' limit 1") : null;
	if (!$c) { header('location: /drive/'); exit; }

	if (isset($_GET['run'])) {
		header('Content-Type: application/json; charset=utf-8');
		$out = function ($a) { exit(json_encode($a, JSON_UNESCAPED_UNICODE)); };
		if (!dev_post_ok()) $out(['ok' => 0, 'msg' => t::w('Refresh the page and try again', 'Бетті жаңартып, қайта көріңіз')]);
		if (!cfile::drive_on()) $out(['ok' => 0, 'msg' => t::w('Google Drive is not connected', 'Google Drive қосылмаған')]);
		@set_time_limit(300);
		$skip = array_filter(explode(',', (string)@$_POST['skip']), function ($s) { return preg_match('/^[pc]\d+$/', $s); });
		$done = []; $fail = [];
		foreach (drv_tables() as $t => [$pre, $dir]) {
			$sk = array_map(function ($s) { return (int)substr($s, 1); }, array_filter($skip, function ($s) use ($pre) { return $s[0] === $pre; }));
			$lim = max(0, 5 - count($done) - count($fail));
			if (!$lim) break;
			foreach (dev::rows("select t.id, t.name_kz, t.img from $t t where " . drv_pending($cmp) . ($sk ? " and t.id not in (" . implode(',', $sk) . ")" : '') . " order by t.id limit $lim") as $p) {
				$pid = (int)$p['id']; $key = $pre . $pid;
				[$bytes, $mime, $e] = drv_fetch($p['img'], $dir);
				if (!$bytes) { $fail[] = ['id' => $key, 'n' => $p['name_kz'], 'msg' => $e]; continue; }
				$name = strpos($p['img'], DRV_LH3) === 0 ? $key . '.' . (['image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? 'jpg') : basename($p['img']);
				$f = cfile::put($bytes, $name, $mime, 'product', $cmp, $t === 'product' ? $pid : 0, $user_id, $p['img']);
				if (!$f || !cfile::make_public($f['drive_id'])) { $fail[] = ['id' => $key, 'n' => $p['name_kz'], 'msg' => cfile::$err ?: t::w('Drive error', 'Drive қатесі')]; continue; }
				$u = dev::e(cfile::img_url($f['drive_id']));
				$old = mysqli_real_escape_string(db::$connect, $p['img']);
				db::query("update $t set img = '$u'" . ($t === 'product' ? ", upd_dt = NOW()" : '') . " where id = '$pid' and company_id = '$cmp' and img = '$old'");
				$done[] = ['id' => $key, 'n' => $p['name_kz'], 'url' => cfile::img_url($f['drive_id'], 200)];
			}
		}
		$out(['ok' => 1, 'done' => $done, 'fail' => $fail, 'left' => drv_left($cmp)]);
	}

	$mg_n = cfile::drive_on() ? drv_left($cmp) : 0;
	$menu = 'drive'; $page_title = t::w('Move menu photos to Drive', 'Мәзір фотоларын Drive-қа көшіру');
	$page_sub = dev::h($c['name']) . ' · #' . $cmp;
	$page_back = ['/drive/', 'Google Drive'];
?>
<? include "../block/header.php"; ?>
<style>
	.mg_page{max-width:860px}
	.mg_page .card{margin:0;display:flex;flex-direction:column;gap:12px}
	.mg_page .card_h{margin-bottom:0}
	.mg_page p{margin:0;line-height:1.5}
	.mg_log{display:grid;gap:6px}
	.mg_row{display:flex;gap:10px;align-items:center;font-size:14px}
	.mg_row img{width:40px;height:40px;object-fit:cover;border-radius:8px}
	.mg_bad{color:var(--red)}
</style>
<div class="mg_page">
	<div class="card">
		<div class="card_h"><h2><i class="fab fa-google-drive"></i> <?=dev::h($c['name'])?></h2></div>
		<? if (!cfile::drive_on()): ?>
			<p><?=t::w('Connect Google Drive first.', 'Алдымен Google Drive-ты қосыңыз.')?> <a href="/drive/">Google Drive</a></p>
		<? else: ?>
			<p><?=t::w('Photos not on Drive yet (dishes and categories)', 'Drive-қа көшірілмеген фото (тағам мен санат)')?>: <b class="mg_left"><?=$mg_n?></b>.
				<?=t::w('They go to the folder', 'Олар мына папкаға көшеді')?> «<?=dev::h(GDRIVE_ROOT)?> / <?=dev::h(cfile::$kinds['product'])?> / <?=dev::h(cfile::cmp_label($cmp))?>».</p>
			<p class="note"><?=t::w('Photos kept on the hosting are taken from the admin site', 'Хостингтегі фотолар админ сайтынан алынады')?>: <?=dev::h(drv_adm_url())?></p>
			<? if ($mg_n): ?><div><button class="btn btn_g mg_go" type="button"><i class="fal fa-cloud-upload"></i><span><?=t::w('Start moving', 'Көшіруді бастау')?></span></button></div><? endif ?>
			<div class="mg_log"></div>
		<? endif ?>
	</div>
</div>
<script>
	(function () {
		var btn = document.querySelector('.mg_go'), log = document.querySelector('.mg_log'), skip = [], ok = 0, W = window.bw || {};
		if (!btn) return;
		function w(k, d) { return W[k] || d; }
		function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
		function txt(s) { btn.querySelector('span').textContent = s; }
		function step() {
			devPost('?c=<?=$cmp?>&run=1', { skip: skip.join(',') }).then(function (d) {
				if (!d.ok) { log.insertAdjacentHTML('afterbegin', '<div class="mg_bad">' + esc(d.msg) + '</div>'); btn.disabled = false; txt(w('Start moving', 'Көшіруді бастау')); return; }
				d.done.forEach(function (x) { ok++; log.insertAdjacentHTML('afterbegin', '<div class="mg_row"><img src="' + esc(x.url) + '" alt=""> ✓ ' + esc(x.n || ('#' + x.id)) + '</div>'); });
				d.fail.forEach(function (x) { skip.push(x.id); log.insertAdjacentHTML('afterbegin', '<div class="mg_row mg_bad">✗ ' + esc(x.n || ('#' + x.id)) + ': ' + esc(x.msg) + '</div>'); });
				document.querySelector('.mg_left').textContent = d.left;
				if (d.left > skip.length && (d.done.length || d.fail.length)) step();
				else txt(w('Done', 'Дайын') + ': ' + ok + (skip.length ? ' · ✗ ' + skip.length : ''));
			}).catch(function () { btn.disabled = false; txt(w('Start moving', 'Көшіруді бастау')); log.insertAdjacentHTML('afterbegin', '<div class="mg_bad">' + esc(w('Network error', 'Желі қатесі')) + '</div>'); });
		}
		btn.addEventListener('click', function () { if (btn.disabled) return; btn.disabled = true; txt(w('Moving...', 'Көшіріп жатырмыз...')); step(); });
	})();
</script>
<? include "../block/footer.php"; ?>
