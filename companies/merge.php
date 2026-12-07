<?php include "../config/core.php";
	dev_only('companies');
	if (!dev::can('company_merge')) { header('location: /companies/'); exit(); }
	require_once "../config/merge.php";
	$menu = 'companies';
	$id = (int)@$_GET['id'];
	$c = dev::row("select * from company where id = '$id'");
	if (!$c) { header('location: /companies/'); exit(); }
	$ready = cmerge::ready();
	$to = (int)@$_GET['to'];
	$list = array_filter(dev::companies(false), function ($x) use ($id) { return (int)$x['id'] !== $id; });
	if ($ready) foreach (dev::rows("select id from company where merged_into is not null") as $m) unset($list[$m['id']]);
	$ca = $to && isset($list[$to]) ? dev::row("select * from company where id = '$to'") : null;
	$p = $ca && $ready && empty($c['merged_into']) ? cmerge::preview($id, $to) : null;
	$sp = $ready && !empty($c['merged_into']) ? cmerge::split_preview($id) : null; // қайта бөлу
	$sa = $sp ? dev::row("select id, name from company where id = '" . (int)$sp['a'] . "'") : null;
	$page_title = t::w('Merge', 'Біріктіру') . ': ' . $c['name'];
	$page_back = ['/companies/item.php?id=' . $id, $c['name']];
	$page_sub = t::w('The company becomes a branch of another company', 'Компания басқа компанияның точкасы (филиалы) болады');
	$names = [
		'retail_orders' => ['Orders', 'Тапсырыстар'], 'retail_orders_products' => ['Order items', 'Тапсырыс тағамдары'], 'company_client' => ['Clients', 'Клиенттер'],
		'product' => ['Dishes', 'Тағамдар'], 'product_catalog' => ['Categories', 'Категориялар'], 'product_comp' => ['Semi-finished', 'Дайындамалар'],
		'product_raw' => ['Raw materials', 'Шикізат'], 'product_raw_stock' => ['Stock', 'Қойма қалдығы'], 'product_raw_move' => ['Stock moves', 'Қойма қозғалысы'],
		'waybill' => ['Waybills', 'Накладнойлар'], 'supplier' => ['Suppliers', 'Жеткізушілер'], 'company_staff' => ['Staff', 'Жұмысшылар'],
		'company_branch' => ['Branches', 'Точкалар'], 'company_kassa_day' => ['Kassa days', 'Касса күндері'], 'courier_day_report' => ['Courier reports', 'Курьер есептері'],
		'company_pnl' => ['P&L entries', 'ОПиУ жазбалары'], 'company_delivery_zone' => ['Delivery zones', 'Жеткізу аймақтары'],
	];
