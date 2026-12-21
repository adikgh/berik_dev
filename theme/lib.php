<?php
// Админ темасы (adm.berik.c config/theme.php оқиды): қараңғы режим және қыс безендіруі (қар). Барлығы sys_setting-те.
function dth_defaults() {
	return ['adm_dark' => '1', 'adm_dark_def' => 'light', 'adm_snow' => '1', 'adm_snow_n' => '2', 'adm_snow_cap' => '0', 'adm_snow_pile' => '1', 'adm_snow_pile_max' => '15', 'adm_snow_kids' => '1', 'adm_snow_from' => '', 'adm_snow_to' => ''];
}
function dth_get() {
	$r = [];
	foreach (dth_defaults() as $k => $d) $r[$k] = sys_set($k, $d);
	return $r;
}
// POST-тан тексеріп алу. Қате болса жолды қайтарады
function dth_clean($p) {
	$v = [
		'adm_dark' => !empty($p['adm_dark']) ? '1' : '0',
		'adm_dark_def' => in_array(@$p['adm_dark_def'], ['light', 'dark', 'auto'], true) ? $p['adm_dark_def'] : 'light',
		'adm_snow' => !empty($p['adm_snow']) ? '1' : '0',
		'adm_snow_n' => in_array((string)@$p['adm_snow_n'], ['1', '2', '3'], true) ? (string)$p['adm_snow_n'] : '2',
		'adm_snow_cap' => !empty($p['adm_snow_cap']) ? '1' : '0',
		'adm_snow_pile' => !empty($p['adm_snow_pile']) ? '1' : '0',
		'adm_snow_pile_max' => (string)max(3, min(30, (int)@$p['adm_snow_pile_max'] ?: 15)),
		'adm_snow_kids' => !empty($p['adm_snow_kids']) ? '1' : '0',
		'adm_snow_from' => trim((string)@$p['adm_snow_from']),
		'adm_snow_to' => trim((string)@$p['adm_snow_to']),
	];
	foreach (['adm_snow_from', 'adm_snow_to'] as $k)
		if ($v[$k] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v[$k])) return t::w('Wrong date', 'Күн қате');
	if ($v['adm_snow_from'] !== '' && $v['adm_snow_to'] !== '' && $v['adm_snow_from'] > $v['adm_snow_to']) return t::w('The start date is after the end date', 'Басталу күні аяқталу күнінен кейін тұр');
	return $v;
}
