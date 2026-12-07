<?php
// Компанияны біріктіру: B компаниясы A-ның филиалы (точкасы) болады (2026-12-05).
// Ортақ кухня/закуп/жалақы, әр точканың өз мәзірі мен бағасы (company.branch_menu = 1).
// Барлық көшкен жолда src_company_id = B қалады: кейін қайта бөлуге болады. Журнал: company_merge.
//
// Кестелер қалай өңделеді:
//  көшеді (company_id = A, src_company_id = B):  self::$move
//  B-да қалады (A-ның баптауы жүреді): company_menu, company_receipt, company_sub, company_xpay, cost_setting, cost_setting_fact,
//     company_stop_setting, wb_setting, company_cashback_step, company_gift_tier (кэшбэк/сыйлық ережесі — A-ныкі),
//     company_payment, company_ref, company_ref_bonus (жазылым төлемдері мен реферал — B-ның тарихы)
//  қайталанса біріктіріледі: company_client (телефон / user_id), product_raw (атауы + өлшемі), company_raw_type (атауы),
//     supplier (атауы), product_raw_stock (точка+шикізат бойынша қосылады), courier_day_report (сол күн сол курьер — қосылады),
//     company_kassa_day branch 0 (компания жиыны — A-ның жиынына қосылады), company_staff (A-да белсенді болса B жолы архивке)
//  біріктірілмейді: product, product_catalog, product_comp — әр точканың өз мәзірі (бағасы бөлек), branch_id = B-ның точкасы

class cmerge {

	// company_id бағаны бар, толық көшетін кестелер
	public static $move = ['company_branch', 'company_ai_log', 'company_client', 'company_client_cashback', 'company_client_gift',
		'company_delivery_zone', 'company_device', 'company_file', 'company_kassa_day', 'company_pnl', 'company_promo', 'company_raw_type',
		'company_staff', 'company_stop_list', 'company_table', 'cost2_ai', 'courier_day_report', 'product', 'product_catalog', 'product_comp',
		'product_raw', 'product_raw_move', 'product_raw_stock', 'report_1', 'retail_orders', 'retail_orders_draft', 'retail_orders_xpay',
		'retail_shifts', 'revision', 'supplier', 'waybill'];
	// branch_id бос (NULL/0) не B-ның точкасы емес болса, B-ның негізгі точкасы қойылады
	// company_staff бөлек: директор/иесі/курьердің бос точкасы бос қалады (бүкіл компанияны көреді)
	public static $br_fix = ['retail_orders', 'retail_shifts', 'company_device', 'company_table', 'company_delivery_zone',
		'company_stop_list', 'product_raw_move', 'waybill', 'revision', 'report_1'];

	private static function q($sql) {
		$r = db::query($sql);
		if ($r === false) throw new Exception(mysqli_error(db::$connect) . ' | ' . mb_substr(preg_replace('/\s+/', ' ', $sql), 0, 200));
		return $r;
	}
	private static function rows($sql) { $q = self::q($sql); $r = []; while ($x = mysqli_fetch_assoc($q)) $r[] = $x; return $r; }
	private static function one($sql) { $r = mysqli_fetch_row(self::q($sql)); return $r ? $r[0] : null; }
	private static function has($t) { return (bool)mysqli_num_rows(db::query("SHOW TABLES LIKE '" . dev::e($t) . "'")); }
	private static function col($t, $c) { return (bool)mysqli_num_rows(db::query("SHOW COLUMNS FROM `$t` LIKE '" . dev::e($c) . "'")); }
	public static function ready() { return self::has('company_merge') && self::col('company', 'merged_into') && self::col('retail_orders', 'src_company_id') && self::col('product', 'branch_id'); }

	// атауды салыстыру кілті: кіші әріп, артық бос орынсыз
	public static function nk($s) { return mb_strtolower(trim(preg_replace('/\s+/u', ' ', strip_tags((string)$s))), 'UTF-8'); }
	private static function raw_key($r) { $n = self::nk($r['name_ru'] !== null && trim($r['name_ru']) !== '' ? $r['name_ru'] : $r['name_kz']); return $n === '' ? '' : $n . '|' . self::nk($r['unit']); }

	// Қайталанулар: B id => A id
	private static function dup_map($rows_a, $rows_b, $key) {
		$ka = []; foreach ($rows_a as $r) { $k = $key($r); if ($k !== '' && !isset($ka[$k])) $ka[$k] = (int)$r['id']; }
		$m = []; foreach ($rows_b as $r) { $k = $key($r); if ($k !== '' && isset($ka[$k])) $m[(int)$r['id']] = $ka[$k]; }
		return $m;
	}
	private static function client_map($a, $b) {
		$byp = []; $byu = [];
		foreach (self::rows("select id, phone, user_id from company_client where company_id = '$a'") as $r) {
			if ($r['phone'] !== '') $byp[$r['phone']] = (int)$r['id'];
			if ($r['user_id']) $byu[(int)$r['user_id']] = (int)$r['id'];
		}
		$m = [];
		foreach (self::rows("select id, phone, user_id from company_client where company_id = '$b'") as $r) {
			if ($r['phone'] !== '' && isset($byp[$r['phone']])) $m[(int)$r['id']] = $byp[$r['phone']];
			elseif ($r['user_id'] && isset($byu[(int)$r['user_id']])) $m[(int)$r['id']] = $byu[(int)$r['user_id']];
		}
		return $m;
	}

