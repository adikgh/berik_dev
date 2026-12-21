<?php include "../config/core.php";
	// Админ сайтының темасы: қараңғы режим және қыс безендіруі (қар жауу, шапкадағы қар қалпағы).
	// Мәндер sys_setting-те (adm_dark, adm_dark_def, adm_snow, adm_snow_n, adm_snow_cap, adm_snow_from, adm_snow_to),
	// админ оларды config/theme.php арқылы оқиды. Пайдаланушының өз таңдауы (жарық/қараңғы, қарды өшіру) оның браузерінде.
	dev_only('theme');
	require __DIR__ . '/lib.php';
	$page_bases = true; // бір өнім базасының баптауы (жоғарыда база таңдалады)
	$menu = 'theme'; $page_title = t::w('Admin theme', 'Админ темасы');
	$page_sub = t::w('Dark mode and winter decorations for every company admin.', 'Барлық компания админкасына қараңғы режим мен қыс безендіруі.');
	$tbl_ok = (bool)dev::row("SHOW TABLES LIKE 'sys_setting'");
	$v = $tbl_ok ? dth_get() : dth_defaults();
	$today = date('Y-m-d');
	$snow_now = $v['adm_snow'] === '1' && ($v['adm_snow_from'] === '' || $today >= $v['adm_snow_from']) && ($v['adm_snow_to'] === '' || $today <= $v['adm_snow_to']);
?>
<? include "../block/header.php"; ?>
<style>
	.th_page{display:flex;flex-direction:column;gap:16px;max-width:860px}
	.th_page .card{margin:0;display:flex;flex-direction:column;gap:14px}
	.th_page .card_h{margin-bottom:0}
	.th_f{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px}
	.th_f label{display:flex;flex-direction:column;gap:4px;min-width:0}
	.th_seg{display:flex;gap:6px;flex-wrap:wrap}
	.th_seg label{position:relative;display:flex;flex-direction:row;align-items:center;gap:8px;height:44px;padding:0 16px;border-radius:12px;background:#f1f3f0;cursor:pointer;font-weight:600;font-size:14px;color:#1c1f1d;transition:background-color .15s,color .15s}
	.th_seg label:has(input:checked){background:#e3f5ec;color:#08794b}
	.th_seg input{position:absolute;opacity:0;width:0;height:0;margin:0;pointer-events:none}
	.th_lb{margin:0 0 8px;font-size:13px;font-weight:600;color:#767c78}
	.th_st{font-size:13px;font-weight:700;padding:3px 10px;border-radius:20px;background:#eef0ec;color:#545a56}
	.th_st.on{background:#e3f5ec;color:#08794b}
</style>
<div class="th_page">
	<? if (!$tbl_ok): ?><p class="note"><?=t::w('Add the SQL to the database first (sys_setting table).', 'Алдымен базаға SQL қосыңыз (sys_setting кестесі).')?></p><? else: ?>
	<form class="card dv_c" data-post="get.php?save" autocomplete="off">
		<div class="card_h"><h2><i class="fal fa-moon"></i> <?=t::w('Dark mode', 'Қараңғы режим')?></h2>
			<span class="th_st <?=$v['adm_dark'] === '1' ? 'on' : ''?>"><?=$v['adm_dark'] === '1' ? t::w('On', 'Қосулы') : t::w('Off', 'Өшірулі')?></span></div>
		<label class="chk"><input type="checkbox" name="adm_dark" value="1" <?=$v['adm_dark'] === '1' ? 'checked' : ''?>> <?=t::w('Users can switch the theme (account menu ▸ Theme)', 'Пайдаланушы теманы өзі ауыстыра алады (аккаунт мәзірі ▸ Тема)')?></label>
		<div><p class="th_lb"><?=t::w('Theme for people who have not chosen one yet', 'Әлі таңдамаған адамдарға тема')?></p>
			<div class="th_seg">
				<? foreach (['light' => [t::w('Light', 'Жарық'), 'fa-sun'], 'dark' => [t::w('Dark', 'Қараңғы'), 'fa-moon'], 'auto' => [t::w('Auto (like the device)', 'Авто (құрылғыдағыдай)'), 'fa-desktop']] as $k => $x): ?>
					<label><input type="radio" name="adm_dark_def" value="<?=$k?>" <?=$v['adm_dark_def'] === $k ? 'checked' : ''?>><i class="fal <?=$x[1]?>"></i> <?=$x[0]?></label>
				<? endforeach ?>
			</div>
		</div>

		<div class="card_h" style="margin-top:8px"><h2><i class="fal fa-snowflake"></i> <?=t::w('Winter: snow', 'Қыс: қар')?></h2>
			<span class="th_st <?=$snow_now ? 'on' : ''?>"><?=$snow_now ? t::w('Snowing now', 'Қазір жауып тұр') : t::w('Off', 'Өшірулі')?></span></div>
		<label class="chk"><input type="checkbox" name="adm_snow" value="1" <?=$v['adm_snow'] === '1' ? 'checked' : ''?>> <?=t::w('Snow falls on admin pages (each user can hide it for themselves)', 'Админ беттерінде қар жауады (әр адам өзіне өшіре алады)')?></label>
		<label class="chk"><input type="checkbox" name="adm_snow_cap" value="1" <?=$v['adm_snow_cap'] === '1' ? 'checked' : ''?>> <?=t::w('Snow caps on the top menu', 'Жоғарғы мәзірдің үстінде қар қалпағы')?></label>
		<label class="chk"><input type="checkbox" name="adm_snow_pile" value="1" <?=$v['adm_snow_pile'] === '1' ? 'checked' : ''?>> <?=t::w('Snow piles up on the footer in waves', 'Қар футерге толқын-толқын болып жиналады')?></label>
		<label class="chk"><input type="checkbox" name="adm_snow_kids" value="1" <?=$v['adm_snow_kids'] === '1' ? 'checked' : ''?>> <?=t::w('Kids in the snow: sledging and building a snowman', 'Қардағы балалар: шана тебу, аққала жасау')?></label>
		<div class="th_f"><label><?=t::w('Highest pile, % of the screen height', 'Жиналған қардың ең биігі, экран биіктігінің %-ы')?><input type="number" name="adm_snow_pile_max" min="3" max="30" value="<?=dev::h($v['adm_snow_pile_max'])?>"></label></div>
		<div><p class="th_lb"><?=t::w('How much snow', 'Қар мөлшері')?></p>
			<div class="th_seg">
				<? foreach (['1' => t::w('A little', 'Аз'), '2' => t::w('Medium', 'Орташа'), '3' => t::w('A lot', 'Көп')] as $k => $x): ?>
					<label><input type="radio" name="adm_snow_n" value="<?=$k?>" <?=$v['adm_snow_n'] === (string)$k ? 'checked' : ''?>> <?=$x?></label>
				<? endforeach ?>
			</div>
		</div>
		<div class="th_f">
			<label><?=t::w('From (empty = now)', 'Басталуы (бос = қазірден)')?><input type="date" name="adm_snow_from" value="<?=dev::h($v['adm_snow_from'])?>"></label>
			<label><?=t::w('Until (empty = no end)', 'Аяқталуы (бос = шексіз)')?><input type="date" name="adm_snow_to" value="<?=dev::h($v['adm_snow_to'])?>"></label>
		</div>
		<div><button class="btn btn_g" type="submit"><i class="fal fa-check"></i><?=t::w('Save', 'Сақтау')?></button></div>
	</form>
	<? endif ?>
</div>
<? include "../block/footer.php"; ?>
