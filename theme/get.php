<?php include "../config/core.php";
	header('Content-Type: application/json; charset=utf-8');
	function out($a) { exit(json_encode($a, JSON_UNESCAPED_UNICODE)); }
	if (!$user_id || !dev::can('theme')) out(['ok' => false, 'msg' => t::w('No access', 'Рұқсат жоқ')]);
	if (!dev_post_ok()) out(['ok' => false, 'msg' => t::w('Refresh the page and try again', 'Бетті жаңартып, қайта көріңіз')]);
	require __DIR__ . '/lib.php';
	if (!dev::row("SHOW TABLES LIKE 'sys_setting'")) out(['ok' => false, 'msg' => t::w('Add the SQL first', 'Алдымен SQL қосыңыз') . ' (sys_setting)']);

	if (isset($_GET['save'])) {
		$v = dth_clean($_POST);
		if (!is_array($v)) out(['ok' => false, 'msg' => $v]);
		$cur = dth_get(); $n = 0;
		foreach ($v as $k => $x) if ($x !== $cur[$k]) { if (!sys_set_put($k, $x, $user_id)) out(['ok' => false, 'msg' => t::w('Could not save to the database', 'Базаға сақталмады')]); $n++; }
		out(['ok' => true, 'msg' => $n ? t::w('Saved. Admin pages change on the next open.', 'Сақталды. Админ беттері келесі ашылғанда өзгереді.') : t::w('Nothing changed', 'Ештеңе өзгермеді')]);
	}
	out(['ok' => false, 'msg' => t::w('Error', 'Қате')]);