	// Алдын ала көру: не көшеді, не біріктіріледі. Ештеңе өзгертпейді.
	public static function preview($b, $a) {
		$b = (int)$b; $a = (int)$a;
		$p = ['counts' => [], 'dups' => []];
		foreach (self::$move as $t) if (self::has($t)) $p['counts'][$t] = (int)self::one("select count(*) from `$t` where company_id = '$b'");
		$p['counts']['retail_orders_products'] = (int)self::one("select count(*) from retail_orders_products p join retail_orders o on o.id = p.order_id where o.company_id = '$b'");
		$cm = self::client_map($a, $b);
		$p['dups']['company_client'] = count($cm);
		$ra = self::rows("select id, name_ru, name_kz, unit from product_raw where company_id = '$a'");
		$rb = self::rows("select id, name_ru, name_kz, unit from product_raw where company_id = '$b'");
		$rm = self::dup_map($ra, $rb, function ($r) { return self::raw_key($r); });
		$nm = []; foreach ($rb as $r) if (isset($rm[(int)$r['id']])) $nm[] = $r['name_ru'] ?: $r['name_kz'];
		$p['dups']['product_raw'] = $nm;
		$nk = function ($r) { return self::nk($r['name']); };
		$p['dups']['company_raw_type'] = count(self::dup_map(self::rows("select id, name from company_raw_type where company_id = '$a'"), self::rows("select id, name from company_raw_type where company_id = '$b'"), $nk));
		$sb = self::rows("select id, name from supplier where company_id = '$b'");
		$sm = self::dup_map(self::rows("select id, name from supplier where company_id = '$a'"), $sb, $nk);
		$nm = []; foreach ($sb as $r) if (isset($sm[(int)$r['id']])) $nm[] = $r['name'];
		$p['dups']['supplier'] = $nm;
		$p['dups']['staff'] = self::rows("select distinct u.id, u.name, u.phone from company_staff s join user u on u.id = s.user_id
			where s.company_id = '$b' and s.archive = 0 and exists (select 1 from company_staff x where x.company_id = '$a' and x.user_id = s.user_id and x.archive = 0)");
		$p['branches_b'] = self::rows("select id, name from company_branch where company_id = '$b' order by number, id");
		$p['branches_a'] = self::rows("select id, name from company_branch where company_id = '$a' order by number, id");
		return $p;
	}

	// Біріктіру: бір транзакция, кез келген қатеде бәрі кері қайтады. Қайтарады: company_merge.id не қате мәтіні.
	public static function run($b, $a, $uid) {
		$b = (int)$b; $a = (int)$a; $uid = (int)$uid;
		if (!self::ready()) return t::w('Add the merge SQL to the database first', 'Алдымен базаға біріктіру SQL-ын қосыңыз');
		if (!$a || !$b || $a == $b) return t::w('Pick another company', 'Басқа компанияны таңдаңыз');
		$ca = dev::row("select * from company where id = '$a'"); $cb = dev::row("select * from company where id = '$b'");
		if (!$ca || !$cb) return t::w('Company not found', 'Компания табылмады');
		if ($cb['merged_into'] || $ca['merged_into']) return t::w('This company is already merged', 'Бұл компания бұрын біріктірілген');

		$drv = new mysqli_driver(); $old_rep = $drv->report_mode;
		mysqli_report(MYSQLI_REPORT_OFF); // қатені өзіміз ұстаймыз (PHP 7.4 мен 8.1-де бірдей)
		self::q("SET SESSION innodb_lock_wait_timeout = 60");
		mysqli_begin_transaction(db::$connect);
		try {
			$map = []; $cnt = [];
			$now = date('Y-m-d H:i:s');

			// --- 1) B-ның точкалары: болмаса біреуі жасалады; негізгісі — бірінші точка
			$bb = array_map('intval', array_column(self::rows("select id from company_branch where company_id = '$b' order by number is null, number, id"), 'id'));
			if (!$bb) { self::q("insert into company_branch (company_id, name, number) values ('$b', '" . dev::e($cb['name']) . "', 1)"); $bb = [(int)mysqli_insert_id(db::$connect)]; }
			$main = $bb[0]; $bl = implode(',', $bb);
			$a_br = array_map('intval', array_column(self::rows("select id from company_branch where company_id = '$a' order by number is null, number, id"), 'id'));

			// --- 2) branch_id бос не бөтен болса — B-ның негізгі точкасы
			foreach (self::$br_fix as $t) if (self::has($t) && self::col($t, 'branch_id'))
				self::q("update `$t` set branch_id = '$main' where company_id = '$b' and (branch_id is null or branch_id = 0 or branch_id not in ($bl))");
			self::q("update company_staff set branch_id = '$main' where company_id = '$b' and ((branch_id is not null and branch_id not in ($bl)) or (branch_id is null and positions_id in (4, 5, 8, 9)))");

			// --- 3) Шикізат түрлері (атауы бойынша)
			$nk = function ($r) { return self::nk($r['name']); };
			$m = self::dup_map(self::rows("select id, name from company_raw_type where company_id = '$a'"), self::rows("select id, name from company_raw_type where company_id = '$b'"), $nk);
			foreach ($m as $o => $n) { self::q("update product_raw set type_id = '$n' where type_id = '$o' and company_id = '$b'"); self::q("delete from company_raw_type where id = '$o'"); }
			$map['company_raw_type'] = $m;

			// --- 4) Шикізат (атауы + өлшемі): барлық raw_id сілтемесі A-ның шикізатына
			$m = self::dup_map(self::rows("select id, name_ru, name_kz, unit from product_raw where company_id = '$a'"), self::rows("select id, name_ru, name_kz, unit from product_raw where company_id = '$b'"), function ($r) { return self::raw_key($r); });
			foreach ($m as $o => $n) {
				self::q("update product_comp set raw_id = '$n' where raw_id = '$o'");
				self::q("update product_comp_part set raw_id = '$n' where raw_id = '$o'");
				self::q("update waybill_item set raw_id = '$n' where raw_id = '$o'");
				if (self::has('supplier_item')) self::q("update supplier_item set raw_id = '$n' where raw_id = '$o'");
				// қозғалыс: бір тапсырыста екі B шикізаты бір A шикізатына түссе — саны қосылады
				self::q("update product_raw_move d join product_raw_move m on m.type = d.type and m.order_id = d.order_id and m.raw_id = '$n' set m.qty = m.qty + d.qty where d.raw_id = '$o' and d.order_id is not null");
				self::q("delete d from product_raw_move d join product_raw_move m on m.type = d.type and m.order_id = d.order_id and m.raw_id = '$n' where d.raw_id = '$o' and d.order_id is not null");
				self::q("update product_raw_move set raw_id = '$n' where raw_id = '$o'");
				self::q("update ignore revision_item set raw_id = '$n' where raw_id = '$o'");
				self::q("delete from revision_item where raw_id = '$o'");
				self::q("update ignore cost2_ai set ref_id = '$n' where kind = 'r' and ref_id = '$o'");
				self::q("delete from cost2_ai where kind = 'r' and ref_id = '$o'");
				self::q("update product_raw set price = '" . (int)self::one("select price from product_raw where id = '$o'") . "' where id = '$n' and (price is null or price = 0)");
				self::q("delete from product_raw where id = '$o'");
			}
			$map['product_raw'] = $m;

			// --- 5) Жеткізушілер (атауы бойынша)
			$m = self::dup_map(self::rows("select id, name from supplier where company_id = '$a'"), self::rows("select id, name from supplier where company_id = '$b'"), $nk);
			foreach ($m as $o => $n) {
				self::q("update waybill set supplier_id = '$n' where supplier_id = '$o'");
				if (self::has('supplier_item') && self::col('supplier_item', 'supplier_id')) self::q("update supplier_item set supplier_id = '$n' where supplier_id = '$o'");
				self::q("delete from supplier where id = '$o'");
			}
			$map['supplier'] = $m;

			// --- 6) Қойма қалдығы: B-ның жолдары точка+шикізат бойынша жиналып, A-ға қосылады
			$cnt['product_raw_stock'] = (int)self::one("select count(*) from product_raw_stock where company_id = '$b'");
			$rid = 'raw_id'; if ($map['product_raw']) { $rid = 'case raw_id'; foreach ($map['product_raw'] as $o => $n) $rid .= " when '$o' then '$n'"; $rid .= ' else raw_id end'; }
			self::q("insert into product_raw_stock (company_id, branch_id, raw_id, quantity, upd_dt, src_company_id)
				select '$a', if(branch_id in ($bl), branch_id, '$main'), $rid, sum(quantity), '$now', '$b' from product_raw_stock where company_id = '$b'
				group by if(branch_id in ($bl), branch_id, '$main'), $rid
				on duplicate key update product_raw_stock.quantity = product_raw_stock.quantity + values(quantity), product_raw_stock.upd_dt = values(upd_dt)");
			self::q("delete from product_raw_stock where company_id = '$b'");

			// --- 7) Клиенттер (телефон, не user_id): сомалар қосылады, тапсырыс/кэшбэк/сыйлық A-ның клиентіне
			$m = self::client_map($a, $b);
			foreach ($m as $o => $n) {
				$x = dev::row("select * from company_client where id = '$o'");
				self::q("update company_client set orders_cnt = orders_cnt + " . (int)$x['orders_cnt'] . ", total_sum = total_sum + " . (int)$x['total_sum'] . ",
					cashback_balance = cashback_balance + " . (int)$x['cashback_balance'] . ", ext_orders_cnt = ext_orders_cnt + " . (int)$x['ext_orders_cnt'] . ",
					ext_total_sum = ext_total_sum + " . (int)$x['ext_total_sum'] . ",
					first_dt = least(coalesce(first_dt, " . self::dt($x['first_dt']) . "), coalesce(" . self::dt($x['first_dt']) . ", first_dt)),
					last_dt = greatest(coalesce(last_dt, " . self::dt($x['last_dt']) . "), coalesce(" . self::dt($x['last_dt']) . ", last_dt)),
					ext_first_dt = least(coalesce(ext_first_dt, " . self::dt($x['ext_first_dt']) . "), coalesce(" . self::dt($x['ext_first_dt']) . ", ext_first_dt)),
					ext_last_dt = greatest(coalesce(ext_last_dt, " . self::dt($x['ext_last_dt']) . "), coalesce(" . self::dt($x['ext_last_dt']) . ", ext_last_dt)),
					name = if(name is null or name = '', " . self::s($x['name']) . ", name), user_id = coalesce(user_id, if(" . (int)$x['user_id'] . " > 0 and not exists (select 1 from (select user_id from company_client where company_id = '$a' and user_id = " . (int)$x['user_id'] . ") z), " . ((int)$x['user_id'] ?: 'NULL') . ", NULL)),
					upd_dt = '$now' where id = '$n'");
				self::q("update retail_orders set client_id = '$n' where client_id = '$o'");
				self::q("update company_client_cashback set client_id = '$n' where client_id = '$o'");
				self::q("update company_client_gift set client_id = '$n' where client_id = '$o'");
				self::q("delete from company_client where id = '$o'");
			}
			$map['company_client'] = $m;

			// --- 8) Жұмысшылар: A-да белсенді жолы болса — B-дағы жолы архивке, әйтпесе B-ның точкасымен көшеді
			$cnt['staff_archived'] = 0; $map['staff_archived'] = []; // қайта бөлгенде осылар архивтен шығады
			foreach (self::rows("select id, user_id from company_staff where company_id = '$b' and archive = 0 and user_id is not null") as $s)
				if (self::one("select id from company_staff where company_id = '$a' and user_id = '" . (int)$s['user_id'] . "' and archive = 0 limit 1")) {
					self::q("update company_staff set archive = 1 where id = '" . (int)$s['id'] . "'"); $cnt['staff_archived']++; $map['staff_archived'][] = (int)$s['id'];
				}

			// --- 9) Курьердің күндік есебі: сол күні сол курьер A-да да бар болса — сандары қосылады
			if (self::has('courier_day_report')) {
				$nums = ['orders', 'total', 'pay_qr', 'pay_cash', 'c_cash', 'c_kaspi', 'salary', 'to_cashbox', 'expenses', 'cash', 'kaspi'];
				$set = []; foreach ($nums as $n) $set[] = "x.`$n` = x.`$n` + y.`$n`";
				self::q("update courier_day_report x join courier_day_report y on y.company_id = '$b' and y.day = x.day and y.courier_id = x.courier_id set " . implode(', ', $set) . ", x.upd_dt = '$now' where x.company_id = '$a'");
				$cnt['courier_day_report_joined'] = (int)self::one("select count(*) from courier_day_report y join courier_day_report x on x.company_id = '$a' and x.day = y.day and x.courier_id = y.courier_id where y.company_id = '$b'");
				self::q("delete y from courier_day_report y join courier_day_report x on x.company_id = '$a' and x.day = y.day and x.courier_id = y.courier_id where y.company_id = '$b'");
			}

			// --- 10) ОПиУ/РНП: B-ның қолмен жазғандары B-ның точкасына
			if (self::col('company_pnl', 'branch_id')) self::q("update company_pnl set branch_id = '$main' where company_id = '$b' and branch_id = 0");

			// --- 11) Касса суреті: B-ның компания жиыны (branch 0) A-ның жиынына қосылады, точка жолдары өз точкасымен көшеді
			if (self::has('company_kassa_day')) {
				$kn = ['number', 'total', 'kept', 'refused', 'pay_cash', 'pay_qr', 'pay_transfer', 'pay_prepay', 'pay_red', 'pay_delivery', 'c_cash', 'c_kaspi', 'c_none', 'expenses', 'cash', 'kaspi', 'pp_cash', 'pp_qr', 'pp_tr', 'pp_red', 'dp_cash', 'dp_qr', 'dp_tr', 'dp_red'];
				$kn = array_values(array_filter($kn, function ($c) { return self::col('company_kassa_day', $c); }));
				$upd = []; foreach ($kn as $c) $upd[] = "company_kassa_day.`$c` = company_kassa_day.`$c` + values(`$c`)";
				self::q("insert into company_kassa_day (company_id, branch_id, day, kind, row_key, name, " . implode(', ', array_map(function ($c) { return "`$c`"; }, $kn)) . ", auto, ins_dt, src_company_id)
					select '$a', 0, s.day, s.kind, s.row_key, s.name, " . implode(', ', array_map(function ($c) { return "s.`$c`"; }, $kn)) . ", s.auto, s.ins_dt, '$b' from company_kassa_day s where s.company_id = '$b' and s.branch_id = 0 and s.kind in ('f', 'c')
					on duplicate key update " . implode(', ', $upd));
				self::q("insert ignore into company_kassa_day (company_id, branch_id, day, kind, row_key, name, auto, ins_dt, src_company_id)
					select '$a', 0, day, kind, row_key, name, auto, ins_dt, '$b' from company_kassa_day where company_id = '$b' and branch_id = 0 and kind not in ('f', 'c')");
				$cnt['company_kassa_day_total'] = (int)self::one("select count(*) from company_kassa_day where company_id = '$b' and branch_id = 0");
				self::q("delete from company_kassa_day where company_id = '$b' and branch_id = 0");
				self::q("delete from company_kassa_day where company_id = '$b' and branch_id not in ($bl)");
			}

			// --- 12) Мәзір: B-ның тағамдары мен категориялары өз точкасында. A бір точкалы болса, A-ның мәзірі A-ның точкасына бекітіледі
			self::q("update product set branch_id = '$main' where company_id = '$b' and (branch_id is null or branch_id not in ($bl))");
			self::q("update product_catalog set branch_id = '$main' where company_id = '$b' and (branch_id is null or branch_id not in ($bl))");
			$cnt['a_menu_bound'] = 0;
			if (count($a_br) == 1) {
				self::q("update product set branch_id = '{$a_br[0]}' where company_id = '$a' and branch_id is null");
				$cnt['a_menu_bound'] = mysqli_affected_rows(db::$connect);
				self::q("update product_catalog set branch_id = '{$a_br[0]}' where company_id = '$a' and branch_id is null");
			}

			// --- 13) Точкалар нөмірі A-ның соңынан
			$n0 = (int)self::one("select coalesce(max(number), 0) from company_branch where company_id = '$a'");
			foreach ($bb as $i => $id) self::q("update company_branch set number = '" . ($n0 + $i + 1) . "' where id = '$id'");

			// --- 14) Қалғанының бәрі A-ға
			foreach (self::$move as $t) {
				if (!self::has($t)) continue;
				self::q("update `$t` set src_company_id = coalesce(src_company_id, '$b'), company_id = '$a' where company_id = '$b'");
				$cnt[$t] = (isset($cnt[$t]) ? $cnt[$t] : 0) + mysqli_affected_rows(db::$connect);
			}

			// --- 15) Компания: B → A-ға біріктірілді, архивке; A-да точка бойынша мәзір қосылады
			self::q("update company set merged_into = '$a' where id = '$b'");
			self::q("update company set merged_into = '$a' where merged_into = '$b'"); // бұрын B-ға біріктірілгендер
			self::q("update company set branch_menu = 1 where id = '$a'");
			if (!dev::sub($b)) self::q("insert into company_sub (company_id) values ('$b')");
			self::q("update company_sub set arh = 1, arh_dt = '$now', upd_dt = '$now', note = " . self::s(mb_substr(trim('→ ' . $ca['name'] . ' (id ' . $a . ') · ' . (string)@dev::sub($b)['note']), 0, 250)) . " where company_id = '$b'");

			self::q("insert into company_merge (src_company_id, dst_company_id, branch_ids, counts, map, user_id, ins_dt) values ('$b', '$a', '$bl',
				" . self::s(json_encode($cnt)) . ", " . self::s(json_encode($map)) . ", " . ($uid ?: 'NULL') . ", '$now')");
			$mid = (int)mysqli_insert_id(db::$connect);
			mysqli_commit(db::$connect);
			mysqli_report($old_rep);
			return $mid;
		} catch (Throwable $e) {
			mysqli_rollback(db::$connect);
			mysqli_report($old_rep);
			error_log('cmerge: ' . $e->getMessage());
			return t::w('Error, nothing changed', 'Қате, ештеңе өзгермеді') . ': ' . $e->getMessage();
		}
	}
	// ---------------------------------------------------------------------------------------------
	// Қайта бөлу (2026-12-08): B қайтадан жеке компания. B-ның точкалары және сол точкалардағы барлық жол
	// (біріктіруден кейінгі жаңа тапсырыс, накладной, қозғалыс та), branch_id жоқ кестелерде src_company_id = B жолдар B-ға қайтады.
	// Біріктіруде жойылған қайталанулар (шикізат, түр, жеткізуші, клиент) қайта тумайды: B-ның жолдары A-ныкіне сілтесе,
	// сол жазбаның көшірмесі B-да жасалады (керісінше де: A-ның жолы B-дан қайтқан жазбаға сілтесе — A-да көшірме).
	// Ортақ болып қалатындар: касса суретінің компания жиыны (branch 0), бір күнге қосылған курьер есебі.

	public static function split_preview($b) {
		$b = (int)$b;
		$cb = dev::row("select * from company where id = '$b'");
		if (!$cb || !$cb['merged_into']) return null;
		$a = (int)$cb['merged_into'];
		$bl = self::split_branches($a, $b);
		$p = ['a' => $a, 'branches' => $bl ? self::rows("select id, name from company_branch where id in (" . implode(',', $bl) . ") order by number, id") : [], 'counts' => [],
			'a_left' => (int)self::one("select count(*) from company_branch where company_id = '$a'" . ($bl ? " and id not in (" . implode(',', $bl) . ")" : ''))];
		if ($bl) foreach (self::$move as $t) if (self::has($t) && $t != 'company_branch') {
			$n = (int)self::one("select count(*) from `$t` where company_id = '$a' and " . self::split_cond($t, $a, $b, implode(',', $bl)));
			if ($n) $p['counts'][$t] = $n;
		}
		return $p;
	}

	private static function split_branches($a, $b) {
		$mg = dev::row("select branch_ids from company_merge where src_company_id = '$b' and dst_company_id = '$a' order by id desc limit 1");
		$ids = array_filter(array_map('intval', explode(',', (string)@$mg['branch_ids'])));
		$q = "select id from company_branch where company_id = '$a' and (src_company_id = '$b'" . ($ids ? " or id in (" . implode(',', $ids) . ")" : '') . ")";
		return array_map('intval', array_column(self::rows($q), 'id'));
	}

	// Жол B-ға қайта ма: точкасы B-ныкі, не бастапқыда B-дан келген (точкасыз жол)
	private static function split_cond($t, $a, $b, $bl) {
		if ($t == 'company_branch') return "id in ($bl)";
		if ($t == 'company_kassa_day') return "branch_id in ($bl)"; // branch 0 — компания жиыны, A-да қалады
		$c = self::col($t, 'branch_id') ? "(branch_id in ($bl) or (src_company_id = '$b' and (branch_id is null or branch_id = 0)))" : "src_company_id = '$b'";
		// тапсырысқа байланған жолдар тапсырысымен бірге
		if (in_array($t, ['company_client_cashback', 'company_client_gift', 'retail_orders_draft', 'retail_orders_xpay']))
			$c = "($c or order_id in (select id from retail_orders where branch_id in ($bl)))";
		return $c;
	}

	// Жолдың көшірмесі басқа компанияда (id-сіз, src_company_id бос)
	private static function clone_row($t, $id, $to) {
		$cols = []; foreach (self::rows("show columns from `$t`") as $c) if ($c['Field'] != 'id') $cols[] = $c['Field'];
		$sel = array_map(function ($c) use ($to) { return $c == 'company_id' ? "'$to'" : ($c == 'src_company_id' ? 'NULL' : "`$c`"); }, $cols);
		self::q("insert into `$t` (`" . implode('`, `', $cols) . "`) select " . implode(', ', $sel) . " from `$t` where id = '" . (int)$id . "'");
		return (int)mysqli_insert_id(db::$connect);
	}

	// $from компаниясының жолдары $to компаниясының дайындама/шикізат/түр/жеткізуші/клиентіне сілтесе — $from-да көшірме жасалып, сілтеме соған ауысады
	private static function fix_refs($from, $to, &$made) {
		$ids = function ($sql) { return array_map('intval', array_column(self::rows($sql), 'id')); };
		// 1) Дайындамалар (тағам құрамы, жиынтық, ішкі дайындама) — жаңа көшірменің құрамы да тексерілу үшін қайталанады
		for ($guard = 0; $guard < 20; $guard++) {
			$need = $ids("select distinct c.id from product_comp c where c.company_id = '$to' and c.id in (
				select i.comp_id from product_item i join product p on p.id = i.product_id where p.company_id = '$from'
				union select s.comp_id from product_set_item s join product p on p.id = s.set_id where p.company_id = '$from'
				union select x.sub_comp_id from product_comp_part x join product_comp y on y.id = x.comp_id where y.company_id = '$from')");
			if (!$need) break;
			foreach ($need as $o) {
				$n = self::clone_row('product_comp', $o, $from); $made['product_comp'][$o] = $n;
				foreach ($ids("select id from product_comp_part where comp_id = '$o'") as $pp) { $np = self::clone_row('product_comp_part', $pp, $from); self::q("update product_comp_part set comp_id = '$n' where id = '$np'"); }
				self::q("update product_item i join product p on p.id = i.product_id set i.comp_id = '$n' where i.comp_id = '$o' and p.company_id = '$from'");
				self::q("update product_set_item s join product p on p.id = s.set_id set s.comp_id = '$n' where s.comp_id = '$o' and p.company_id = '$from'");
				self::q("update product_comp_part x join product_comp y on y.id = x.comp_id set x.sub_comp_id = '$n' where x.sub_comp_id = '$o' and y.company_id = '$from'");
			}
		}
		// 2) Шикізат
		$need = $ids("select distinct r.id from product_raw r where r.company_id = '$to' and r.id in (
			select raw_id from product_comp where company_id = '$from'
			union select x.raw_id from product_comp_part x join product_comp y on y.id = x.comp_id where y.company_id = '$from'
			union select i.raw_id from waybill_item i join waybill w on w.id = i.waybill_id where w.company_id = '$from'
			union select raw_id from product_raw_move where company_id = '$from'
			union select raw_id from product_raw_stock where company_id = '$from'
			union select i.raw_id from revision_item i join revision v on v.id = i.revision_id where v.company_id = '$from')");
		foreach ($need as $o) {
			$n = self::clone_row('product_raw', $o, $from); $made['product_raw'][$o] = $n;
			self::q("update product_comp set raw_id = '$n' where raw_id = '$o' and company_id = '$from'");
			self::q("update product_comp_part x join product_comp y on y.id = x.comp_id set x.raw_id = '$n' where x.raw_id = '$o' and y.company_id = '$from'");
			self::q("update waybill_item i join waybill w on w.id = i.waybill_id set i.raw_id = '$n' where i.raw_id = '$o' and w.company_id = '$from'");
			self::q("update product_raw_move set raw_id = '$n' where raw_id = '$o' and company_id = '$from'");
			self::q("update product_raw_stock set raw_id = '$n' where raw_id = '$o' and company_id = '$from'");
			self::q("update revision_item i join revision v on v.id = i.revision_id set i.raw_id = '$n' where i.raw_id = '$o' and v.company_id = '$from'");
		}
		// 3) Шикізат түрлері
		foreach ($ids("select distinct t.id from company_raw_type t join product_raw r on r.type_id = t.id where t.company_id = '$to' and r.company_id = '$from'") as $o) {
			$n = self::clone_row('company_raw_type', $o, $from); $made['company_raw_type'][$o] = $n;
			self::q("update product_raw set type_id = '$n' where type_id = '$o' and company_id = '$from'");
		}
		// 4) Жеткізушілер
		foreach ($ids("select distinct s.id from supplier s join waybill w on w.supplier_id = s.id where s.company_id = '$to' and w.company_id = '$from'") as $o) {
			$n = self::clone_row('supplier', $o, $from); $made['supplier'][$o] = $n;
			self::q("update waybill set supplier_id = '$n' where supplier_id = '$o' and company_id = '$from'");
		}
		// 5) Клиенттер: көшірмеде осы компанияның тапсырыстары мен кэшбэк қозғалысы ғана; түпнұсқадан сол сомалар алынады
		$need = $ids("select distinct c.id from company_client c where c.company_id = '$to' and c.id in (
			select client_id from retail_orders where company_id = '$from' union select client_id from company_client_cashback where company_id = '$from'
			union select client_id from company_client_gift where company_id = '$from')");
		foreach ($need as $o) {
			$x = dev::row("select phone, user_id from company_client where id = '$o'");
			$n = (int)self::one("select id from company_client where company_id = '$from' and (phone = " . self::s($x['phone']) . ($x['user_id'] ? " or user_id = '" . (int)$x['user_id'] . "'" : '') . ") limit 1");
			if (!$n) { $n = self::clone_row('company_client', $o, $from); self::q("update company_client set cashback_balance = 0, orders_cnt = 0, total_sum = 0 where id = '$n'"); }
			$made['company_client'][$o] = $n;
			self::q("update retail_orders set client_id = '$n' where client_id = '$o' and company_id = '$from'");
			self::q("update company_client_cashback set client_id = '$n' where client_id = '$o' and company_id = '$from'");
			self::q("update company_client_gift set client_id = '$n' where client_id = '$o' and company_id = '$from'");
			$cb = (int)self::one("select coalesce(sum(amount), 0) from company_client_cashback where client_id = '$n' and company_id = '$from'");
			$cb0 = (int)self::one("select cashback_balance from company_client where id = '$n'");
			$os = dev::row("select count(*) n, coalesce(sum(total), 0) s from retail_orders where client_id = '$n' and company_id = '$from' and (order_status is null or order_status not in (5, 6, 10))");
			$os0 = dev::row("select orders_cnt n, total_sum s from company_client where id = '$n'");
			$dn = (int)$os['n'] - (int)$os0['n']; $ds = (int)$os['s'] - (int)$os0['s']; $dc = $cb - $cb0;
			self::q("update company_client set cashback_balance = '$cb', orders_cnt = '" . (int)$os['n'] . "', total_sum = '" . (int)$os['s'] . "' where id = '$n'");
			self::q("update company_client set cashback_balance = cashback_balance - $dc, orders_cnt = greatest(0, orders_cnt - $dn), total_sum = greatest(0, total_sum - $ds) where id = '$o'");
		}
	}

	public static function split($b, $uid) {
		$b = (int)$b; $uid = (int)$uid;
		if (!self::ready()) return t::w('Add the merge SQL to the database first', 'Алдымен базаға біріктіру SQL-ын қосыңыз');
		$cb = dev::row("select * from company where id = '$b'");
		if (!$cb || !$cb['merged_into']) return t::w('This company is not merged', 'Бұл компания біріктірілмеген');
		$a = (int)$cb['merged_into'];
		$bl = self::split_branches($a, $b);
		if (!$bl) return t::w('No branches of this company were found', 'Бұл компанияның точкасы табылмады');
		if (!(int)self::one("select count(*) from company_branch where company_id = '$a' and id not in (" . implode(',', $bl) . ")")) return t::w('The main company would have no branch left', 'Негізгі компанияда точка қалмайды');
		$bls = implode(',', $bl);
		$mg = dev::row("select * from company_merge where src_company_id = '$b' and dst_company_id = '$a' order by id desc limit 1");
		$mmap = $mg ? (array)json_decode((string)$mg['map'], true) : [];

		$drv = new mysqli_driver(); $old_rep = $drv->report_mode;
		mysqli_report(MYSQLI_REPORT_OFF);
		self::q("SET SESSION innodb_lock_wait_timeout = 60");
		mysqli_begin_transaction(db::$connect);
		try {
			$now = date('Y-m-d H:i:s'); $cnt = []; $made = [];
			// 1) Жолдар B-ға: тапсырыстар алдымен (кэшбэк, сыйлық, черновик солармен бірге)
			$order = array_merge(['retail_orders'], array_values(array_diff(self::$move, ['retail_orders'])));
			foreach ($order as $t) {
				if (!self::has($t)) continue;
				$c = self::split_cond($t, $a, $b, $bls);
				if ($t == 'company_client_cashback' || $t == 'company_client_gift' || $t == 'retail_orders_draft' || $t == 'retail_orders_xpay')
					$c = str_replace("retail_orders where branch_id in ($bls)", "retail_orders where company_id = '$b'", $c);
				self::q("update `$t` set company_id = '$b', src_company_id = null where company_id = '$a' and $c");
				$cnt[$t] = mysqli_affected_rows(db::$connect);
			}
			// 2) Біріктіруде архивке түскен жұмысшылар
			$ar = isset($mmap['staff_archived']) ? array_map('intval', (array)$mmap['staff_archived']) : [];
			if (!$mmap || !isset($mmap['staff_archived'])) // ескі біріктіру: тізім сақталмаған — A-да да белсенді жұмысшының B-дағы архив жолы
				$ar = array_map('intval', array_column(self::rows("select s.id from company_staff s where s.company_id = '$b' and s.archive = 1 and s.user_id is not null
					and exists (select 1 from company_staff x where x.company_id = '$a' and x.user_id = s.user_id and x.archive = 0)"), 'id'));
			if ($ar) self::q("update company_staff set archive = 0 where company_id = '$b' and id in (" . implode(',', $ar) . ")");
			$cnt['staff_unarchived'] = count($ar);
			// 3) Екі жақтағы бөтен сілтемелер — көшірме
			self::fix_refs($b, $a, $made);
			self::fix_refs($a, $b, $made);
			foreach ($made as $t => $m) $cnt['copied_' . $t] = count($m);
			// 4) Компания қайта жеке
			self::q("update company set merged_into = null where id = '$b'");
			$bn = 0; foreach ($bl as $id) self::q("update company_branch set number = '" . (++$bn) . "' where id = '$id'");
			if (dev::sub($b)) self::q("update company_sub set arh = 0, arh_dt = null, upd_dt = '$now' where company_id = '$b' and note like '→%'");
			// 5) Журнал: соңғы біріктіру жазбасына бөлу белгісі
			if ($mg) {
				$c0 = (array)json_decode((string)$mg['counts'], true);
				$c0['split'] = ['dt' => $now, 'user_id' => $uid, 'counts' => $cnt];
				self::q("update company_merge set counts = " . self::s(json_encode($c0)) . " where id = '" . (int)$mg['id'] . "'");
			}
			mysqli_commit(db::$connect);
			mysqli_report($old_rep);
			return $cnt;
		} catch (Throwable $e) {
			mysqli_rollback(db::$connect);
			mysqli_report($old_rep);
			error_log('cmerge split: ' . $e->getMessage());
			return t::w('Error, nothing changed', 'Қате, ештеңе өзгермеді') . ': ' . $e->getMessage();
		}
	}


	private static function s($v) { return $v === null ? 'NULL' : "'" . mysqli_real_escape_string(db::$connect, (string)$v) . "'"; }
	private static function dt($v) { return $v ? self::s($v) : 'NULL'; }
}