?>
<? include "../block/header.php"; ?>
	<div class="grid g12">
		<div>
			<div class="card">
				<div class="card_h"><h2><?=t::w('Which company to join', 'Қай компанияға қосылады')?></h2></div>
				<? if (!$ready): ?><div class="empty"><?=t::w('Add the merge SQL to the database first', 'Алдымен базаға біріктіру SQL-ын қосыңыз')?> (_sql/live_company_merge_20261205.sql)</div>
				<? elseif (!empty($c['merged_into'])): ?><div class="empty"><?=t::w('This company is already merged', 'Бұл компания бұрын біріктірілген')?> → <?=dev::h(@$sa['name'])?> (id <?=(int)$c['merged_into']?>)</div>
				<? else: ?>
				<form method="get">
					<input type="hidden" name="id" value="<?=$id?>">
					<label class="mb"><?=t::w('Main company (A)', 'Негізгі компания (A)')?><select name="to" onchange="this.form.submit()">
						<option value="">—</option>
						<? foreach ($list as $x): ?><option value="<?=$x['id']?>" <?=$x['id'] == $to ? 'selected' : ''?>><?=dev::h($x['name'] . ($x['city'] ? ' · ' . $x['city'] : '') . ' · id ' . $x['id'])?></option><? endforeach ?>
					</select></label>
				</form>
				<p class="note"><?=sprintf(t::w('«%s» becomes a branch of the chosen company: orders, clients, staff, stock and history move there. Each branch keeps its own menu and prices. Raw materials, suppliers and clients with the same name/phone are joined. The original company id is kept on every row.', '«%s» таңдалған компанияның точкасы болады: тапсырыс, клиент, жұмысшы, қойма, тарих соған көшеді. Әр точканың мәзірі мен бағасы өзінде қалады. Аты бірдей шикізат, жеткізуші және телефоны бірдей клиенттер біріктіріледі. Әр жолда бастапқы компания id-і сақталады.'), dev::h($c['name']))?></p>
				<? endif ?>
			</div>

			<? if ($sp): ?>
			<div class="card">
				<div class="card_h"><h2><?=t::w('Split again: what returns', 'Қайта бөлу: не қайтады')?></h2></div>
				<dl class="dl"><dt><?=t::w('Branches', 'Точкалар')?></dt><dd><?=dev::h(implode(', ', array_column($sp['branches'], 'name')) ?: '—')?></dd></dl>
				<div class="tbl_w"><table class="tbl"><tbody>
				<? foreach ($sp['counts'] as $t => $n): ?>
					<tr><td><?=isset($names[$t]) ? t::w($names[$t][0], $names[$t][1]) : dev::h($t)?></td><td class="num"><b><?=number_format($n, 0, '.', ' ')?></b></td></tr>
				<? endforeach ?>
				</tbody></table></div>
				<p class="note"><?=t::w('Everything of its branches returns, including orders, waybills and moves made after the merge. Joined raw materials, suppliers and clients are copied back where its rows use them (and the other way round). The company total of the kassa snapshot (branch 0) stays with the main company.', 'Точкаларындағының бәрі қайтады, біріктіруден кейінгі тапсырыс, накладной, қозғалыс та. Біріктірілген шикізат, жеткізуші, клиент оның жолдары қолданса көшірмесі жасалады (керісінше де). Касса суретінің компания жиыны (branch 0) негізгі компанияда қалады.')?></p>
				<? if (!$sp['branches']): ?><div class="empty"><?=t::w('No branches of this company were found', 'Бұл компанияның точкасы табылмады')?></div>
				<? elseif (!$sp['a_left']): ?><div class="empty"><?=t::w('The main company would have no branch left', 'Негізгі компанияда точка қалмайды')?></div>
				<? else: ?>
				<form data-post="get.php?split" data-danger data-ask="<?=dev::h(sprintf(t::w('Split «%s» from «%s»?', '«%s» компаниясын «%s» компаниясынан қайта бөлеміз бе?'), $c['name'], @$sa['name']))?>">
					<input type="hidden" name="id" value="<?=$id?>">
					<button class="btn btn_r" type="submit"><i class="fal fa-code-branch"></i><?=t::w('Split again', 'Қайта бөлу')?></button>
					<p class="note"><?=t::w('Runs in one transaction: on any error nothing changes. Make a database backup first.', 'Бір транзакцияда жүреді: қате болса ештеңе өзгермейді. Алдымен базаның көшірмесін алыңыз.')?></p>
				</form>
				<? endif ?>
			</div>
			<? endif ?>
			<? if ($p): ?>
			<div class="card">
				<div class="card_h"><h2><?=t::w('What moves', 'Не көшеді')?></h2></div>
				<div class="tbl_w"><table class="tbl">
					<tbody>
					<? foreach ($p['counts'] as $t => $n): if (!$n) continue; ?>
						<tr><td><?=isset($names[$t]) ? t::w($names[$t][0], $names[$t][1]) : dev::h($t)?></td><td class="num"><b><?=number_format($n, 0, '.', ' ')?></b></td></tr>
					<? endforeach ?>
					</tbody>
				</table></div>
			</div>
			<? endif ?>
		</div>

		<div>
			<? if ($p): ?>
			<div class="card">
				<div class="card_h"><h2><?=t::w('Branches', 'Точкалар')?></h2></div>
				<dl class="dl">
					<dt><?=dev::h($ca['name'])?></dt><dd><?=dev::h(implode(', ', array_column($p['branches_a'], 'name')) ?: '—')?></dd>
					<dt>+ <?=dev::h($c['name'])?></dt><dd><?=dev::h(implode(', ', array_column($p['branches_b'], 'name')) ?: $c['name'])?></dd>
				</dl>
				<? if (count($p['branches_a']) == 1): ?><p class="note"><?=sprintf(t::w('The current menu of «%s» is bound to its branch «%s», so the two menus do not mix.', '«%s» мәзірі өз точкасына («%s») бекітіледі, екі мәзір араласпайды.'), dev::h($ca['name']), dev::h($p['branches_a'][0]['name']))?></p><? endif ?>
			</div>
			<div class="card">
				<div class="card_h"><h2><?=t::w('Joined duplicates', 'Біріктірілетін қайталанулар')?></h2></div>
				<dl class="dl">
					<dt><?=t::w('Clients (same phone)', 'Клиенттер (телефоны бірдей)')?></dt><dd><?=(int)$p['dups']['company_client']?></dd>
					<dt><?=t::w('Raw materials', 'Шикізат')?></dt><dd><?=count($p['dups']['product_raw'])?><?=$p['dups']['product_raw'] ? '<br><small>' . dev::h(implode(', ', array_slice($p['dups']['product_raw'], 0, 40))) . (count($p['dups']['product_raw']) > 40 ? ' …' : '') . '</small>' : ''?></dd>
					<dt><?=t::w('Raw types', 'Шикізат түрлері')?></dt><dd><?=(int)$p['dups']['company_raw_type']?></dd>
					<dt><?=t::w('Suppliers', 'Жеткізушілер')?></dt><dd><?=count($p['dups']['supplier'])?><?=$p['dups']['supplier'] ? '<br><small>' . dev::h(implode(', ', $p['dups']['supplier'])) . '</small>' : ''?></dd>
					<dt><?=t::w('Staff in both', 'Екеуінде де жұмысшы')?></dt><dd><?=count($p['dups']['staff'])?><?=$p['dups']['staff'] ? '<br><small>' . dev::h(implode(', ', array_map(function ($u) { return $u['name'] . ' ' . $u['phone']; }, $p['dups']['staff']))) . '</small>' : ''?></dd>
				</dl>
			</div>
			<div class="card">
				<form data-post="get.php?merge" data-danger data-ask="<?=dev::h(sprintf(t::w('Merge «%s» into «%s»? This cannot be undone with a button.', '«%s» компаниясын «%s» компаниясына біріктіреміз бе? Батырмамен кері қайтпайды.'), $c['name'], $ca['name']))?>">
					<input type="hidden" name="id" value="<?=$id?>">
					<input type="hidden" name="to" value="<?=$to?>">
					<button class="btn btn_r" type="submit"><i class="fal fa-code-merge"></i><?=t::w('Merge', 'Біріктіру')?></button>
					<p class="note"><?=t::w('Runs in one transaction: on any error nothing changes. Make a database backup first.', 'Бір транзакцияда жүреді: қате болса ештеңе өзгермейді. Алдымен базаның көшірмесін алыңыз.')?></p>
				</form>
			</div>
			<? endif ?>
		</div>
	</div>
<? include "../block/footer.php"; ?>
