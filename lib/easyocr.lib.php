<?php
/* Copyright (C) 2025-2026 EasySoft Tech S.L.         <info@easysoft.es>
 *                         Alberto Luque Rivas        <aluquerivasdev@gmail.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file       lib/easyocr.lib.php
 * \ingroup    easyocr
 * \brief      Library file for EasyOcr module
 */

/**
 * Check user permission, compatible with Dolibarr v14 through v23+.
 * Uses $user->hasRight() when available (v16+), falls back to
 * $user->rights->module->perm for older versions.
 *
 * @param  User   $user    User object
 * @param  string $module  Module name (e.g. 'easyocr')
 * @param  string $perm    Permission name (e.g. 'read', 'write', 'delete')
 * @return bool             True if user has the permission
 */
function easyocrCheckRight($user, $module, $perm)
{
	if (method_exists($user, 'hasRight')) {
		return $user->hasRight($module, $perm);
	}
	return !empty($user->rights->{$module}->{$perm});
}

/**
 * Filter that lists suppliers only, ready to be passed to Form::select_company().
 * Works from v14 to v24+.
 *
 * From v16 on, Dolibarr parses that filter with the universal search syntax as soon as
 * it contains parentheses, and from v24 it parses it always. Raw SQL such as
 * "s.fournisseur = 1" is then rejected and the error text ends up inside the query, so
 * the dropdown shows a technical error. Where the parser does not exist (v14-v15) the
 * filter is used as plain SQL and the universal syntax is unknown, so we keep that form
 * there.
 *
 * @return string Filter to pass to Form::select_company()
 */
function easyocrSupplierFilter()
{
	if (function_exists('forgeSQLFromUniversalSearchCriteria')) {
		return '(s.fournisseur:=:1)';
	}
	return 's.fournisseur = 1';
}

/**
 * Is the supplier proposals module on?
 *
 * $conf->supplier_proposal->enabled is filled on some versions and not on others
 * (v16 fills it, v21 does not), so the answer comes from isModEnabled() where it
 * exists, which reads $conf->modules.
 *
 * @return bool True when a supplier proposal can be created
 */
function easyocrProposalModuleEnabled()
{
	global $conf;

	if (function_exists('isModEnabled')) {
		return isModEnabled('supplier_proposal');
	}
	return !empty($conf->supplier_proposal->enabled);
}

/**
 * Prepare admin pages header
 *
 * @return array Array of tabs
 */
function easyocr_admin_prepare_head()
{
	global $langs, $conf;

	$langs->load('easyocr@easyocr');

	$h = 0;
	$head = array();

	// Setup/Configuration tab
	$head[$h][0] = dol_buildpath('/easyocr/admin/setup.php', 1);
	$head[$h][1] = $langs->trans('EasyOcrSetup');
	$head[$h][2] = 'settings';
	$h++;

	// Service Plan tab
	$head[$h][0] = dol_buildpath('/easyocr/admin/plan.php', 1);
	$head[$h][1] = '<span class="fas fa-star" style="color: #f39c12;"></span> ' . $langs->trans('EasyOcrPlan');
	$head[$h][2] = 'plan';
	$h++;

	// License agreement tab
	$head[$h][0] = dol_buildpath('/easyocr/admin/copying.php', 1);
	$head[$h][1] = '<span class="fas fa-file-contract" style="color: #34495e;"></span> ' . $langs->trans('EasyOcrCopying');
	$head[$h][2] = 'copying';
	$h++;

	// Telemetry & Data Protection tab
	$head[$h][0] = dol_buildpath('/easyocr/admin/telemetry.php', 1);
	$head[$h][1] = '<span class="fas fa-shield-alt" style="color: #3498db;"></span> ' . $langs->trans('EasyOcrTelemetry');
	$head[$h][2] = 'telemetry';
	$h++;

	// About tab
	$head[$h][0] = dol_buildpath('/easyocr/admin/about.php', 1);
	$head[$h][1] = '<span class="fas fa-info-circle" style="color: #3498db;"></span> ' . $langs->trans('EasyOcrAbout');
	$head[$h][2] = 'about';
	$h++;

	// ChangeLog tab
	$head[$h][0] = dol_buildpath('/easyocr/admin/changelog.php', 1);
	$head[$h][1] = '<span class="fas fa-list-ul" style="color: #52c41a;"></span> ' . $langs->trans('EasyOcrChangeLog');
	$head[$h][2] = 'changelog';
	$h++;

	// Complete the array
	complete_head_from_modules($conf, $langs, null, $head, $h, 'easyocr_admin');

	complete_head_from_modules($conf, $langs, null, $head, $h, 'easyocr_admin', 'remove');

	return $head;
}


// ============================================================
// Helper functions (shared across AJAX & webhook)
// ============================================================

/**
 * Normalise a date string into ISO Y-m-d format.
 *
 * Uses a regex-based approach: first normalises all common separators
 * (/, -, .) to a single canonical separator, then applies strtotime()
 * with explicit day/month reordering for European formats.
 *
 * @param  string $input  Raw date string from OCR
 * @return string         Date in Y-m-d, falls back to today
 */
function easyocrParseDate($input)
{
	$raw = trim($input);
	if ($raw === '') {
		return date('Y-m-d');
	}

	// Normalise separators to dash
	$normalised = preg_replace('/[\\/\\.]/', '-', $raw);

	// Try ISO first (YYYY-MM-DD)
	if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $normalised, $m)) {
		return sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
	}

	// European day-first (DD-MM-YYYY or DD-MM-YY)
	if (preg_match('/^(\d{1,2})-(\d{1,2})-(\d{2,4})$/', $normalised, $m)) {
		$day   = (int) $m[1];
		$month = (int) $m[2];
		$year  = (int) $m[3];

		// Expand two-digit year
		if ($year < 100) {
			$year += ($year <= 50) ? 2000 : 1900;
		}

		// Validate: if day > 12, it can only be day-month
		// If ambiguous (both <= 12), assume European d-m-Y
		if ($day > 12 && $month <= 12) {
			return sprintf('%04d-%02d-%02d', $year, $month, $day);
		}
		if ($month > 12 && $day <= 12) {
			// Likely US m-d-Y
			return sprintf('%04d-%02d-%02d', $year, $day, $month);
		}
		// Default: European d-m-Y
		return sprintf('%04d-%02d-%02d', $year, $month, $day);
	}

	// Fallback: let PHP guess
	$ts = strtotime($raw);
	if ($ts !== false) {
		return date('Y-m-d', $ts);
	}

	return date('Y-m-d');
}

/**
 * Convert a localised number string to a PHP float.
 *
 * Strategy: strip non-numeric characters except separators, then use a
 * single regex to detect the decimal part as the trailing separator group
 * (1-2 digits after the last separator).
 *
 * @param  string $value  OCR-extracted number (e.g. "1.234,56", "$1,234.56")
 * @return float
 */
function easyocrParseNumber($value)
{
	// Native numbers arrive already normalized (the AI service returns JSON
	// numbers). Running them through the string heuristics below would read
	// 3.434 as a thousands separator and turn 3,434 € into 3434 €.
	if (is_int($value) || is_float($value)) {
		return (float) $value;
	}
	if (is_bool($value) || $value === null) {
		return 0.0;
	}

	$raw = trim($value);
	if ($raw === '') {
		return 0.0;
	}

	// Preserve sign
	$sign = 1;
	if (preg_match('/^-/', $raw)) {
		$sign = -1;
	}

	// Remove everything that isn't a digit, comma, or dot
	$stripped = preg_replace('/[^\d.,]/', '', $raw);
	if ($stripped === '') {
		return 0.0;
	}

	// If only digits remain after stripping separators, simple conversion
	$onlyDigits = str_replace(['.', ','], '', $stripped);
	if ($stripped === $onlyDigits) {
		return $sign * floatval($stripped);
	}

	// Find the last separator character
	$lastSepPos = max(
		($p1 = strrpos($stripped, '.')) !== false ? $p1 : -1,
		($p2 = strrpos($stripped, ',')) !== false ? $p2 : -1
	);

	if ($lastSepPos === -1) {
		return $sign * floatval($onlyDigits);
	}

	$afterLast = substr($stripped, $lastSepPos + 1);

	// If the group after the last separator has 1 or 2 digits → decimal part
	// If it has 3 digits → thousands separator (e.g. 1.000 or 1,000)
	if (strlen($afterLast) <= 2) {
		// Last separator is the decimal mark
		$intPart = str_replace(['.', ','], '', substr($stripped, 0, $lastSepPos));
		return $sign * floatval($intPart . '.' . $afterLast);
	}

	// 3+ digits after last separator → treat all separators as grouping
	return $sign * floatval($onlyDigits);
}

/**
 * Compute the applicable tax rate given the base and the tax amount.
 *
 * @param  float|string $base  Net amount (HT / excl. tax)
 * @param  float|string $tax   Tax amount (TVA / IVA)
 * @return float               Rate percentage rounded to 2 decimals (e.g. 21.00)
 */
function easyocrCalcTaxRate($base, $tax)
{
	$b = abs(floatval($base));
	$t = abs(floatval($tax));
	if ($b < 0.01) {
		return 0.0;
	}
	return round($t / $b * 100, 2);
}

/**
 * Resolve the discount percentage of an OCR line.
 *
 * The AI returns discounts in several shapes depending on the document layout,
 * and sometimes not at all (the discount is then only visible as a gap between
 * qty * unit_price and net_amount). This resolves them in order of reliability:
 *
 *   1. discount_percent      — explicit percentage from the document
 *   2. discount_amount       — absolute amount, converted against the gross line
 *   3. implicit gap          — qty * unit_price vs net_amount (tolerance 0.02)
 *
 * Values outside 0-90% are discarded: they almost always mean the OCR misread
 * unit_price, quantity or net_amount, and a bogus discount corrupts the line.
 *
 * Lines whose gross amount is <= 0 (separate "discount" lines carrying negative
 * amounts) never get an inferred discount — their negative total IS the discount.
 *
 * @param  array      $item       OCR line item
 * @param  float      $qty        Parsed quantity
 * @param  float      $unitPrice  Parsed unit price as printed on the document (gross, pre-discount)
 * @return float                  Discount percentage (0 when none applies)
 */
function easyocrResolveLineDiscount($item, $qty, $unitPrice)
{
	// 1) Explicit percentage — trust it as-is
	if (isset($item['discount_percent']) && $item['discount_percent'] !== null && $item['discount_percent'] !== '') {
		$pct = easyocrParseNumber($item['discount_percent']);
		if ($pct > 0 && $pct <= 90) {
			return round($pct, 4);
		}
		// An explicit 0 means "no discount": stop here, do not try to infer one.
		if ($pct == 0) {
			return 0.0;
		}
	}

	$gross = floatval($qty) * floatval($unitPrice);
	if ($gross <= 0) {
		return 0.0;
	}

	// 2) Absolute discount amount → percentage over the gross line
	if (isset($item['discount_amount']) && $item['discount_amount'] !== null && $item['discount_amount'] !== '') {
		$amount = abs(easyocrParseNumber($item['discount_amount']));
		if ($amount > 0) {
			$pct = $amount / $gross * 100;
			if ($pct > 0 && $pct <= 90) {
				return round($pct, 4);
			}
			return 0.0;
		}
	}

	// 3) Implicit discount — the net line total is lower than qty * unit_price
	$net = null;
	if (isset($item['net_amount']) && $item['net_amount'] !== null && $item['net_amount'] !== '') {
		$net = easyocrParseNumber($item['net_amount']);
	}
	if ($net === null) {
		return 0.0;
	}
	// The AI reports unit prices rounded to 2 decimals, so a line billed at
	// 0.347 €/unit arrives as 0.35. Multiplied by the quantity that alone opens
	// a gap of up to qty * 0.005 — on 1000 units, 5 €. Attributing it to a
	// discount would invent one that is not on the document.
	$roundingSlack = abs($qty) * 0.005 + 0.01;

	// Three guards, because rounding noise scales with the size of the line:
	//   - absolute (0.02)      small lines printed to 2 decimals
	//   - unit-price rounding  large quantities with 3+ decimal unit prices
	//   - relative (0.5%)      a real commercial discount is always well above
	if ($net > 0 && $net < $gross && abs($gross - $net) > 0.02 && abs($gross - $net) > $roundingSlack) {
		$pct = (1 - $net / $gross) * 100;
		if ($pct >= 0.5 && $pct <= 90) {
			return round($pct, 4);
		}
	}

	return 0.0;
}

/**
 * Resolve the gross unit price to hand to Dolibarr's addline().
 *
 * addline() expects a PRE-discount unit price and applies remise_percent
 * itself, so any amount derived from a net figure has to be un-discounted
 * first — otherwise the discount is applied twice.
 *
 * Order: printed unit price (reconciled against net_amount) -> derive from
 * net_amount -> derive from total minus its taxes.
 *
 * @param  array $item      OCR line item
 * @param  float $qty       Parsed quantity
 * @param  float $discount  Discount percentage already resolved for this line
 * @param  float $unitPrice Unit price as printed (0 when absent)
 * @return float            Gross unit price to hand to addline()
 */
function easyocrResolveLineUnitPrice($item, $qty, $discount, $unitPrice)
{
	$unitPrice = (float) $unitPrice;
	$divisor = ($qty > 0) ? $qty : 1;
	// A 100% discount would divide by zero; nothing sensible to reconstruct
	$undiscount = ($discount > 0 && $discount < 100) ? (1 - $discount / 100) : 1;

	$net = null;
	if (isset($item['net_amount']) && $item['net_amount'] !== null && $item['net_amount'] !== '') {
		$net = easyocrParseNumber($item['net_amount']);
	}

	if ($unitPrice != 0) {
		// The AI rounds unit prices to 2 decimals. On large quantities the
		// printed price no longer reproduces the line total the document
		// states (1500 x 3.434 arrives as 1500 x 3.43 = 5145, not 5150.50),
		// which would create an invoice whose lines do not add up to its own
		// total. The net amount is the figure the document's totals agree
		// with, so it wins and the unit price is derived back from it.
		if ($net !== null && $net != 0) {
			$reproduced = $divisor * $unitPrice * $undiscount;
			if (abs($reproduced - $net) > 0.01) {
				return $net / $divisor / $undiscount;
			}
		}

		return $unitPrice;
	}

	// 1) From the net line amount (already discounted on the document)
	if ($net !== null && $net != 0) {
		return $net / $divisor / $undiscount;
	}

	// 2) From the line total, stripping its taxes — also a net figure, so it
	//    needs the same un-discounting as branch 1.
	if (isset($item['total']) && $item['total'] !== null && $item['total'] !== '') {
		$lineTotal = easyocrParseNumber($item['total']);
		if ($lineTotal != 0) {
			$lineTaxAmt = 0;
			if (!empty($item['taxes']) && is_array($item['taxes'])) {
				foreach ($item['taxes'] as $tax) {
					if (is_array($tax) && isset($tax['tax_amount'])) {
						$lineTaxAmt += easyocrParseNumber($tax['tax_amount']);
					}
				}
			} elseif (isset($item['tax_amount']) && $item['tax_amount'] !== '') {
				$lineTaxAmt = easyocrParseNumber($item['tax_amount']);
			}
			return ($lineTotal - $lineTaxAmt) / $divisor / $undiscount;
		}
	}

	return 0.0;
}

/**
 * Add a line to the document being created from OCR data.
 *
 * The document classes do not agree on the order of the arguments:
 * FactureFournisseur::addline() takes the VAT rates before the quantity and
 * SupplierProposal::addline() takes the quantity before the VAT rates, so the same
 * values cannot go through one positional call. Everything else (unit price already
 * resolved, discount, product link, local taxes) is shared.
 *
 * @param  CommonObject $doc        Document being created
 * @param  bool         $isProposal True when the document is a supplier proposal
 * @param  array        $line       desc, pu, qty, txtva, tx1, tx2, fk_product, remise, type, ref
 * @return int                      Line id (>0) or negative on error
 */
function easyocrAddDocumentLine($doc, $isProposal, array $line)
{
	$l = array_merge(array(
		'desc' => '', 'pu' => 0, 'qty' => 1, 'txtva' => 0, 'tx1' => 0, 'tx2' => 0,
		'fk_product' => 0, 'remise' => 0, 'type' => 0, 'ref' => '',
	), $line);

	if ($isProposal) {
		return $doc->addline(
			$l['desc'],        // description
			$l['pu'],          // pu_ht
			$l['qty'],         // qty
			$l['txtva'],       // txtva
			$l['tx1'],         // txlocaltax1 (RE)
			$l['tx2'],         // txlocaltax2 (IRPF)
			$l['fk_product'],  // fk_product
			$l['remise'],      // remise_percent
			'HT',              // price_base_type
			0,                 // pu_ttc
			0,                 // info_bits
			$l['type'],        // type (0=product, 1=service)
			-1,                // rang
			0,                 // special_code
			0,                 // fk_parent_line
			0,                 // fk_fournprice
			0,                 // pa_ht
			'',                // label
			array(),           // array_options
			$l['ref']          // ref_supplier -> llx_supplier_proposaldet.ref
		);
	}

	return $doc->addline(
		$l['desc'],        // description
		$l['pu'],          // pu (unit price HT)
		$l['txtva'],       // txtva
		$l['tx1'],         // txlocaltax1 (RE)
		$l['tx2'],         // txlocaltax2 (IRPF)
		$l['qty'],         // qty
		$l['fk_product'],  // fk_product
		$l['remise'],      // remise_percent
		'',                // date_start
		'',                // date_end
		0,                 // ventil
		'',                // info_bits
		'HT',              // price_base_type
		$l['type'],        // type (0=product, 1=service)
		-1,                // rang
		false,             // notrigger
		array(),           // array_options (is_array()-guarded en core v14-v23 -> seguro)
		null,              // fk_unit
		0,                 // origin_id
		// pu_devise: left to the core, which derives it from the unrounded pu and the
		// invoice rate and so gets back the printed price (tested with 2 unit decimals)
		0,                 // pu_devise
		$l['ref']          // ref_supplier -> llx_facture_fourn_det.ref
	);
}

/**
 * ISO 4217 code of the currency a document is in, from what the OCR read.
 *
 * Only unambiguous symbols are translated: "$" alone is also the peso, the Canadian
 * and the Australian dollar, so it gives '' (unknown) instead of a guess.
 *
 * @param  string $raw Currency as read ("USD", "usd", "€", "EUR (€)")
 * @return string      Three-letter code, '' when it cannot be told
 */
function easyocrNormalizeCurrencyCode($raw)
{
	$v = trim((string) $raw);
	if ($v === '') {
		return '';
	}
	$symbols = array('€' => 'EUR', '£' => 'GBP', 'US$' => 'USD', 'U$S' => 'USD');
	if (isset($symbols[$v])) {
		return $symbols[$v];
	}
	if (preg_match('/^([A-Za-z]{3})(?![A-Za-z])/', $v, $m)) {
		return strtoupper($m[1]);
	}

	return '';
}

/**
 * Fixed exchange rates set in the module setup, one currency per line or per ";".
 *
 * Each rate says how much of OUR currency one unit of the foreign one is worth:
 * "USD=0,87" means 1 USD = 0.87 EUR, which is how people write it. A rate has no
 * thousands, so the comma is always the decimal mark (easyocrParseNumber() would read
 * "0,870" as 870).
 *
 * @param  string $raw Setting value
 * @return array<string, float> Code => rate, only valid positive entries
 */
function easyocrFxParseFixedRates($raw)
{
	$out = array();
	foreach (preg_split('/[\r\n;]+/', (string) $raw) as $entry) {
		if (!preg_match('/^\s*([A-Za-z]{3})\s*[=:]\s*([0-9]+(?:[.,][0-9]+)?)\s*$/', $entry, $m)) {
			continue;
		}
		$rate = (float) str_replace(',', '.', $m[2]);
		if ($rate > 0) {
			$out[strtoupper($m[1])] = $rate;
		}
	}

	return $out;
}

/**
 * Rate of a given day from the CSV the ECB data API returns.
 *
 * The ECB publishes no rate on weekends and TARGET holidays: the rate of a day is the
 * last one published on or before it.
 *
 * @param  string $csv  Body of data-api.ecb.europa.eu/service/data/EXR/...&format=csvdata
 * @param  string $date Day wanted (Y-m-d)
 * @return array{rate: float, date: string}|null Units of the currency per euro and the day it was published
 */
function easyocrFxParseEcbCsv($csv, $date)
{
	$lines = preg_split('/\r\n|\r|\n/', trim((string) $csv));
	if (count($lines) < 2) {
		return null;
	}
	// Empty escape: the default one is deprecated on PHP 8.4, and '' works from 7.4
	$head = str_getcsv(array_shift($lines), ',', '"', '');
	$iDate = array_search('TIME_PERIOD', $head, true);
	$iVal = array_search('OBS_VALUE', $head, true);
	if ($iDate === false || $iVal === false) {
		return null;
	}
	$best = null;
	foreach ($lines as $line) {
		$row = str_getcsv($line, ',', '"', '');
		if (!isset($row[$iDate], $row[$iVal])) {
			continue;
		}
		$day = (string) $row[$iDate];
		$value = (float) $row[$iVal];
		if ($value <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) || $day > $date) {
			continue;
		}
		if ($best === null || $day > $best['date']) {
			$best = array('rate' => $value, 'date' => $day);
		}
	}

	return $best;
}

/**
 * ECB reference rate of a currency against the euro on a given day.
 *
 * Asks the ECB data API (public, no key) for the two weeks up to that day and keeps the
 * last rate published. Only the currency and the date leave the server. The answer is
 * kept for the rest of the request in $GLOBALS['easyocr_fx_cache'], so a document asks
 * once, and the tests can seed it to run without network.
 *
 * @param  string $code ISO code
 * @param  string $date Day (Y-m-d)
 * @return array{rate?: float, date?: string, error?: string} error 'network' (try again later) or 'unknown' (no rate for it)
 */
function easyocrFxEcbRate($code, $date)
{
	$code = strtoupper((string) $code);
	if ($code === 'EUR') {
		return array('rate' => 1.0, 'date' => $date);
	}
	$key = $code . '|' . $date;
	if (isset($GLOBALS['easyocr_fx_cache'][$key])) {
		return $GLOBALS['easyocr_fx_cache'][$key];
	}
	if (!preg_match('/^[A-Z]{3}$/', $code) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
		return array('error' => 'unknown');
	}

	require_once DOL_DOCUMENT_ROOT . '/core/lib/geturl.lib.php';
	$from = date('Y-m-d', strtotime($date . ' -14 days'));
	$url = 'https://data-api.ecb.europa.eu/service/data/EXR/D.' . $code . '.EUR.SP00.A?startPeriod=' . $from . '&endPeriod=' . $date . '&format=csvdata';
	$res = getURLContent($url, 'GET', '', 1, array('Accept: text/csv'));
	$http = isset($res['http_code']) ? (int) $res['http_code'] : 0;
	if ($http === 404) {
		// The ECB answers 404 when it has no data for that currency in those days
		$out = array('error' => 'unknown');
	} elseif ($http !== 200 || empty($res['content'])) {
		dol_syslog('EasyOCR-FX: ECB rate for ' . $code . ' on ' . $date . ' not available (HTTP ' . $http . (!empty($res['curl_error_msg']) ? ', ' . $res['curl_error_msg'] : '') . ')', LOG_WARNING);
		// Not cached: the next attempt may get through
		return array('error' => 'network');
	} else {
		$parsed = easyocrFxParseEcbCsv($res['content'], $date);
		$out = $parsed !== null ? $parsed : array('error' => 'unknown');
	}
	$GLOBALS['easyocr_fx_cache'][$key] = $out;

	return $out;
}

/**
 * Is the currency conversion on? On unless the setup stored '0'.
 *
 * Not getDolGlobalString(..., '1'): on Dolibarr 14 it has no default and reads '0' as
 * empty (empty(), changed to isset() from 16 on).
 *
 * @return bool
 */
function easyocrFxEnabled()
{
	global $conf;

	return !isset($conf->global->EASYOCR_FX_ENABLED) || (string) $conf->global->EASYOCR_FX_ENABLED !== '0';
}

/**
 * Exchange rate to book a document printed in another currency.
 *
 * The conversion is done here, not by the AI: a rate written in the instructions goes
 * stale and the model rounds line by line. Source, in this order: the fixed rate set
 * for that currency in the setup (EASYOCR_FX_FIXED_RATES), then the ECB reference rate
 * of the document date (VAT law, art. 79.Once: the rate in force on the date of the
 * operation, not on the day it is processed).
 *
 * @param  string      $docCurrency  Currency as read from the document
 * @param  string      $date         Document date (Y-m-d)
 * @param  string|null $mainCurrency Currency of this Dolibarr (default $conf->currency)
 * @return array convert (bool), code, main, raw, and when converting: tx (units of the
 *               document currency per unit of ours, Dolibarr's multicurrency_tx), factor
 *               (1 / tx), source ('fixed'|'ecb'), rate_date; or error ('network'|'unknown').
 *               'disabled' => true when the setup turns the conversion off.
 */
function easyocrFxResolve($docCurrency, $date, $mainCurrency = null)
{
	global $conf;

	$main = !empty($mainCurrency) ? strtoupper($mainCurrency) : (!empty($conf->currency) ? $conf->currency : 'EUR');
	$code = easyocrNormalizeCurrencyCode($docCurrency);
	$out = array('convert' => false, 'code' => $code, 'main' => $main, 'raw' => trim((string) $docCurrency));
	if ($code === '' || $code === $main) {
		return $out;
	}
	if (!easyocrFxEnabled()) {
		$out['disabled'] = true;
		return $out;
	}
	$out['convert'] = true;

	$fixed = easyocrFxParseFixedRates(getDolGlobalString('EASYOCR_FX_FIXED_RATES'));
	if (isset($fixed[$code])) {
		$tx = round(1 / $fixed[$code], 8);
		return $out + array('tx' => $tx, 'factor' => 1 / $tx, 'source' => 'fixed', 'rate_date' => '');
	}

	// A future date (misread, or a timezone ahead) asks for the last rate published
	$day = min((string) $date, date('Y-m-d'));
	$foreign = easyocrFxEcbRate($code, $day);
	$ours = easyocrFxEcbRate($main, $day);
	$errors = array(isset($foreign['error']) ? $foreign['error'] : '', isset($ours['error']) ? $ours['error'] : '');
	if ($errors[0] !== '' || $errors[1] !== '') {
		// 'network' wins: it may work on the next attempt, 'unknown' never will
		$out['error'] = in_array('network', $errors, true) ? 'network' : 'unknown';
		return $out;
	}
	// Both quoted against the euro: units of the document currency per unit of ours
	$tx = round($foreign['rate'] / $ours['rate'], 8);

	return $out + array('tx' => $tx, 'factor' => 1 / $tx, 'source' => 'ecb', 'rate_date' => ($code === 'EUR' ? $ours['date'] : $foreign['date']));
}

/**
 * Line for the private note telling what was converted and at which rate.
 *
 * @param  array  $fx     Result of easyocrFxResolve() with convert = true
 * @param  array  $totals Totals as printed: total_ht, total_tva, total_ttc
 * @param  object $langs  Translations
 * @return string
 */
function easyocrFxNote(array $fx, array $totals, $langs)
{
	$fmt = function ($v) {
		return function_exists('price') ? price((float) $v, 0, '', 1, -1, 2) : number_format((float) $v, 2, ',', '.');
	};
	$rate = rtrim(rtrim(number_format($fx['factor'], 6, ',', ''), '0'), ',');
	if ($fx['source'] === 'ecb') {
		// dol_mktime, not dol_stringtotime: date.lib.php is not loaded in the webhook or the ajax
		$p = explode('-', $fx['rate_date']);
		$day = (function_exists('dol_print_date') && count($p) === 3) ? dol_print_date(dol_mktime(12, 0, 0, (int) $p[1], (int) $p[2], (int) $p[0]), 'day') : $fx['rate_date'];
		$source = is_object($langs) ? $langs->transnoentities('EasyOcrFxSourceEcb', $day) : 'ECB, ' . $day;
	} else {
		$source = is_object($langs) ? $langs->transnoentities('EasyOcrFxSourceFixed') : 'fixed rate of the setup';
	}
	if (!is_object($langs)) {
		return 'Document in ' . $fx['code'] . ': base ' . $fmt($totals['total_ht']) . ', tax ' . $fmt($totals['total_tva']) . ', total ' . $fmt($totals['total_ttc']) . ' ' . $fx['code'] . '. Rate: 1 ' . $fx['code'] . ' = ' . $rate . ' ' . $fx['main'] . ' (' . $source . ').';
	}

	// Two sentences: transnoentities() takes five parameters at most
	return $langs->transnoentities('EasyOcrFxNoteAmounts', $fx['code'], $fmt($totals['total_ht']), $fmt($totals['total_tva']), $fmt($totals['total_ttc']))
		. ' ' . $langs->transnoentities('EasyOcrFxNoteRate', $fx['code'], $rate, $fx['main'], $source);
}

/**
 * Text of the setup row "Where the invoice ends up". Pure.
 *
 * Every document in another currency is converted at the same rate; multicurrency only
 * decides whether the invoice is kept in that currency (declared ones) or in ours. The
 * old wording ("the others are converted") read as if the declared ones were not.
 *
 * @param  bool     $multicurrencyOn Dolibarr's multicurrency module is enabled
 * @param  string[] $declared        Foreign currencies declared in multicurrency (ours left out)
 * @param  string   $main            Our currency
 * @param  object   $langs           Translations
 * @return string
 */
function easyocrFxStorageText($multicurrencyOn, array $declared, $main, $langs)
{
	if (!$multicurrencyOn) {
		return $langs->trans('EasyOcrFxMulticurrencyOff', $main);
	}
	if (empty($declared)) {
		return $langs->trans('EasyOcrFxMulticurrencyOnNone', $main);
	}

	return $langs->trans('EasyOcrFxMulticurrencyOn', implode(', ', $declared), $main, $main);
}

/**
 * Currencies the viewer offers for a document read with a template: ours first, then
 * the ones declared in multicurrency (when it is on) and the ones with a fixed rate.
 *
 * @return string[]
 */
function easyocrFxCurrencyChoices()
{
	global $conf;

	$codes = array((string) $conf->currency => true);
	foreach (easyocrFxDeclaredCurrencies() as $code) {
		$codes[$code] = true;
	}
	foreach (array_keys(easyocrFxParseFixedRates(getDolGlobalString('EASYOCR_FX_FIXED_RATES'))) as $code) {
		$codes[$code] = true;
	}

	return array_keys($codes);
}

/**
 * Currencies declared in the multicurrency module of this entity (none when it is off).
 * An invoice can only be kept in a currency declared there.
 *
 * @return string[]
 */
function easyocrFxDeclaredCurrencies()
{
	global $db, $conf;

	$multicurrencyOn = function_exists('isModEnabled') ? isModEnabled('multicurrency') : !empty($conf->multicurrency->enabled);
	if (!$multicurrencyOn) {
		return array();
	}
	$out = array();
	$res = $db->query("SELECT code FROM " . MAIN_DB_PREFIX . "multicurrency WHERE entity = " . ((int) $conf->entity) . " ORDER BY code");
	if ($res) {
		while ($o = $db->fetch_object($res)) {
			$out[] = strtoupper((string) $o->code);
		}
		$db->free($res);
	}

	return $out;
}

/**
 * Is the template detection of the viewer on? On unless the setup stored '0'.
 *
 * @return bool
 */
function easyocrTemplateAutodetectEnabled()
{
	global $conf;

	return !isset($conf->global->EASYOCR_TEMPLATE_AUTODETECT) || (string) $conf->global->EASYOCR_TEMPLATE_AUTODETECT !== '0';
}

/**
 * Which supplier with a template a PDF belongs to, from the text printed in it.
 *
 * Free and instant: it reads the text layer the viewer already has, no AI involved.
 * A tax id found in the text beats a name; a name is only looked for when no tax id
 * matched. The caller passes the tax ids already filtered (no own company id, no name
 * typed in the tax id field) and our own company name, which is printed on every
 * invoice we receive ("BILL TO") and must never pick a template.
 *
 * @param  string $text      Text of the document (first page is enough)
 * @param  array  $suppliers List of array(fk_soc, names => string[], tax_ids => string[])
 * @param  string $ownName   Our company name
 * @return array{via: string, fk_socs: int[]} via 'tax_id', 'name' or '' when nothing matched
 */
function easyocrDetectSupplierInText($text, array $suppliers, $ownName = '')
{
	$text = (string) $text;
	$upper = function_exists('mb_strtoupper') ? mb_strtoupper($text, 'UTF-8') : strtoupper($text);
	$compact = preg_replace('/[^A-Z0-9]/', '', $upper);
	// Web addresses and emails are not names: "someone.github.io" printed by another
	// issuer must not pick the GitHub template (and send its instructions to the AI)
	$noLinks = preg_replace('~(?:https?://|www\.)\S+|\S+@\S+~i', ' ', $text);
	$spaced = ' ' . easyocrSupplierNameKey($noLinks) . ' ';

	$byTax = array();
	foreach ($suppliers as $s) {
		foreach ((array) $s['tax_ids'] as $taxId) {
			foreach (easyocrTaxIdVariants($taxId) as $variant) {
				// Letters and digits, 8+ characters: a bare number could be any other number
				// glued to its neighbours once the spaces are gone
				if (strlen($variant) >= 8 && preg_match('/[A-Z]/', $variant) && preg_match('/[0-9]/', $variant)
					&& strpos($compact, $variant) !== false) {
					$byTax[(int) $s['fk_soc']] = true;
					break 2;
				}
			}
		}
	}
	if (!empty($byTax)) {
		return array('via' => 'tax_id', 'fk_socs' => array_keys($byTax));
	}

	$ownPhrases = array();
	foreach (array(easyocrSupplierNameKey($ownName), easyocrSupplierNameCore($ownName)) as $own) {
		if ($own !== '') {
			$ownPhrases[$own] = true;
		}
	}
	$byName = array();
	foreach ($suppliers as $s) {
		foreach ((array) $s['names'] as $name) {
			$key = easyocrSupplierNameKey($name);
			$core = easyocrSupplierNameCore($name);
			// The core with its spaces back ("GITHUB INC" -> "GITHUB"): the leading words
			// of the name that make up the core once joined
			$coreSpaced = '';
			$acc = '';
			foreach (explode(' ', $key) as $i => $token) {
				$acc .= $token;
				if ($acc === $core) {
					$coreSpaced = implode(' ', array_slice(explode(' ', $key), 0, $i + 1));
					break;
				}
			}
			foreach (array_unique(array($key, $coreSpaced)) as $phrase) {
				// Under four letters a name is a word that may be anywhere ("HP", "ABC")
				if (strlen(str_replace(' ', '', $phrase)) < 4 || isset($ownPhrases[$phrase]) || isset($ownPhrases[str_replace(' ', '', $phrase)])) {
					continue;
				}
				if (strpos($spaced, ' ' . $phrase . ' ') !== false) {
					$byName[(int) $s['fk_soc']] = true;
					break 2;
				}
			}
		}
	}

	return array('via' => empty($byName) ? '' : 'name', 'fk_socs' => array_keys($byName));
}

/**
 * Template of the entity that fits a PDF, by its text (see easyocrDetectSupplierInText()).
 *
 * Only suppliers that have a template are looked at: picking a supplier without one
 * would do nothing for the user, and a short list keeps the name matching safe. When
 * a supplier has several templates the most recent one is used.
 *
 * @param  string $text Text of the document
 * @return array match ('single'|'multiple'|'none'), via, template_id, template_name,
 *               fk_soc, supplier_name, candidates (supplier names when 'multiple')
 */
function easyocrDetectTemplateForText($text)
{
	global $db, $conf, $mysoc;

	$out = array('match' => 'none', 'via' => '', 'template_id' => 0, 'template_name' => '', 'fk_soc' => 0, 'supplier_name' => '', 'candidates' => array());
	$text = function_exists('mb_substr') ? mb_substr((string) $text, 0, 20000, 'UTF-8') : substr((string) $text, 0, 20000);
	if (trim($text) === '') {
		return $out;
	}

	// idprof1 is the PHP name: the column is siren
	$sql = "SELECT t.rowid, t.name, t.fk_soc, s.nom, s.name_alias, s.siren as idprof1, s.tva_intra";
	$sql .= " FROM " . MAIN_DB_PREFIX . "easyocr_template as t";
	$sql .= " INNER JOIN " . MAIN_DB_PREFIX . "societe as s ON s.rowid = t.fk_soc";
	$sql .= " WHERE t.entity = " . ((int) $conf->entity);
	$sql .= " AND s.entity IN (" . getEntity('societe') . ")";
	$sql .= " ORDER BY t.rowid DESC";
	$res = $db->query($sql);
	if (!$res) {
		dol_syslog('EasyOCR: template detection query failed — ' . $db->lasterror(), LOG_WARNING);
		return $out;
	}
	$suppliers = array();
	$templates = array();
	while ($o = $db->fetch_object($res)) {
		$socid = (int) $o->fk_soc;
		$templates[$socid][] = array('id' => (int) $o->rowid, 'name' => (string) $o->name);
		if (isset($suppliers[$socid])) {
			continue;
		}
		$taxIds = array();
		foreach (array($o->idprof1, $o->tva_intra) as $t) {
			if (trim((string) $t) !== '' && !easyocrTaxIdIsAName($t, $o->nom) && !easyocrIsOwnCompanyTaxId($t)) {
				$taxIds[] = (string) $t;
			}
		}
		$suppliers[$socid] = array(
			'fk_soc'  => $socid,
			'name'    => (string) $o->nom,
			'names'   => array_filter(array((string) $o->nom, (string) $o->name_alias)),
			'tax_ids' => $taxIds,
		);
	}
	$db->free($res);
	if (empty($suppliers)) {
		return $out;
	}

	$ownName = (is_object($mysoc) && !empty($mysoc->name)) ? $mysoc->name : getDolGlobalString('MAIN_INFO_SOCIETE_NOM');
	$found = easyocrDetectSupplierInText($text, array_values($suppliers), $ownName);
	$out['via'] = $found['via'];
	if (count($found['fk_socs']) === 1) {
		$socid = $found['fk_socs'][0];
		$out['match'] = 'single';
		$out['fk_soc'] = $socid;
		$out['supplier_name'] = $suppliers[$socid]['name'];
		$out['template_id'] = $templates[$socid][0]['id'];
		$out['template_name'] = $templates[$socid][0]['name'];
	} elseif (count($found['fk_socs']) > 1) {
		$out['match'] = 'multiple';
		foreach ($found['fk_socs'] as $socid) {
			$out['candidates'][] = $suppliers[$socid]['name'];
		}
	}

	return $out;
}

/**
 * Normalize a tax id (CIF/NIF/VAT) for comparison: uppercase, no separators.
 *
 * @param  string $taxId Raw tax id
 * @return string        Normalized tax id ('' when empty)
 */
function easyocrNormalizeTaxId($taxId)
{
	return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $taxId));
}

/**
 * Country prefixes a VAT number can carry (VIES list plus the usual non-EU ones).
 *
 * @return string[]
 */
function easyocrVatCountryPrefixes()
{
	return array('AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'EL', 'ES', 'FI', 'FR', 'HR', 'HU', 'IE', 'IT',
		'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK', 'XI', 'GB', 'CH', 'NO');
}

/**
 * Split a tax id into its country prefix and the bare number.
 *
 * "ES B-33788506" and "B33788506" are the same company: suppliers print either form
 * and Dolibarr stores whatever was typed. The prefix is only taken as such when it is
 * a known VAT prefix and the rest carries a digit, so a bare id that happens to start
 * with two letters is left alone.
 *
 * @param  string $taxId Raw tax id
 * @return array{normalized: string, country: string, bare: string}
 */
function easyocrSplitTaxId($taxId)
{
	$norm = easyocrNormalizeTaxId($taxId);
	// A label stuck to the number ("CIF: B12345678"). No Spanish id starts with these
	// letter pairs, so a real number is never cut.
	// Labels come chained too ("NIF/CIF:", "CIF/NIF", "Tax ID", "VAT Reg. No."): all of them go.
	if (preg_match('/^((?:NIFIVA|NIF|CIF|NIE|DNI|VATREGNO|VATREG|VATNO|VATID|VAT|IVA|TVA|USTIDNR|USTID|TAXID|TAXNO|TIN|EIN)+)([A-Z0-9]{5,})$/', $norm, $lm) && preg_match('/[0-9]/', $lm[2])) {
		$norm = $lm[2];
	}
	$out = array('normalized' => $norm, 'country' => '', 'bare' => $norm);

	if (strlen($norm) > 4 && preg_match('/^([A-Z]{2})([A-Z0-9]+)$/', $norm, $m)
		&& (in_array($m[1], easyocrVatCountryPrefixes(), true) || $m[1] === 'GR')
		&& preg_match('/[0-9]/', $m[2])) {
		// Greek VAT numbers carry EL, but "GR" is what many people write
		$out['country'] = ($m[1] === 'GR') ? 'EL' : $m[1];
		$out['bare'] = $m[2];
	}

	return $out;
}

/**
 * Shape of a bare Spanish tax id, without checking its control character.
 *
 * @param  string $bare Normalized tax id without the ES prefix
 * @return string       'dni', 'nie', 'klm', 'cif' or '' when it is not Spanish-shaped
 */
function easyocrSpanishTaxIdType($bare)
{
	$bare = (string) $bare;
	if (preg_match('/^[0-9]{8}[A-Z]$/', $bare)) {
		return 'dni';
	}
	if (preg_match('/^[XYZ][0-9]{7}[A-Z]$/', $bare)) {
		return 'nie';
	}
	if (preg_match('/^[KLM][0-9]{7}[A-Z]$/', $bare)) {
		return 'klm';
	}
	if (preg_match('/^[ABCDEFGHJNPQRSUVW][0-9]{7}[0-9A-J]$/', $bare)) {
		return 'cif';
	}

	return '';
}

/**
 * Whether a bare Spanish tax id (DNI, NIE, K/L/M NIF or CIF) has a valid control character.
 *
 * @param  string $bare Normalized tax id without the ES prefix
 * @return bool
 */
function easyocrIsValidSpanishTaxId($bare)
{
	$bare = (string) $bare;
	$letters = 'TRWAGMYFPDXBNJZSQVHLCKE';

	switch (easyocrSpanishTaxIdType($bare)) {
		case 'dni':
			return $bare[8] === $letters[((int) substr($bare, 0, 8)) % 23];
		case 'nie':
			$num = strtr($bare[0], array('X' => '0', 'Y' => '1', 'Z' => '2')) . substr($bare, 1, 7);
			return $bare[8] === $letters[((int) $num) % 23];
		case 'klm':
			return $bare[8] === $letters[((int) substr($bare, 1, 7)) % 23];
		case 'cif':
			$sum = 0;
			for ($i = 1; $i <= 7; $i++) {
				$d = (int) $bare[$i];
				if ($i % 2 === 1) {
					$d *= 2;
					$d = intdiv($d, 10) + ($d % 10);
				}
				$sum += $d;
			}
			$control = (10 - ($sum % 10)) % 10;
			// Some entity types print a digit and others a letter; both encode the same value
			return $bare[8] === (string) $control || $bare[8] === substr('JABCDEFGHI', $control, 1);
	}

	return false;
}

/**
 * Whether a country value read from a document means Spain.
 *
 * @param  string $country Code or name, as read
 * @return bool
 */
function easyocrIsSpainCountry($country)
{
	$c = trim((string) $country);
	if ($c === '') {
		return false;
	}
	// The ñ first: without it "España" would lose a letter when unaccenting is not available
	$c = str_replace(array('ñ', 'Ñ'), 'N', $c);
	if (function_exists('dol_string_unaccent')) {
		$c = dol_string_unaccent($c);
	}
	$c = strtoupper(preg_replace('/[^A-Za-z]/', '', $c));

	return in_array($c, array('ES', 'ESP', 'ESPANA', 'SPAIN', 'ESPAGNE', 'SPANIEN', 'SPAGNA', 'ESPANHA', 'ESPANYA'), true);
}

/**
 * Country code of the company using Dolibarr.
 *
 * $mysoc is not loaded where NOREQUIRESOC is defined (the ajax endpoint), so the
 * MAIN_INFO_SOCIETE_COUNTRY constant ("id:code:label") is the fallback.
 *
 * @return string Two-letter code, '' when unknown
 */
function easyocrOwnCountryCode()
{
	global $mysoc, $conf;

	if (!empty($mysoc) && is_object($mysoc) && !empty($mysoc->country_code)) {
		return strtoupper($mysoc->country_code);
	}
	if (!empty($conf) && is_object($conf) && !empty($conf->global->MAIN_INFO_SOCIETE_COUNTRY)) {
		$parts = explode(':', (string) $conf->global->MAIN_INFO_SOCIETE_COUNTRY);
		if (isset($parts[1]) && preg_match('/^[A-Za-z]{2}$/', $parts[1])) {
			return strtoupper($parts[1]);
		}
	}

	return '';
}

/**

 * Whether a tax id read by the OCR is certainly wrong, so it must not be trusted.
 *
 * Only Spanish ids can be checked: they carry a control character. An id is treated
 * as Spanish when it has the ES prefix, or when it has no prefix, has the length of a
 * Spanish id and nothing says the supplier is foreign (its country is Spain or was not
 * read, and the company using Dolibarr is Spanish). Anything else is not judged.
 *
 * @param  string $taxId           Tax id as read
 * @param  string $supplierCountry Supplier country as read ('' when unknown)
 * @param  string $ownCountryCode  Country code of the company using Dolibarr
 * @return bool                    True when the id is known to be invalid
 */
function easyocrTaxIdLooksInvalid($taxId, $supplierCountry = '', $ownCountryCode = '')
{
	$p = easyocrSplitTaxId($taxId);
	if ($p['normalized'] === '') {
		return false;
	}

	if ($p['country'] === 'ES') {
		return !easyocrIsValidSpanishTaxId($p['bare']);
	}
	if ($p['country'] !== '') {
		return false;
	}

	$supplierLooksSpanish = (trim((string) $supplierCountry) === '') ? (strtoupper((string) $ownCountryCode) === 'ES') : easyocrIsSpainCountry($supplierCountry);
	// Nine digits and no letter is not a Spanish shape (a Spanish CIF starts with a letter
	// and a DNI ends with one): it is a foreign id read without its prefix, so not judged.
	if (!$supplierLooksSpanish || strlen($p['bare']) !== 9 || !preg_match('/[A-Z]/', $p['bare'])) {
		return false;
	}

	return !easyocrIsValidSpanishTaxId($p['bare']);
}

/**
 * Every form under which a tax id may be stored in llx_societe, normalized.
 *
 * "ESB33788506" also yields "B33788506", and a bare Spanish id also yields its
 * ES-prefixed VAT form, so either side may carry the prefix.
 *
 * @param  string $taxId Raw tax id
 * @return string[]      Normalized variants, deduplicated; empty when there is no id
 */
function easyocrTaxIdVariants($taxId)
{
	$p = easyocrSplitTaxId($taxId);
	if ($p['normalized'] === '') {
		return array();
	}

	$variants = array($p['normalized']);
	// The bare number only for ES and EL: for other countries it is short enough to be
	// another country's id ("DE123456789" must not find a "123456789" stored elsewhere)
	if (in_array($p['country'], array('', 'ES', 'EL'), true)) {
		$variants[] = $p['bare'];
	}
	if ($p['country'] === '' && easyocrSpanishTaxIdType($p['bare']) !== '') {
		$variants[] = 'ES' . $p['bare'];
	}
	if ($p['country'] === 'EL') {
		$variants[] = 'EL' . $p['bare'];
		$variants[] = 'GR' . $p['bare'];
	}
	// A DNI printed or stored without its leading zero ("4247123N" / "04247123N"). Only as
	// extra search forms: the id read is never rewritten, since seven digits and a letter
	// is also an old Irish VAT number.
	if (in_array($p['country'], array('', 'ES'), true)) {
		if (preg_match('/^[0-9]{7}[A-Z]$/', $p['bare'])) {
			$variants[] = '0' . $p['bare'];
			$variants[] = 'ES0' . $p['bare'];
		} elseif (preg_match('/^0[0-9]{7}[A-Z]$/', $p['bare'])) {
			$variants[] = substr($p['bare'], 1);
			$variants[] = 'ES' . substr($p['bare'], 1);
		}
	}

	// Below 5 characters a match is noise, not an identity
	return array_values(array_unique(array_filter($variants, function ($v) {
		return strlen($v) >= 5;
	})));
}

/**
 * Key used to tell two tax ids apart regardless of the prefix: the bare number.
 *
 * @param  string $taxId Raw tax id
 * @return string
 */
function easyocrTaxIdKey($taxId)
{
	$p = easyocrSplitTaxId($taxId);

	// Only for comparing two ids: "4247123N" and "04247123N" are the same DNI
	if (in_array($p['country'], array('', 'ES'), true) && preg_match('/^[0-9]{7}[A-Z]$/', $p['bare'])) {
		return '0' . $p['bare'];
	}

	return $p['bare'];
}

/**
 * Collect every tax id identifying the Dolibarr company itself (the invoice receiver).
 *
 * Returns both the raw normalized value and, for country-prefixed ids such as
 * "ESB12345678", the bare number — suppliers print either form.
 *
 * @return array Normalized tax ids, deduplicated, empty values removed
 */
function easyocrGetOwnTaxIds()
{
	global $conf, $mysoc;

	$raw = array();

	if (!empty($mysoc) && is_object($mysoc)) {
		foreach (array('idprof1', 'idprof2', 'idprof3', 'idprof4', 'idprof5', 'idprof6', 'tva_intra') as $prop) {
			if (!empty($mysoc->{$prop})) {
				$raw[] = $mysoc->{$prop};
			}
		}
	}

	// Fall back to the raw constants — $mysoc may be un-initialized in NOLOGIN context
	if (!empty($conf) && is_object($conf) && !empty($conf->global)) {
		foreach (array('MAIN_INFO_SIREN', 'MAIN_INFO_SIRET', 'MAIN_INFO_APE', 'MAIN_INFO_RCS', 'MAIN_INFO_PROFID5', 'MAIN_INFO_PROFID6', 'MAIN_INFO_TVAINTRA') as $key) {
			if (!empty($conf->global->{$key})) {
				$raw[] = $conf->global->{$key};
			}
		}
	}

	$out = array();
	foreach ($raw as $value) {
		$norm = easyocrNormalizeTaxId($value);
		if ($norm === '') {
			continue;
		}
		$out[] = $norm;
		// Country-prefixed VAT number → also keep the bare id
		if (preg_match('/^[A-Z]{2}([A-Z0-9]{5,})$/', $norm, $m)) {
			$out[] = $m[1];
		}
	}

	return array_values(array_unique($out));
}

/**
 * Whether the Dolibarr company has at least one tax id configured.
 *
 * @return bool
 */
function easyocrHasOwnTaxId()
{
	return count(easyocrGetOwnTaxIds()) > 0;
}

/**
 * Check whether a tax id belongs to the Dolibarr company itself.
 *
 * Used to catch the classic OCR failure where the model reads the invoice
 * RECEIVER as the supplier, which would otherwise create the user's own
 * company as a supplier in llx_societe.
 *
 * @param  string $taxId Tax id extracted by the AI
 * @return bool          True when it matches one of our own tax ids
 */
function easyocrIsOwnCompanyTaxId($taxId)
{
	$norm = easyocrNormalizeTaxId($taxId);
	// Below 5 chars a match is far more likely to be noise than a real id
	if ($norm === '' || strlen($norm) < 5) {
		return false;
	}

	foreach (easyocrGetOwnTaxIds() as $own) {
		if ($own === $norm) {
			return true;
		}
		// Country prefix present on one side only (ESB1234 vs B1234)
		if (strlen($own) > 2 && substr($own, 2) === $norm) {
			return true;
		}
		if (strlen($norm) > 2 && substr($norm, 2) === $own) {
			return true;
		}
	}

	return false;
}

/**
 * Build the "receiver context" block appended to the AI custom instructions.
 *
 * Deliberately DECLARATIVE and short: it states who the receiver is and nothing
 * else. An earlier version asked the model to "verify before returning the JSON"
 * and to "re-read the document" on a mismatch; against a structured-output model
 * with reasoning disabled that turned a ~10 s extraction into minutes, because
 * the model cannot deliberate and instead runs to the output-token ceiling and
 * times out (the service then retries). Facts are cheap, procedures are not.
 *
 * Can be switched off entirely with EASYOCR_AI_RECEIVER_CONTEXT=0 — the
 * post-OCR guard in easyocrCreateInvoiceFromOCR() still catches the bad case.
 *
 * @return string Instruction block, or '' when disabled / identity unknown
 */
function easyocrBuildReceiverContext()
{
	global $conf, $mysoc;

	// OPT-IN, off by default. This is the only feature of v2.7.0 that alters the
	// request sent to the AI service, and getting its wording wrong has already
	// caused two production regressions (see the comment further down). The
	// guard that actually prevents the bad write lives in
	// easyocrCreateInvoiceFromOCR() and works regardless of this setting, so
	// the default carries no prompt risk: with it off, the payload sent to the
	// service is byte-for-byte the one v2.6.0 sent.
	if (!is_object($conf) || empty($conf->global->EASYOCR_AI_RECEIVER_CONTEXT)) {
		return '';
	}

	$name = '';
	if (!empty($mysoc) && is_object($mysoc) && !empty($mysoc->name)) {
		$name = $mysoc->name;
	} elseif (!empty($conf) && is_object($conf) && !empty($conf->global->MAIN_INFO_SOCIETE_NOM)) {
		$name = $conf->global->MAIN_INFO_SOCIETE_NOM;
	}

	$taxIds = easyocrGetOwnTaxIds();

	if ($name === '' && empty($taxIds)) {
		return '';
	}

	// States WHO WE ARE and nothing else. Two earlier versions were harmful:
	//
	//  1. A verification procedure ("verify before returning the JSON",
	//     "re-read the document") — expensive against a structured-output
	//     model with reasoning disabled.
	//  2. A claim about the document itself ("the supplier is the OTHER
	//     company on the document") — false whenever issuer and receiver are
	//     the same party. Faced with an unsatisfiable instruction the model
	//     degenerated, repeating newlines until it hit the output-token
	//     ceiling, which both burned ~75 s and truncated the JSON.
	//
	// So: never assert anything about what the document contains, and always
	// leave the model an instruction it can satisfy ("extract as printed").
	$parts = array();
	if ($name !== '') {
		$parts[] = '"' . $name . '"';
	}
	if (!empty($taxIds)) {
		$parts[] = 'tax id ' . implode(' / ', $taxIds);
	}

	$block  = 'Context, for telling the parties apart: this document is being processed by ' . implode(', ', $parts) . '. ';
	$block .= 'Extract supplier and customer exactly as printed on the document.';

	return $block;
}

/**
 * Prepend the receiver context to user-supplied custom instructions.
 *
 * @param  string $customInstructions Instructions coming from the template / UI
 * @return string                     Combined instructions
 */
function easyocrAugmentInstructions($customInstructions)
{
	$context = easyocrBuildReceiverContext();
	if ($context === '') {
		return $customInstructions;
	}
	$customInstructions = trim((string) $customInstructions);
	if ($customInstructions === '') {
		return $context;
	}

	return $context . "\n\n" . $customInstructions;
}

/**
 * Resolve payment defaults for a supplier.
 *
 * The supplier record's own defaults are usually empty, so fall back to what
 * actually happened on that supplier's recent invoices: the most frequent
 * payment term, payment mode and bank account of the last invoices wins.
 *
 * @param  int $fk_soc  Supplier id
 * @param  int $history Number of recent invoices to inspect (default 3)
 * @return array        cond_reglement_id, mode_reglement_id, fk_account (0 when unknown)
 */
function easyocrGetSupplierPaymentDefaults($fk_soc, $history = 3)
{
	global $db;

	if (empty($db) && !empty($GLOBALS['db'])) {
		$db = $GLOBALS['db'];
	}

	$out = array(
		'cond_reglement_id' => 0,
		'mode_reglement_id' => 0,
		'fk_account'        => 0,
		'source'            => 'none',
	);

	$fk_soc = (int) $fk_soc;
	if ($fk_soc <= 0 || empty($db) || !is_object($db)) {
		return $out;
	}

	// 1) Supplier record defaults — explicit configuration wins over history
	require_once DOL_DOCUMENT_ROOT . '/societe/class/societe.class.php';
	$soc = new Societe($db);
	if ($soc->fetch($fk_soc) > 0) {
		if (!empty($soc->cond_reglement_supplier_id)) {
			$out['cond_reglement_id'] = (int) $soc->cond_reglement_supplier_id;
		}
		if (!empty($soc->mode_reglement_supplier_id)) {
			$out['mode_reglement_id'] = (int) $soc->mode_reglement_supplier_id;
		}
		if ($out['cond_reglement_id'] || $out['mode_reglement_id']) {
			$out['source'] = 'supplier';
		}
	}

	// 2) Fill the gaps from the most frequent values of the last invoices
	$history = max(1, (int) $history);
	$sql  = "SELECT f.fk_cond_reglement, f.fk_mode_reglement, f.fk_account";
	$sql .= " FROM " . MAIN_DB_PREFIX . "facture_fourn as f";
	$sql .= " WHERE f.fk_soc = " . $fk_soc;
	$sql .= " AND f.entity IN (" . getEntity('supplier_invoice') . ")";
	$sql .= " ORDER BY f.datef DESC, f.rowid DESC";
	$sql .= " LIMIT " . $history;

	$resql = $db->query($sql);
	if (!$resql) {
		return $out;
	}

	$counts = array('cond_reglement_id' => array(), 'mode_reglement_id' => array(), 'fk_account' => array());
	$rows = 0;
	while ($obj = $db->fetch_object($resql)) {
		$rows++;
		$map = array(
			'cond_reglement_id' => (int) $obj->fk_cond_reglement,
			'mode_reglement_id' => (int) $obj->fk_mode_reglement,
			'fk_account'        => (int) $obj->fk_account,
		);
		foreach ($map as $key => $value) {
			if ($value <= 0) {
				continue;
			}
			if (!isset($counts[$key][$value])) {
				$counts[$key][$value] = 0;
			}
			$counts[$key][$value]++;
		}
	}
	$db->free($resql);

	if ($rows === 0) {
		return $out;
	}

	$usedHistory = false;
	foreach ($counts as $key => $values) {
		if ($out[$key] > 0 || empty($values)) {
			continue;
		}
		// arsort keeps the first-inserted value on ties, i.e. the most recent invoice
		arsort($values);
		$out[$key] = (int) array_keys($values)[0];
		$usedHistory = true;
	}

	if ($usedHistory) {
		$out['source'] = ($out['source'] === 'supplier') ? 'mixed' : 'history';
	}

	return $out;
}

/**
 * Build the comparison key used to match a supplier name read from a document.
 *
 * The name printed on an invoice rarely matches the name stored in Dolibarr: accents
 * appear and disappear, and "S.L." is written with or without dots. The key is
 * unaccented, uppercase and keeps only letters and digits, so the comparison ignores
 * all of that. Spaces are kept for the word comparison and removed by the caller when
 * it needs the compact form.
 *
 * @param  string $name Raw name (from the document or from the database)
 * @return string       Normalised key
 */
function easyocrSupplierNameKey($name)
{
	// ñ first: without dol_string_unaccent it would split "España" into "ESPA A"
	$key = str_replace(array('ñ', 'Ñ'), 'N', trim((string) $name));
	if (function_exists('dol_string_unaccent')) {
		$key = dol_string_unaccent($key);
	}
	$key = function_exists('mb_strtoupper') ? mb_strtoupper($key, 'UTF-8') : strtoupper($key);
	$key = preg_replace('/[^A-Z0-9]+/', ' ', $key);

	return trim(preg_replace('/\s+/', ' ', $key));
}

/**
 * Supplier name without its trailing legal form, compacted: "ASEUROPA, S.L." and
 * "Aseuropa SL" both give "ASEUROPA".
 *
 * Only trailing tokens are dropped, and never the whole name. Single letters are
 * joined first, since "S.L." becomes "S L" once the punctuation is gone.
 *
 * @param  string $name Raw name
 * @return string       Compact core, '' when nothing is left
 */
function easyocrSupplierNameCore($name)
{
	$key = easyocrSupplierNameKey($name);
	if ($key === '') {
		return '';
	}

	$forms = array('SL', 'SA', 'SLU', 'SAU', 'SLL', 'SLP', 'SLNE', 'SC', 'SCP', 'SCOOP', 'COOP', 'CB', 'AIE', 'SRL',
		'SAS', 'SARL', 'SPA', 'SNC', 'GMBH', 'AG', 'KG', 'BV', 'NV', 'LTD', 'LIMITED', 'PLC', 'LLC', 'LLP', 'INC',
		'CORP', 'CORPORATION', 'CO', 'COMPANY', 'LDA', 'UNIPESSOAL', 'SOCIEDADLIMITADA', 'SOCIEDADANONIMA', 'UNIPERSONAL');

	$tokens = explode(' ', $key);
	while (count($tokens) > 1) {
		$last = end($tokens);
		if (in_array($last, $forms, true)) {
			array_pop($tokens);
			continue;
		}
		// Run of trailing single letters ("S L U") read as one word
		$run = array();
		for ($i = count($tokens) - 1; $i > 0 && strlen($tokens[$i]) === 1; $i--) {
			array_unshift($run, $tokens[$i]);
		}
		if (count($run) >= 2 && in_array(implode('', $run), $forms, true)) {
			$tokens = array_slice($tokens, 0, count($tokens) - count($run));
			continue;
		}
		// Two-word forms ("SOCIEDAD LIMITADA")
		if (count($tokens) > 2 && in_array($tokens[count($tokens) - 2] . $last, $forms, true)) {
			array_splice($tokens, -2);
			continue;
		}
		break;
	}

	return implode('', $tokens);
}

/**
 * Find suppliers whose name matches the one read from a document.
 *
 * Does not touch the database structure and works on MySQL and PostgreSQL alike: the
 * rows of the entity are compared in PHP, so the matching rules are the same
 * everywhere. An exact match (same key, spaces ignored) beats a partial one, and a
 * partial match needs every significant word of the read name to be present.
 *
 * @param  string $name  Name read from the document
 * @param  int    $limit Maximum number of candidates to return
 * @return array{exact: array<int, array{id: int, name: string}>, partial: array<int, array{id: int, name: string}>}
 */
function easyocrFindSuppliersByName($name, $limit = 10)
{
	global $db;

	$out = array('exact' => array(), 'partial' => array());

	$needle = easyocrSupplierNameKey($name);
	if ($needle === '') {
		return $out;
	}
	$needleCompact = str_replace(' ', '', $needle);
	// "ASEUROPA" on the invoice and "ASEUROPA S.L." in the ERP are the same exact name
	$needleCore = easyocrSupplierNameCore($name);
	$needleWords = array_values(array_filter(explode(' ', $needle), function ($w) {
		return dol_strlen($w) >= 3;
	}));
	if (empty($needleWords)) {
		$needleWords = array($needleCompact);
	}

	$sql = "SELECT rowid, nom FROM " . MAIN_DB_PREFIX . "societe";
	$sql .= " WHERE fournisseur = 1 AND status = 1 AND entity IN (" . getEntity('societe') . ")";
	$sql .= " ORDER BY nom";
	$resql = $db->query($sql);
	if (!$resql) {
		return $out;
	}

	while ($obj = $db->fetch_object($resql)) {
		$key = easyocrSupplierNameKey($obj->nom);
		if ($key === '') {
			continue;
		}

		$candidate = array('id' => (int) $obj->rowid, 'name' => $obj->nom);

		if (str_replace(' ', '', $key) === $needleCompact
			|| (strlen($needleCore) >= 3 && easyocrSupplierNameCore($obj->nom) === $needleCore)) {
			$out['exact'][] = $candidate;
			continue;
		}

		$keyWords = explode(' ', $key);
		$foundAll = true;
		foreach ($needleWords as $word) {
			if (!in_array($word, $keyWords, true)) {
				$foundAll = false;
				break;
			}
		}
		if ($foundAll) {
			$out['partial'][] = $candidate;
		}
	}
	$db->free($resql);

	$out['exact'] = array_slice($out['exact'], 0, $limit);
	$out['partial'] = array_slice($out['partial'], 0, $limit);

	return $out;
}

/**
 * Compare the sum of OCR line items against the OCR document totals.
 *
 * The invoice is stored with the document totals forced by SQL, so a line that
 * the AI misread stays invisible: Dolibarr shows correct totals over incorrect
 * lines. This surfaces the gap so the user can fix it before creating.
 *
 * @param  array $items     OCR line items
 * @param  array $totals    Document totals: total_ht, total_tva, total_ttc
 * @param  float $tolerance Absolute tolerance in currency units (default 0.05)
 * @return array            List of warnings: field, expected, computed, diff
 */
function easyocrCheckTotalsConsistency($items, $totals, $tolerance = 0.05)
{
	$warnings = array();

	if (!is_array($items) || empty($items)) {
		return $warnings;
	}

	$sumNet = 0.0;
	$sumTax = 0.0;
	foreach ($items as $item) {
		if (!is_array($item)) {
			continue;
		}

		$qty = isset($item['quantity']) && $item['quantity'] !== '' ? easyocrParseNumber($item['quantity']) : 1;
		$unitPrice = isset($item['unit_price']) && $item['unit_price'] !== '' ? easyocrParseNumber($item['unit_price']) : 0;

		if (isset($item['net_amount']) && $item['net_amount'] !== '' && $item['net_amount'] !== null) {
			$net = easyocrParseNumber($item['net_amount']);
		} else {
			$discount = easyocrResolveLineDiscount($item, $qty, $unitPrice);
			$net = $qty * $unitPrice * (1 - $discount / 100);
		}
		$sumNet += $net;

		// Only IVA/VAT counts toward total_tva — RE and IRPF have their own totals
		if (!empty($item['taxes']) && is_array($item['taxes'])) {
			foreach ($item['taxes'] as $tax) {
				if (!is_array($tax)) {
					continue;
				}
				$type = strtolower(trim($tax['tax_type'] ?? ''));
				// IGIC (Canarias), IPSI (Ceuta/Melilla) and the generic names the OCR emits
				// are the main indirect tax too; without them every IGIC invoice "mismatched"
				if (!in_array($type, array('tva', 'iva', 'vat', 'igic', 'ipsi', 'gst', 'sales_tax'), true)) {
					continue;
				}
				if (isset($tax['tax_amount']) && $tax['tax_amount'] !== '' && $tax['tax_amount'] !== null && easyocrParseNumber($tax['tax_amount']) != 0) {
					$sumTax += easyocrParseNumber($tax['tax_amount']);
				} elseif (!empty($tax['tax_rate'])) {
					$sumTax += $net * easyocrParseNumber($tax['tax_rate']) / 100;
				}
			}
		}
	}

	$checks = array(
		'total_ht'  => $sumNet,
		'total_tva' => $sumTax,
	);

	foreach ($checks as $field => $computed) {
		if (!isset($totals[$field]) || $totals[$field] === '' || $totals[$field] === null) {
			continue;
		}
		$expected = easyocrParseNumber($totals[$field]);
		// A zero declared total is "not reported", not a real mismatch
		if (abs($expected) < 0.005) {
			continue;
		}
		$diff = $computed - $expected;
		if (abs($diff) > $tolerance) {
			$warnings[] = array(
				'field'    => $field,
				'expected' => round($expected, 2),
				'computed' => round($computed, 2),
				'diff'     => round($diff, 2),
			);
		}
	}

	return $warnings;
}

/**
 * Check that the document totals add up among themselves: base + VAT + surcharge
 * (minus withholding) must give the total.
 *
 * The lines are checked by easyocrCheckTotalsConsistency(); this catches a misread
 * total even when there are no lines. The withholding is accepted both subtracted and
 * not, because the OCR may give the total before or after it.
 *
 * @param  array $totals    total_ht, total_tva, total_ttc, total_localtax1, total_localtax2
 * @param  float $tolerance Absolute tolerance in currency units (default 0.05)
 * @return array            One warning (field total_ttc) or none
 */
function easyocrCheckHeaderTotals($totals, $tolerance = 0.05)
{
	$num = function ($key) use ($totals) {
		if (!is_array($totals) || !isset($totals[$key]) || $totals[$key] === '' || $totals[$key] === null) {
			return null;
		}
		return (float) easyocrParseNumber($totals[$key]);
	};

	$ht = $num('total_ht');
	$tva = $num('total_tva');
	$ttc = $num('total_ttc');
	// A total that was not read cannot be checked
	if ($ht === null || $tva === null || $ttc === null || abs($ht) < 0.005 || abs($ttc) < 0.005) {
		return array();
	}
	$lt1 = (float) $num('total_localtax1');
	// The withholding goes with the sign of the base: it reduces an invoice and, on a
	// credit note (negative base), it reduces the refund
	$lt2 = abs((float) $num('total_localtax2')) * ($ht < 0 ? -1 : 1);

	$withRetention = $ht + $tva + $lt1 - $lt2;
	$withoutRetention = $ht + $tva + $lt1;
	if (abs($withRetention - $ttc) <= $tolerance || abs($withoutRetention - $ttc) <= $tolerance) {
		return array();
	}

	return array(array(
		'field'    => 'total_ttc',
		'expected' => round($ttc, 2),
		'computed' => round($withRetention, 2),
		'diff'     => round($withRetention - $ttc, 2),
	));
}


// ============================================================
// Processed-file fingerprints (avoid spending AI credits twice)
// ============================================================

/**
 * Fingerprint a document's raw bytes.
 *
 * @param  string $content Raw file content
 * @return string          Lowercase sha256 hex digest
 */
function easyocrComputeFileHash($content)
{
	return hash('sha256', (string) $content);
}

/**
 * Whether an AI response actually carries usable structured data.
 *
 * The service answers HTTP 200 with status "success" even when the model failed
 * to produce valid JSON — in that case structured_data is {raw, parse_error}
 * instead of the document fields. Treating that as a success charges the user
 * for nothing AND, worse, fingerprints the document so the retry is refused as
 * a duplicate.
 *
 * @param  mixed $result Decoded service response
 * @return bool          True when structured data can be used
 */
function easyocrAiResultIsUsable($result)
{
	if (!is_array($result)) {
		return false;
	}
	if (!empty($result['error_code']) || !empty($result['structuring_error'])) {
		return false;
	}

	$data = isset($result['structured_data']) ? $result['structured_data'] : null;
	if (!is_array($data) || empty($data)) {
		return false;
	}
	if (isset($data['parse_error'])) {
		return false;
	}

	// A payload with none of the identifying fields is not worth showing either
	$signals = array('document_number', 'issue_date', 'supplier', 'items', 'totals');
	foreach ($signals as $key) {
		if (!empty($data[$key])) {
			return true;
		}
	}

	return false;
}

/**
 * Whether the duplicate-document check is active.
 *
 * On by default: re-processing a document the module has already seen costs AI
 * credits for nothing. EASYOCR_DUPLICATE_CHECK=0 disables it entirely.
 *
 * @return bool
 */
function easyocrDuplicateCheckEnabled()
{
	global $conf;

	if (!is_object($conf) || !isset($conf->global->EASYOCR_DUPLICATE_CHECK)) {
		return true;
	}

	return !empty($conf->global->EASYOCR_DUPLICATE_CHECK);
}

/**
 * How far back the duplicate check looks, in days. 0 = no limit (default).
 *
 * Useful for recurring documents: a supplier whose monthly invoice is byte
 * identical would otherwise be flagged forever.
 *
 * @return int Days, or 0 for unlimited
 */
function easyocrDuplicateWindowDays()
{
	global $conf;

	if (!is_object($conf) || empty($conf->global->EASYOCR_DUPLICATE_WINDOW_DAYS)) {
		return 0;
	}

	return max(0, (int) $conf->global->EASYOCR_DUPLICATE_WINDOW_DAYS);
}

/**
 * Look up a previously processed document by fingerprint, in the current entity.
 *
 * @param  string $hash        sha256 digest
 * @param  bool   $applyWindow Honour EASYOCR_DUPLICATE_WINDOW_DAYS (false when
 *                             checking for an existing row before inserting)
 * @return array|null          Record data (filename, date_creation, invoice_id, invoice_ref) or null
 */
function easyocrLookupProcessedFile($hash, $applyWindow = true)
{
	global $db, $conf;

	if (empty($db) && !empty($GLOBALS['db'])) {
		$db = $GLOBALS['db'];
	}
	$hash = trim((string) $hash);
	if ($hash === '' || empty($db) || !is_object($db)) {
		return null;
	}

	$sql  = "SELECT p.rowid, p.filename, p.file_size, p.date_creation, p.fk_facture_fourn, f.ref as invoice_ref";
	$sql .= " FROM " . MAIN_DB_PREFIX . "easyocr_processed_files as p";
	$sql .= " LEFT JOIN " . MAIN_DB_PREFIX . "facture_fourn as f ON f.rowid = p.fk_facture_fourn";
	$sql .= " WHERE p.file_hash = '" . $db->escape($hash) . "'";
	$sql .= " AND p.entity = " . ((int) $conf->entity);
	if ($applyWindow) {
		$windowDays = easyocrDuplicateWindowDays();
		if ($windowDays > 0) {
			// Bound computed in PHP, not with NOW(): rows are written in GMT via
			// idate(), while NOW() returns the database server's local time.
			$sql .= " AND p.date_creation >= '" . $db->idate(dol_now() - ($windowDays * 86400)) . "'";
		}
	}
	$sql .= " LIMIT 1";

	$resql = $db->query($sql);
	if (!$resql || $db->num_rows($resql) < 1) {
		return null;
	}

	$obj = $db->fetch_object($resql);
	$db->free($resql);

	return array(
		'id'            => (int) $obj->rowid,
		'filename'      => $obj->filename,
		'file_size'     => (int) $obj->file_size,
		'date_creation' => $db->jdate($obj->date_creation),
		'invoice_id'    => (int) $obj->fk_facture_fourn,
		'invoice_ref'   => $obj->invoice_ref,
	);
}

/**
 * Record a document fingerprint after it has been sent to the AI service.
 *
 * Idempotent: re-registering the same hash refreshes the filename instead of
 * failing on the unique index.
 *
 * @param  string $hash     sha256 digest
 * @param  string $filename Original filename
 * @param  int    $fileSize Size in bytes
 * @param  int    $userId   Author user id
 * @return int              >0 on success, <=0 on failure
 */
function easyocrRegisterProcessedFile($hash, $filename = '', $fileSize = 0, $userId = 0)
{
	global $db, $conf;

	if (empty($db) && !empty($GLOBALS['db'])) {
		$db = $GLOBALS['db'];
	}
	$hash = trim((string) $hash);
	if ($hash === '' || empty($db) || !is_object($db)) {
		return -1;
	}

	// Ignore the time window here: an existing row must be found whatever its
	// age, or the INSERT below would collide with the unique index. Refresh its
	// date so the window is measured from the LAST time we processed the file.
	$existing = easyocrLookupProcessedFile($hash, false);
	if ($existing !== null) {
		$sqlTouch  = "UPDATE " . MAIN_DB_PREFIX . "easyocr_processed_files";
		$sqlTouch .= " SET date_creation = '" . $db->idate(dol_now()) . "'";
		$sqlTouch .= " WHERE rowid = " . ((int) $existing['id']);
		$db->query($sqlTouch);

		return $existing['id'];
	}

	$sql  = "INSERT INTO " . MAIN_DB_PREFIX . "easyocr_processed_files";
	$sql .= " (entity, file_hash, filename, file_size, fk_user, date_creation)";
	$sql .= " VALUES (" . ((int) $conf->entity);
	$sql .= ", '" . $db->escape($hash) . "'";
	$sql .= ", '" . $db->escape(dol_trunc((string) $filename, 250, 'right', 'UTF-8', 1)) . "'";
	$sql .= ", " . ((int) $fileSize);
	$sql .= ", " . ((int) $userId > 0 ? (int) $userId : "NULL");
	$sql .= ", '" . $db->idate(dol_now()) . "')";

	if (!$db->query($sql)) {
		// Concurrent insert hit the unique index — treat as success
		$existing = easyocrLookupProcessedFile($hash, false);
		if ($existing !== null) {
			return $existing['id'];
		}
		dol_syslog('EasyOCR: could not register processed file hash — ' . $db->lasterror(), LOG_WARNING);
		return -1;
	}

	return (int) $db->last_insert_id(MAIN_DB_PREFIX . 'easyocr_processed_files');
}

/**
 * Attach a created supplier invoice to a document fingerprint.
 *
 * @param  string $hash      sha256 digest
 * @param  int    $invoiceId Supplier invoice id
 * @return bool              True when a row was updated
 */
function easyocrLinkProcessedFileToInvoice($hash, $invoiceId)
{
	global $db, $conf;

	if (empty($db) && !empty($GLOBALS['db'])) {
		$db = $GLOBALS['db'];
	}
	$hash = trim((string) $hash);
	if ($hash === '' || (int) $invoiceId <= 0 || empty($db) || !is_object($db)) {
		return false;
	}

	$sql  = "UPDATE " . MAIN_DB_PREFIX . "easyocr_processed_files";
	$sql .= " SET fk_facture_fourn = " . ((int) $invoiceId);
	$sql .= " WHERE file_hash = '" . $db->escape($hash) . "'";
	$sql .= " AND entity = " . ((int) $conf->entity);

	return (bool) $db->query($sql);
}


// ============================================================
// Shared invoice creation function (AJAX + Webhook)
// ============================================================

/**
 * Group third parties that are probably the same company, for the duplicates report.
 *
 * Two kinds of group:
 *  - by_tax_id: same tax id once prefix and separators are ignored ("ESB123" = "B123").
 *  - by_name:   suppliers with the same name once the legal form is ignored, unless
 *               their tax ids tell them apart (every member with a valid id, all
 *               different: one CIF per store of a chain is not a duplicate). This is
 *               the group that catches a duplicate created with a misread tax id.
 *
 * @param  array  $rows       Rows: id, name, siren, tva_intra, fournisseur
 * @param  string $ownCountry Country code of the company (for the validity check)
 * @return array{by_tax_id: array<string, array>, by_name: array<string, array>}
 */
function easyocrGroupDuplicateThirdparties($rows, $ownCountry = '')
{
	$byTax = array();
	$byName = array();
	foreach ((array) $rows as $r) {
		$keys = array();
		foreach (array('siren', 'tva_intra') as $col) {
			$v = isset($r[$col]) ? trim((string) $r[$col]) : '';
			if ($v !== '' && strlen(easyocrNormalizeTaxId($v)) >= 5) {
				$keys[easyocrTaxIdKey($v)] = !easyocrTaxIdLooksInvalid($v, '', $ownCountry);
			}
		}
		$r['tax_keys'] = $keys;
		foreach (array_keys($keys) as $k) {
			$byTax[$k][$r['id']] = $r;
		}
		if (!empty($r['fournisseur'])) {
			$core = easyocrSupplierNameCore(isset($r['name']) ? $r['name'] : '');
			if (strlen($core) >= 3) {
				$byName[$core][$r['id']] = $r;
			}
		}
	}

	$out = array('by_tax_id' => array(), 'by_name' => array());
	foreach ($byTax as $k => $members) {
		if (count($members) > 1) {
			$out['by_tax_id'][$k] = array_values($members);
		}
	}
	foreach ($byName as $core => $members) {
		if (count($members) < 2) {
			continue;
		}
		$validKeys = array();
		$allValid = true;
		foreach ($members as $m) {
			$valid = array_keys(array_filter($m['tax_keys']));
			if (empty($valid)) {
				$allValid = false;
				break;
			}
			$validKeys[] = $valid[0];
		}
		// Every member identified by its own valid tax id: different companies
		if ($allValid && count(array_unique($validKeys)) === count($validKeys)) {
			continue;
		}
		// All with the same valid tax id: already listed in by_tax_id
		if ($allValid && count(array_unique($validKeys)) === 1) {
			continue;
		}
		$out['by_name'][$core] = array_values($members);
	}
	ksort($out['by_tax_id']);
	ksort($out['by_name']);

	return $out;
}

/**
 * Delete the webhook's own debug and log files older than a number of days.
 *
 * Every notification leaves a JSON in webhook_debug/ and a line in a daily file in
 * webhook_logs/, and nothing removed them: an installation with many batches filled
 * the disk. Only files with the webhook's own names are touched, and the sweep runs at
 * most once a day (a ".purged" marker in the folder keeps the date).
 *
 * @param  string   $dir  Folder to sweep
 * @param  int      $days Age limit in days; 0 or less keeps everything
 * @param  int|null $now  Current time (for tests)
 * @return int            Number of files deleted (-1 when the sweep was skipped)
 */
function easyocrPurgeWebhookFiles($dir, $days, $now = null)
{
	$now = ($now === null) ? time() : (int) $now;
	if ((int) $days <= 0 || !@is_dir($dir)) {
		return -1;
	}
	$marker = rtrim($dir, '/\\') . '/.purged';
	if (@is_file($marker) && ($now - (int) @filemtime($marker)) < 86400) {
		return -1;
	}
	@touch($marker, $now);

	$limit = $now - ((int) $days * 86400);
	$deleted = 0;
	foreach ((array) @glob(rtrim($dir, '/\\') . '/*') as $file) {
		$base = basename($file);
		if (!preg_match('/^(webhook_.*\.(json|log)|crash_.*\.json)$/', $base) || !@is_file($file)) {
			continue;
		}
		if ((int) @filemtime($file) < $limit && @unlink($file)) {
			$deleted++;
		}
	}

	return $deleted;
}

/**
 * Whether the automatic payment settings will be refused by the bank.
 *
 * Dolibarr only takes cash payments (code LIQ) on a cash account (type 2): any other
 * method makes Account::addline() fail, and the payment cannot be registered.
 *
 * @param  int    $accountType Bank account type (llx_bank_account.courant): 2 = cash
 * @param  string $paymentCode Payment method code (llx_c_paiement.code)
 * @return bool                True when the combination will be refused
 */
function easyocrPaymentConfigRefused($accountType, $paymentCode)
{
	return (int) $accountType === 2 && strtoupper(trim((string) $paymentCode)) !== 'LIQ';
}

/**
 * Whether a document that would be validated must stay a draft for review.
 *
 * @param  bool   $draftOnReview The caller asked for it (unattended path)
 * @param  array  $reviewCodes   Reasons collected while building the document
 * @param  string $targetStatus  Status it would get: 'draft' or 'validated'
 * @return bool
 */
function easyocrShouldForceDraft($draftOnReview, $reviewCodes, $targetStatus)
{
	return !empty($draftOnReview) && !empty($reviewCodes) && $targetStatus !== 'draft';
}

/**
 * Take a named advisory lock, waiting up to $timeout seconds.
 *
 * MySQL/MariaDB use GET_LOCK, PostgreSQL a session advisory lock on the hash of the
 * name. The lock lives in the database session, so it is freed when the connection
 * closes even if the code never releases it.
 *
 * @param  DoliDB $dbh     Database handler
 * @param  string $name    Lock name (at most 64 characters)
 * @param  int    $timeout Seconds to wait
 * @return bool|null       true taken, false still busy after the wait, null when the
 *                         database offers no advisory locks
 */
function easyocrAcquireLock($dbh, $name, $timeout)
{
	$type = isset($dbh->type) ? (string) $dbh->type : '';
	if (strpos($type, 'pgsql') !== false) {
		$deadline = microtime(true) + (int) $timeout;
		do {
			$res = $dbh->query("SELECT pg_try_advisory_lock(hashtext('" . $dbh->escape($name) . "')) as got");
			$obj = $res ? $dbh->fetch_object($res) : null;
			if (!$obj) {
				return null;
			}
			if ($obj->got === 't' || $obj->got === true || $obj->got === '1' || $obj->got === 1) {
				return true;
			}
			usleep(250000);
		} while (microtime(true) < $deadline);
		return false;
	}
	if (strpos($type, 'mysql') === false) {
		return null;
	}

	$res = $dbh->query("SELECT GET_LOCK('" . $dbh->escape($name) . "', " . ((int) $timeout) . ")");
	$row = $res ? $dbh->fetch_array($res) : null;
	if (!is_array($row) || !array_key_exists(0, $row) || $row[0] === null) {
		// NULL is an error inside MySQL (killed, out of memory): treat as not taken
		return $res ? false : null;
	}

	return ((int) $row[0] === 1);
}

/**
 * Release a lock taken with easyocrAcquireLock().
 *
 * @param  DoliDB $dbh  Database handler
 * @param  string $name Lock name
 * @return void
 */
function easyocrReleaseLock($dbh, $name)
{
	$type = isset($dbh->type) ? (string) $dbh->type : '';
	if (strpos($type, 'pgsql') !== false) {
		$dbh->query("SELECT pg_advisory_unlock(hashtext('" . $dbh->escape($name) . "'))");
	} elseif (strpos($type, 'mysql') !== false) {
		$dbh->query("SELECT RELEASE_LOCK('" . $dbh->escape($name) . "')");
	}
}

/**
 * Active third parties whose tax id matches, under any of its stored forms.
 *
 * Both sides are normalized: the stored value loses spaces, dashes, dots and slashes
 * and is uppercased, and the read value is expanded with easyocrTaxIdVariants(), so
 * "ESB33788506" finds a supplier stored as "B-33788506" and the other way round.
 * Suppliers come first, then the oldest record.
 *
 * @param  string $taxId         Tax id as read
 * @param  bool   $includeClosed Also return closed third parties (status 0), after the active ones
 * @return array<int, array{id: int, name: string, fournisseur: int, status: int}>
 */
function easyocrFindThirdpartiesByTaxId($taxId, $includeClosed = false)
{
	global $db;

	$variants = easyocrTaxIdVariants($taxId);
	if (empty($variants)) {
		return array();
	}

	$in = array();
	foreach ($variants as $v) {
		$in[] = "'" . $db->escape($v) . "'";
	}
	$in = implode(',', $in);

	if (easyocrTpKeySync()) {
		// Indexed path: the keys table holds every stored form already normalized
		$sql = "SELECT DISTINCT s.rowid, s.nom, s.fournisseur, s.status FROM " . MAIN_DB_PREFIX . "easyocr_tpkey k";
		$sql .= " INNER JOIN " . MAIN_DB_PREFIX . "societe s ON s.rowid = k.fk_soc";
		$sql .= " WHERE k.kind = 'T' AND k.keyval IN (" . $in . ")";
	} else {
		$conds = array();
		foreach (array('siren', 'siret', 'ape', 'idprof4', 'idprof5', 'idprof6', 'tva_intra') as $col) {
			// The usual separators; anything rarer (a no-break space) is left to the name search
			$conds[] = "UPPER(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(s." . $col . ",''),' ',''),'-',''),'.',''),'/',''),',',''),'_','')) IN (" . $in . ")";
		}
		$sql = "SELECT s.rowid, s.nom, s.fournisseur, s.status FROM " . MAIN_DB_PREFIX . "societe s";
		$sql .= " WHERE (" . implode(' OR ', $conds) . ")";
	}
	$sql .= " AND s.entity IN (" . getEntity('societe') . ")";
	if (!$includeClosed) {
		$sql .= " AND s.status = 1";
	}
	$sql .= " ORDER BY s.status DESC, s.fournisseur DESC, s.rowid ASC";

	$out = array();
	$resql = $db->query($sql);
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			$out[] = array('id' => (int) $obj->rowid, 'name' => $obj->nom, 'fournisseur' => (int) $obj->fournisseur, 'status' => (int) $obj->status);
		}
		$db->free($resql);
	}

	return $out;
}

/**
 * Whether what sits in a tax id field is really a name.
 *
 * Suppliers with no known tax id (outside the EU, mostly) get their own name, or a
 * word, typed in the field so the record can be saved. That text is not an id and
 * proves nothing against a real id read from an invoice. It is a name when it has no
 * digit, or when it is the third party's own name (names like "3M" do have digits).
 *
 * @param  string $value Stored value
 * @param  string $name  Name of the third party it belongs to
 * @return bool
 */
function easyocrTaxIdIsAName($value, $name)
{
	$v = easyocrNormalizeTaxId($value);
	if ($v === '' || !preg_match('/[0-9]/', $v)) {
		return true;
	}
	$compact = str_replace(' ', '', easyocrSupplierNameKey($name));
	$core = easyocrSupplierNameCore($name);

	return ($compact !== '' && $v === $compact) || ($core !== '' && $v === $core);
}

/**
 * Search keys of one third party, as stored in llx_easyocr_tpkey.
 *
 * Tax ids under the form the old SQL compared (separators out, uppercased), the
 * strict normalization, the label-free form and, for a bare foreign number, the
 * number with the country prefix of the third party ("501234567" of a Portuguese
 * supplier also answers to "PT501234567"). A value with no digit is a name typed in
 * the tax id field (common for suppliers outside the EU), not an id: it is keyed
 * anyway so reading that same text still finds it.
 *
 * @param  object $row Row of llx_societe with nom, siren, siret, ape, idprof4-6, tva_intra, country_code
 * @return array<int, array{0: string, 1: string}> List of [kind, keyval]
 */
function easyocrTpKeysForRow($row)
{
	$keys = array();
	$add = function ($kind, $val) use (&$keys) {
		$val = substr((string) $val, 0, 128);
		if ($val !== '' && ($kind !== 'T' || strlen($val) >= 5)) {
			$keys[$kind . '|' . $val] = array($kind, $val);
		}
	};

	$country = strtoupper(trim((string) (isset($row->country_code) ? $row->country_code : '')));
	$vatCountry = ($country === 'GR') ? 'EL' : $country;
	foreach (array('siren', 'siret', 'ape', 'idprof4', 'idprof5', 'idprof6', 'tva_intra') as $col) {
		$val = isset($row->{$col}) ? trim((string) $row->{$col}) : '';
		if ($val === '') {
			continue;
		}
		$add('T', strtoupper(str_replace(array(' ', '-', '.', '/', ',', '_'), '', $val)));
		$p = easyocrSplitTaxId($val);
		$add('T', $p['normalized']);
		$add('T', $p['bare']);
		if ($p['country'] !== '') {
			$add('T', $p['country'] . $p['bare']);
		} elseif ($vatCountry !== '' && $vatCountry !== 'ES' && in_array($vatCountry, easyocrVatCountryPrefixes(), true) && preg_match('/[0-9]/', $p['bare'])) {
			$add('T', $vatCountry . $p['bare']);
		}
	}

	$nameKey = easyocrSupplierNameKey(isset($row->nom) ? $row->nom : '');
	if ($nameKey !== '') {
		$add('C', str_replace(' ', '', $nameKey));
		$core = easyocrSupplierNameCore($row->nom);
		if (strlen($core) >= 3) {
			$add('N', $core);
		}
	}

	return array_values($keys);
}

/**
 * Whether the keys table exists (the module may run before it was reactivated).
 *
 * @return bool
 */
function easyocrTpKeyTableExists()
{
	global $db;
	static $exists = null;

	if ($exists === null) {
		$tables = $db->DDLListTables($db->database_name, MAIN_DB_PREFIX . 'easyocr_tpkey');
		$exists = is_array($tables) && !empty($tables);
	}

	return $exists;
}

/**
 * Rewrite the keys of some third parties from llx_societe.
 *
 * @param  DoliDB $dbh    Database handler
 * @param  int[]  $socids Third party ids
 * @return bool
 */
function easyocrTpKeyRefreshMany($dbh, $socids)
{
	$socids = array_values(array_filter(array_map('intval', (array) $socids)));
	if (empty($socids) || !easyocrTpKeyTableExists()) {
		return false;
	}

	$ok = true;
	foreach (array_chunk($socids, 500) as $chunk) {
		$ids = implode(',', $chunk);
		$sql = "SELECT s.rowid, s.nom, s.siren, s.siret, s.ape, s.idprof4, s.idprof5, s.idprof6, s.tva_intra, c.code as country_code";
		$sql .= " FROM " . MAIN_DB_PREFIX . "societe s LEFT JOIN " . MAIN_DB_PREFIX . "c_country c ON c.rowid = s.fk_pays";
		$sql .= " WHERE s.rowid IN (" . $ids . ")";
		$resql = $dbh->query($sql);
		if (!$resql) {
			return false;
		}
		$values = array();
		while ($obj = $dbh->fetch_object($resql)) {
			foreach (easyocrTpKeysForRow($obj) as $k) {
				$values[] = "(" . ((int) $obj->rowid) . ",'" . $dbh->escape($k[0]) . "','" . $dbh->escape($k[1]) . "')";
			}
		}
		$dbh->free($resql);

		$ok = $ok && (bool) $dbh->query("DELETE FROM " . MAIN_DB_PREFIX . "easyocr_tpkey WHERE fk_soc IN (" . $ids . ")");
		foreach (array_chunk($values, 500) as $vals) {
			$ok = $ok && (bool) $dbh->query("INSERT INTO " . MAIN_DB_PREFIX . "easyocr_tpkey (fk_soc, kind, keyval) VALUES " . implode(',', $vals));
		}
	}

	return $ok;
}

/**
 * Keys of one third party (trigger on create and modify).
 *
 * @param  DoliDB $dbh   Database handler
 * @param  int    $socid Third party id
 * @return bool
 */
function easyocrSupplierKeyRefresh($dbh, $socid)
{
	return easyocrTpKeyRefreshMany($dbh, array((int) $socid));
}

/**
 * Forget the keys of a deleted third party (trigger on delete).
 *
 * Lookups join llx_societe, so a stale key never finds anything: this only keeps the
 * table small.
 *
 * @param  DoliDB $dbh   Database handler
 * @param  int    $socid Third party id
 * @return bool
 */
function easyocrSupplierKeyDelete($dbh, $socid)
{
	if (!easyocrTpKeyTableExists()) {
		return false;
	}

	return (bool) $dbh->query("DELETE FROM " . MAIN_DB_PREFIX . "easyocr_tpkey WHERE fk_soc = " . ((int) $socid));
}

/**
 * Bring the keys table up to date before a lookup.
 *
 * Does not depend on the trigger: imports, the API and direct SQL also change third
 * parties, and every change moves llx_societe.tms. The rows whose tms is at or after
 * the last sync are rewritten (the first time, all of them), so a lookup always sees
 * what is in llx_societe. Returns false when the table is not there, and the caller
 * then scans llx_societe as before.
 *
 * @return bool True when the indexed lookup can be used
 */
function easyocrTpKeySync()
{
	global $db, $conf;

	// Not cached per request: a batch creates suppliers between two lookups, and the
	// second one must see them. Only the rows changed since the mark are read.
	if (!easyocrTpKeyTableExists()) {
		return false;
	}

	$last = isset($conf->global->EASYOCR_TPKEY_SYNC) ? (string) $conf->global->EASYOCR_TPKEY_SYNC : '';
	if ($last !== '') {
		// The stored mark is read back from the database each time: another request may
		// have moved it, and $conf was loaded when this one started.
		$resql = $db->query("SELECT value FROM " . MAIN_DB_PREFIX . "const WHERE name = 'EASYOCR_TPKEY_SYNC' AND entity = 0");
		if ($resql && ($obj = $db->fetch_object($resql))) {
			$last = (string) $obj->value;
		}
	}

	$sql = "SELECT rowid, tms FROM " . MAIN_DB_PREFIX . "societe";
	if ($last !== '' && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $last)) {
		// tms is stamped when the row is written, not when its transaction commits: a
		// third party saved inside a long transaction can show up later with a tms older
		// than the mark. Ten minutes back covers it; those rows are just rewritten again.
		$since = date('Y-m-d H:i:s', strtotime($last) - 600);
		$sql .= " WHERE tms >= '" . $db->escape($since) . "'";
	} else {
		// No mark yet: build everything from scratch
		$db->query("DELETE FROM " . MAIN_DB_PREFIX . "easyocr_tpkey");
	}
	$resql = $db->query($sql);
	if (!$resql) {
		return false;
	}
	$ids = array();
	$max = $last;
	while ($obj = $db->fetch_object($resql)) {
		$ids[] = (int) $obj->rowid;
		$tms = substr((string) $obj->tms, 0, 19);
		if ($tms > $max) {
			$max = $tms;
		}
	}
	$db->free($resql);

	if (!empty($ids) && !easyocrTpKeyRefreshMany($db, $ids)) {
		return false;
	}
	if ($max !== '' && $max !== $last) {
		require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';
		dolibarr_set_const($db, 'EASYOCR_TPKEY_SYNC', $max, 'chaine', 0, 'Last llx_societe.tms indexed by EasyOCR', 0);
	}

	return true;
}

/**
 * Active suppliers whose name is the one read, legal form ignored.
 *
 * Same rule as the 'exact' part of easyocrFindSuppliersByName(), through the keys
 * table when it is there.
 *
 * @param  string $name Name read from the document
 * @return array<int, array{id: int, name: string}>
 */
function easyocrFindSuppliersByExactName($name)
{
	global $db;

	$needle = easyocrSupplierNameKey($name);
	if ($needle === '') {
		return array();
	}
	if (!easyocrTpKeySync()) {
		$found = easyocrFindSuppliersByName($name, 50);
		return $found['exact'];
	}

	$compact = str_replace(' ', '', $needle);
	$core = easyocrSupplierNameCore($name);
	$cond = "(k.kind = 'C' AND k.keyval = '" . $db->escape(substr($compact, 0, 128)) . "')";
	if (strlen($core) >= 3) {
		$cond .= " OR (k.kind = 'N' AND k.keyval = '" . $db->escape(substr($core, 0, 128)) . "')";
	}
	$sql = "SELECT DISTINCT s.rowid, s.nom FROM " . MAIN_DB_PREFIX . "easyocr_tpkey k";
	$sql .= " INNER JOIN " . MAIN_DB_PREFIX . "societe s ON s.rowid = k.fk_soc";
	$sql .= " WHERE (" . $cond . ") AND s.fournisseur = 1 AND s.status = 1";
	$sql .= " AND s.entity IN (" . getEntity('societe') . ")";
	$sql .= " ORDER BY s.nom";

	$out = array();
	$resql = $db->query($sql);
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			$out[] = array('id' => (int) $obj->rowid, 'name' => $obj->nom);
		}
		$db->free($resql);
	}

	return array_slice($out, 0, 50);
}

/**
 * Turn an existing third party into a supplier, keeping everything else.
 *
 * Only the supplier flag and, when missing, the supplier code are written: a full
 * update() would rewrite the country and other fields from a half-loaded object.
 *
 * @param  int $socid Third party id
 * @return bool
 */
function easyocrUpgradeToSupplier($socid)
{
	global $db;

	require_once DOL_DOCUMENT_ROOT . '/societe/class/societe.class.php';
	$soc = new Societe($db);
	if ($soc->fetch((int) $socid) <= 0) {
		return false;
	}
	if ((int) $soc->fournisseur === 1) {
		return true;
	}

	$code = $soc->code_fournisseur;
	if (empty($code) || $code == '-1') {
		$soc->get_codefournisseur();
		$code = $soc->code_fournisseur;
	}

	$sql = "UPDATE " . MAIN_DB_PREFIX . "societe SET fournisseur = 1";
	if (!empty($code) && $code != '-1') {
		$sql .= ", code_fournisseur = '" . $db->escape($code) . "'";
	}
	$sql .= " WHERE rowid = " . ((int) $socid);

	return (bool) $db->query($sql);
}

/**
 * Store a tax id read from a document on a new third party, in the fields Dolibarr
 * expects: the bare Spanish id in idprof1 (CIF/NIF) and the prefixed form in
 * tva_intra. Storing the read form as-is ("ESB33788506" in the CIF field) is what
 * made the next lookup miss the supplier and create it again.
 *
 * @param  Societe $soc     Third party being created
 * @param  string  $taxId   Tax id as read
 * @param  bool    $invalid         True when the id failed its control character check
 * @param  string  $supplierCountry Country read for the supplier: a bare number of a
 *                                  supplier that is not Spanish never gets the ES prefix
 * @return void
 */
function easyocrApplyTaxIdToSociete($soc, $taxId, $invalid = false, $supplierCountry = '')
{
	$p = easyocrSplitTaxId($taxId);
	if ($p['normalized'] === '') {
		return;
	}

	// A misread id is kept as read so whoever reviews it sees what the OCR saw
	if ($invalid) {
		$soc->idprof1 = $p['bare'];
		return;
	}

	$foreignSupplier = trim((string) $supplierCountry) !== '' && !easyocrIsSpainCountry($supplierCountry);
	$isSpanish = ($p['country'] === 'ES')
		|| ($p['country'] === '' && !$foreignSupplier && easyocrSpanishTaxIdType($p['bare']) !== '');
	if ($isSpanish) {
		$soc->idprof1 = $p['bare'];
		$soc->tva_intra = 'ES' . $p['bare'];
		if (empty($soc->country_code)) {
			$soc->country_code = 'ES';
		}
	} elseif ($p['country'] !== '') {
		$soc->tva_intra = $p['country'] . $p['bare'];
		if (empty($soc->country_code)) {
			$soc->country_code = ($p['country'] === 'EL') ? 'GR' : $p['country'];
		}
	} else {
		$soc->idprof1 = $p['normalized'];
	}
}

/**
 * Find the supplier of a document with nobody looking: the webhook path.
 *
 * Order: tax id under any of its forms, then the exact name (legal form ignored).
 * It never guesses on a partial name. When several records qualify it takes the one
 * whose name was read (or the oldest) and reports the ambiguity, unless the name
 * singles out exactly one. A name match is discarded when the record carries a valid
 * tax id that differs from a valid one read: another company with the same trade
 * name (one CIF per store, for example). A misread id stored by an older version does
 * not count as a different company.
 *
 * Anything found by name ('via' = 'name') is unconfirmed by the tax id: the caller
 * reports it for review.
 *
 * @param  string $taxId           Tax id as read ('' when not read)
 * @param  string $name            Supplier name as read
 * @param  string $supplierCountry Supplier country as read
 * @return array{fk_soc: int, via: string, tax_id_invalid: bool, candidates: int[], needs_upgrade: bool}
 *         via: 'tax_id', 'name' or '' (nothing found: the caller may create it)
 */
function easyocrResolveSupplierForDocument($taxId, $name, $supplierCountry = '')
{
	global $db;

	$ownCountry = easyocrOwnCountryCode();
	$out = array(
		'fk_soc'         => 0,
		'via'            => '',
		'tax_id_invalid' => easyocrTaxIdLooksInvalid($taxId, $supplierCountry, $ownCountry),
		'candidates'     => array(),
		'needs_upgrade'  => false,
		'closed'         => false,
	);
	$nameCore = easyocrSupplierNameCore($name);

	// Among several records, prefer the one whose name is the one read, then the oldest.
	// The ambiguity is only real when the name does not single out exactly one.
	$choose = function ($rows) use ($nameCore, &$out) {
		$byName = array();
		foreach ($rows as $r) {
			if ($nameCore !== '' && easyocrSupplierNameCore($r['name']) === $nameCore) {
				$byName[] = $r;
			}
		}
		$chosen = !empty($byName) ? $byName[0] : $rows[0];
		if (count($rows) > 1 && count($byName) !== 1) {
			$out['candidates'] = array_map(function ($r) {
				return (int) $r['id'];
			}, $rows);
		}
		return $chosen;
	};

	// 1) Tax id. A misread one is not searched: it would land on a duplicate created
	//    from that same misreading instead of on the real supplier.
	if (!$out['tax_id_invalid'] && trim((string) $taxId) !== '') {
		$rows = easyocrFindThirdpartiesByTaxId($taxId, true);
		// A closed third party with this id is still that company: it is used (and
		// reported) only when no active one has the id, instead of creating it again
		$active = array_values(array_filter($rows, function ($r) {
			return $r['status'] === 1;
		}));
		if (empty($active) && !empty($rows)) {
			$out['closed'] = true;
		} else {
			$rows = $active;
		}
		if (!empty($rows)) {
			$suppliers = array_values(array_filter($rows, function ($r) {
				return $r['fournisseur'] === 1;
			}));
			$pool = !empty($suppliers) ? $suppliers : $rows;
			$chosen = $choose($pool);
			$out['fk_soc'] = (int) $chosen['id'];
			$out['via'] = 'tax_id';
			$out['needs_upgrade'] = empty($suppliers);
			return $out;
		}
	}

	// 2) Exact name, legal form ignored
	if (trim((string) $name) === '') {
		return $out;
	}
	$exact = easyocrFindSuppliersByExactName($name);

	$readKey = ($out['tax_id_invalid'] || trim((string) $taxId) === '') ? '' : easyocrTaxIdKey($taxId);
	if ($readKey !== '' && !empty($exact)) {
		$ids = array_map(function ($c) {
			return (int) $c['id'];
		}, $exact);
		// Only the tax id fields: the other professional ids hold activity codes and the like
		$sql = "SELECT rowid, nom, siren, tva_intra FROM " . MAIN_DB_PREFIX . "societe";
		$sql .= " WHERE rowid IN (" . implode(',', $ids) . ")";
		$resql = $db->query($sql);
		$stored = array();
		if ($resql) {
			while ($obj = $db->fetch_object($resql)) {
				$keys = array();
				foreach (array('siren', 'tva_intra') as $col) {
					$val = trim((string) $obj->{$col});
					// A misread id saved by an older version proves nothing either way, and
					// neither does text with no digit: suppliers with no known tax id (outside
					// the EU, mostly) get their own name typed in the field
					if ($val !== '' && !easyocrTaxIdIsAName($val, $obj->nom) && !easyocrTaxIdLooksInvalid($val, '', $ownCountry)) {
						$keys[] = easyocrTaxIdKey($val);
					}
				}
				$stored[(int) $obj->rowid] = $keys;
			}
			$db->free($resql);
		}
		// Same name, different valid tax id: another company
		$exact = array_values(array_filter($exact, function ($c) use ($stored, $readKey) {
			$keys = isset($stored[(int) $c['id']]) ? $stored[(int) $c['id']] : array();
			return empty($keys) || in_array($readKey, $keys, true);
		}));
	}

	if (!empty($exact)) {
		usort($exact, function ($a, $b) {
			return (int) $a['id'] - (int) $b['id'];
		});
		$chosen = $choose($exact);
		$out['fk_soc'] = (int) $chosen['id'];
		$out['via'] = 'name';
	}

	return $out;
}

/**
 * A supplier invoice that is already registered for this document.
 *
 * 1) Same supplier and same supplier ref (trimmed, case-insensitive), whatever created
 *    it. 2) No ref read: same supplier, amount and date among the invoices EasyOCR
 *    created (webhook retries, re-uploads), never among hand-made ones.
 *
 * @param  int    $fkSoc       Supplier id
 * @param  string $refSupplier Supplier's invoice number ('' when not read)
 * @param  float  $totalTtc    Total including tax
 * @param  string $datef       Invoice date, Y-m-d
 * @return array{kind: string, row: object}|null  kind 'ref' or 'amount'
 */
function easyocrFindDuplicateSupplierInvoice($fkSoc, $refSupplier, $totalTtc, $datef)
{
	global $db;

	$refSupplier = trim((string) $refSupplier);
	if ($refSupplier !== '') {
		$sql = "SELECT rowid, ref, ref_supplier FROM " . MAIN_DB_PREFIX . "facture_fourn";
		$sql .= " WHERE UPPER(TRIM(ref_supplier)) = UPPER('" . $db->escape($refSupplier) . "')";
		$sql .= " AND fk_soc = " . ((int) $fkSoc);
		$sql .= " AND entity IN (" . getEntity('supplier_invoice') . ")";
		$res = $db->query($sql);
		if ($res && ($obj = $db->fetch_object($res))) {
			return array('kind' => 'ref', 'row' => $obj);
		}
		return null;
	}
	if ((float) $totalTtc == 0) {
		return null;
	}
	$sql = "SELECT rowid, ref, ref_supplier FROM " . MAIN_DB_PREFIX . "facture_fourn";
	$sql .= " WHERE fk_soc = " . ((int) $fkSoc);
	$sql .= " AND total_ttc = " . ((float) $totalTtc);
	$sql .= " AND datef = '" . $db->escape($datef) . "'";
	$sql .= " AND import_key IN ('easyocr', 'easyocr-ai', 'easyocr-wh')";
	$sql .= " AND entity IN (" . getEntity('supplier_invoice') . ")";
	$res = $db->query($sql);
	if ($res && ($obj = $db->fetch_object($res))) {
		return array('kind' => 'amount', 'row' => $obj);
	}

	return null;
}

/**
 * Folder where Dolibarr keeps the files of a supplier invoice or proposal.
 *
 * The entity's own output folder: with Multicompany, entity 2 lives under
 * DOL_DATA_ROOT/2/, and a path built from DOL_DATA_ROOT alone put the PDF where the
 * document's Files tab never looks.
 *
 * @param  CommonObject $doc        FactureFournisseur or SupplierProposal, fetched
 * @param  bool         $isProposal True for a supplier proposal
 * @param  string       $refClean   Sanitized ref of the document
 * @return string                   Absolute folder, without trailing slash
 */
function easyocrDocumentDir($doc, $isProposal, $refClean)
{
	global $conf;

	$entity = !empty($doc->entity) ? (int) $doc->entity : (int) $conf->entity;
	if ($isProposal) {
		$cfg = isset($conf->supplier_proposal) ? $conf->supplier_proposal : null;
		$fallback = DOL_DATA_ROOT . '/supplier_proposal';
		$sub = get_exdir($doc->id, 2, 0, 0, $doc, 'supplier_proposal');
	} else {
		$cfg = (isset($conf->fournisseur) && isset($conf->fournisseur->facture)) ? $conf->fournisseur->facture : null;
		$fallback = DOL_DATA_ROOT . '/fournisseur/facture';
		$sub = get_exdir($doc->id, 2, 0, 0, $doc, 'invoice_supplier');
	}
	$base = '';
	if (is_object($cfg)) {
		if (!empty($cfg->multidir_output[$entity])) {
			$base = $cfg->multidir_output[$entity];
		} elseif (!empty($cfg->dir_output)) {
			$base = $cfg->dir_output;
		}
	}
	if ($base === '') {
		$base = $fallback;
	}

	return rtrim($base, '/\\') . '/' . $sub . $refClean;
}

/**
 * Add a paragraph to the private note of a document, keeping what it already says.
 *
 * Read from the database, not from the object: the note may have been written by an
 * earlier step through another instance.
 *
 * @param  CommonObject $doc   Document (invoice, supplier invoice, proposal)
 * @param  string       $table Table without prefix ('facture_fourn', 'supplier_proposal')
 * @param  string       $text  Paragraph to add
 * @return void
 */
function easyocrAppendPrivateNote($doc, $table, $text)
{
	global $db;

	$res = $db->query("SELECT note_private FROM " . MAIN_DB_PREFIX . $db->escape($table) . " WHERE rowid = " . ((int) $doc->id));
	$obj = $res ? $db->fetch_object($res) : null;
	$now = $obj ? (string) $obj->note_private : '';
	$doc->update_note(($now !== '' ? $now . "\n\n" : '') . $text, '_private');
}

/**
 * Pay a validated supplier invoice in full into a bank account.
 *
 * When the bank refuses the line (a cash account only takes cash, for one) the
 * payment is undone and the invoice left pending, with the reason in its note: an
 * invoice "paid" with no movement in the bank is worse than an unpaid one.
 *
 * @param  FactureFournisseur $facture       Validated invoice, fetched
 * @param  User               $userObj       User doing it
 * @param  int                $bankId        Bank account id
 * @param  int                $paymentTypeId Payment method id (llx_c_paiement)
 * @param  string             $numPayment    Payment number (the supplier's invoice ref)
 * @return string                            '' when paid, otherwise the reason it is not
 */
function easyocrPaySupplierInvoice($facture, $userObj, $bankId, $paymentTypeId, $numPayment)
{
	global $db, $conf, $langs;

	require_once DOL_DOCUMENT_ROOT . '/fourn/class/paiementfourn.class.php';

	$amount = $facture->total_ttc;
	// An invoice kept in another currency is paid in it: PaiementFourn reads the
	// multicurrency amount and converts it with the invoice rate. Passing our amount as
	// the multicurrency one, as for an invoice in our currency, would pay 30 USD for a
	// 30 EUR debt.
	$inForeign = !empty($facture->multicurrency_code) && $facture->multicurrency_code !== $conf->currency && (float) $facture->multicurrency_tx > 0;
	$paiement = new PaiementFourn($db);
	$paiement->datepaye = $facture->date;
	$paiement->amounts = array($facture->id => $amount);
	$paiement->multicurrency_amounts = array($facture->id => $inForeign ? (float) $facture->multicurrency_total_ttc : $amount);
	$paiement->multicurrency_code = array($facture->id => $inForeign ? $facture->multicurrency_code : $conf->currency);
	$paiement->multicurrency_tx = array($facture->id => $inForeign ? (float) $facture->multicurrency_tx : 1);
	$paiement->paiementid = (int) $paymentTypeId;
	$paiement->num_payment = $numPayment;
	$paiement->note_private = is_object($langs) ? $langs->trans('EasyOcrPaymentAutoNote') : 'Auto-payment by EasyOCR';
	$paiement->fk_account = (int) $bankId;

	$paiementId = $paiement->create($userObj, 1);
	if ($paiementId <= 0) {
		dol_syslog('EasyOCR-PAY: payment not created — ' . $paiement->error, LOG_ERR);
		return is_object($langs) ? $langs->transnoentities('EasyOcrPaymentBankFailed', $paiement->error) : 'The payment could not be registered (' . $paiement->error . ').';
	}

	$bankLineId = $paiement->addPaymentToBank($userObj, 'payment_supplier', '(SupplierInvoicePayment)', (int) $bankId, '', '');
	if ($bankLineId > 0) {
		return '';
	}

	$bankError = $paiement->error ? $paiement->error : implode(', ', (array) $paiement->errors);
	$facture->setUnpaid($userObj);
	// Not passing a user: delete() takes ($notrigger) up to Dolibarr 18 and
	// ($user, $notrigger) from 20 on
	if ($paiement->delete() < 0) {
		$bankError .= ' / ' . ($paiement->error ? $paiement->error : 'the payment could not be removed');
		dol_syslog('EasyOCR-PAY: payment ' . $paiementId . ' could not be removed after the bank refused it', LOG_ERR);
	}
	$paymentError = is_object($langs) ? $langs->transnoentities('EasyOcrPaymentBankFailed', $bankError) : 'The payment could not be registered in the bank (' . $bankError . '): the invoice is left pending payment.';
	dol_syslog('EasyOCR-PAY: payment undone, bank line refused — ' . $bankError, LOG_ERR);
	easyocrAppendPrivateNote($facture, 'facture_fourn', $paymentError);

	return $paymentError;
}

/**
 * Create a supplier invoice from OCR-extracted data.
 * Shared function used by both AJAX (newInvoiceAI) and webhook processing.
 *
 * @param  array      $params   Associative array of invoice parameters:
 *   - fk_soc            int    Supplier ID (0 = auto-detect from tax_id)
 *   - ref_supplier      string Invoice reference from supplier
 *   - datef             string Invoice date (flexible format)
 *   - total_ttc/ht/tva  string Raw total strings
 *   - total_localtax1/2 string Local tax totals (RE / IRPF)
 *   - date_echeance     string Due date
 *   - notes             string Private notes
 *   - items             mixed  JSON string or array of line items
 *   - default_tax_rate  float  Fallback tax rate for lines without tax
 *   - supplier_*        string Supplier data (name, tax_id, address, city, zip, country, phone, email)
 *   - invoice_status    string 'draft' or 'validated'
 *   - invoice_type      int    0=standard, 2=credit_note
 *   - document_type     string 'invoice' (default) or 'supplier_proposal'
 *   - valid_until       string Validity date printed by the supplier (proposals only)
 *   - journal_code      string Accounting journal code
 *   - import_key        string Import key tag (default: 'easyocr-ai')
 *   - create_payment    string '1' to auto-create payment
 *   - payment_bank_id   int    Bank account ID for payment
 *   - payment_type_id   int    Payment type ID
 *   - line_desc         string Text of the single line when there are no items (default: "Invoice total")
 *   - file_tmp_path     string Temp path of uploaded PDF
 *   - file_name         string Original filename of PDF
 *   - draft_on_review   bool   Keep the document as a draft when something needs review
 *                              (misread tax id, several candidate suppliers, totals that
 *                              do not add up). For unattended callers such as the webhook.
 * @param  User|null  $userObj  User object (null = auto-detect first admin)
 * @return array                Result: status, id, ref, document_type, supplier_created, supplier_name, is_draft,
 *                              line_errors, totals_warnings, header_warnings, review_codes, review_notes, forced_draft
 */
function easyocrCreateInvoiceFromOCR($params, $userObj = null)
{
	// Triggers and hooks of other modules run in here (COMPANY_CREATE, BILL_SUPPLIER_*,
	// payments) and some print: what they print would land in front of our JSON answer
	// and the viewer would show the creation as failed although everything was created.
	return easyocrRunWithoutStrayOutput(function () use ($params, $userObj) {
		return easyocrCreateInvoiceFromOCRHooked($params, $userObj);
	}, 'create invoice');
}

/**
 * Runs $fn and keeps out of the answer anything printed meanwhile, which goes to the log.
 *
 * Our callers answer in JSON (viewer, webhook). A third-party trigger that prints, even a
 * forgotten var_dump(), made the answer unreadable: measured with a password manager
 * module that prints once per default group on COMPANY_CREATE (2.10.2).
 *
 * @param  callable $fn      Work to run
 * @param  string   $context Label for the log line
 * @return mixed             What $fn returns
 */
function easyocrRunWithoutStrayOutput($fn, $context)
{
	$level = ob_get_level();
	ob_start();
	try {
		return $fn();
	} finally {
		$stray = '';
		while (ob_get_level() > $level) {
			// Innermost first: what was printed before it opened goes in front
			$stray = ob_get_clean() . $stray;
		}
		if (trim($stray) !== '') {
			dol_syslog('EasyOCR: ' . $context . ': output printed by another module discarded so the answer stays readable: '
				. dol_trunc(preg_replace('/\s+/', ' ', $stray), 300), LOG_WARNING);
		}
	}
}

/**
 * easyocrCreateInvoiceFromOCR() with its hooks, before the output guard.
 *
 * @param  array     $params  See easyocrCreateInvoiceFromOCR()
 * @param  User|null $userObj See easyocrCreateInvoiceFromOCR()
 * @return array
 */
function easyocrCreateInvoiceFromOCRHooked($params, $userObj = null)
{
	global $db, $conf, $hookmanager;

	if (empty($db) && !empty($GLOBALS['db'])) {
		$db = $GLOBALS['db'];
	}
	// Extension point for other modules. 'easyocrBeforeCreate' may change the
	// parameters ($parameters['params'], by reference) or refuse the document by
	// returning > 0 with an error in $hookmanager->error; 'easyocrAfterCreate' sees
	// the result and may add to it ($parameters['result'], by reference).
	if (!is_object($hookmanager) && is_object($db)) {
		include_once DOL_DOCUMENT_ROOT . '/core/class/hookmanager.class.php';
		$hookmanager = new HookManager($db);
	}
	$hookObject = null;
	if (is_object($hookmanager)) {
		$hookmanager->initHooks(array('easyocrdocument'));
		$hookParams = array('params' => &$params, 'user' => $userObj);
		$reshook = $hookmanager->executeHooks('easyocrBeforeCreate', $hookParams, $hookObject);
		// Refused either way: returning > 0, or the usual Dolibarr error ($this->error or
		// a negative return), which the core turns into -1 for an "addreplace" hook
		if ($reshook != 0) {
			$hookError = !empty($hookmanager->error) ? $hookmanager->error : (!empty($hookmanager->errors) ? implode(', ', (array) $hookmanager->errors) : 'Refused by a hook');
			dol_syslog('EasyOCR-CREATE: refused by hook easyocrBeforeCreate — ' . $hookError, LOG_WARNING);
			return array('status' => 'error', 'message' => $hookError, 'error_code' => 'hook_refused');
		}
	}

	$result = easyocrCreateInvoiceFromOCRCore($params, $userObj);

	if (is_object($hookmanager)) {
		$hookParams = array('params' => $params, 'result' => &$result, 'user' => $userObj);
		$hookmanager->executeHooks('easyocrAfterCreate', $hookParams, $hookObject);
	}

	return $result;
}

/**
 * Can a document be booked to this third party in the current entity?
 *
 * @param  DoliDB $db    Database handler
 * @param  int    $socid Third party id
 * @return bool          True if it exists, is shared with this entity and is not closed
 */
function easyocrThirdpartyIsUsable($db, $socid)
{
	$sql = "SELECT rowid FROM " . MAIN_DB_PREFIX . "societe";
	$sql .= " WHERE rowid = " . ((int) $socid);
	$sql .= " AND entity IN (" . getEntity('societe') . ")";
	$sql .= " AND status = 1";
	$res = $db->query($sql);
	if (!$res) {
		return false;
	}
	$ok = ($db->num_rows($res) > 0);
	$db->free($res);
	return $ok;
}

/**
 * Name under which a document is attached: sanitized, and with an extension a document
 * can have. The webhook takes the name from the payload, so "x.php" or ".htaccess" must
 * not land as such in the documents folder.
 *
 * @param  string $name Original file name
 * @return string
 */
function easyocrSafeAttachmentName($name)
{
	$clean = dol_sanitizeFileName(basename((string) $name));
	if ($clean === '' || $clean[0] === '.') {
		$clean = 'document' . $clean;
	}
	$ext = strtolower(pathinfo($clean, PATHINFO_EXTENSION));
	if (!in_array($ext, array('pdf', 'png', 'jpg', 'jpeg', 'tif', 'tiff', 'bmp', 'webp', 'gif', 'heic'), true)) {
		$clean .= '.noexe';
	}
	return $clean;
}

/**
 * Body of easyocrCreateInvoiceFromOCR(), without the hooks.
 *
 * @param  array     $params  See easyocrCreateInvoiceFromOCR()
 * @param  User|null $userObj User object (null = auto-detect first admin)
 * @return array
 */
function easyocrCreateInvoiceFromOCRCore($params, $userObj = null)
{
	global $db, $conf, $langs, $mysoc;

	// Robust $db recovery — in NOLOGIN/webhook context, global may not resolve
	if (empty($db) && !empty($GLOBALS['db'])) {
		$db = $GLOBALS['db'];
	}
	if (empty($db) || !is_object($db)) {
		return ['status' => 'error', 'message' => 'Database connection not available ($db is null)'];
	}

	dol_syslog('EasyOCR-CREATE: START — $db OK (class=' . get_class($db) . ')', LOG_INFO);

	// Robust $conf/$mysoc/$langs recovery
	if (empty($conf) && !empty($GLOBALS['conf'])) $conf = $GLOBALS['conf'];
	if (empty($langs) && !empty($GLOBALS['langs'])) $langs = $GLOBALS['langs'];

	// Ensure required Dolibarr classes are loaded
	require_once DOL_DOCUMENT_ROOT . '/societe/class/societe.class.php';

	// $mysoc must be a valid Societe — in NOLOGIN context it may not be initialized
	if (empty($mysoc) && !empty($GLOBALS['mysoc'])) $mysoc = $GLOBALS['mysoc'];
	if (empty($mysoc) || !is_object($mysoc) || empty($mysoc->country_code)) {
		dol_syslog('EasyOCR-CREATE: $mysoc was empty/invalid, creating new instance', LOG_WARNING);
		$mysoc = new Societe($db);
		if (method_exists($mysoc, 'setMysoc') && is_object($conf)) {
			$mysoc->setMysoc($conf);
		}
	}
	dol_syslog('EasyOCR-CREATE: $mysoc country_code=' . ($mysoc->country_code ?? 'EMPTY') . ', $conf entity=' . ($conf->entity ?? '?'), LOG_INFO);
	require_once DOL_DOCUMENT_ROOT . '/fourn/class/fournisseur.facture.class.php';
	require_once DOL_DOCUMENT_ROOT . '/fourn/class/paiementfourn.class.php';
	require_once DOL_DOCUMENT_ROOT . '/product/class/product.class.php';
	require_once DOL_DOCUMENT_ROOT . '/ecm/class/ecmfiles.class.php';
	require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';
	require_once DOL_DOCUMENT_ROOT . '/core/lib/date.lib.php';
	// getCountry() lives here and Societe::create() calls it on 21.0.x whenever a country
	// code is set without a country id. This context (ajax, NOLOGIN) does not load it.
	require_once DOL_DOCUMENT_ROOT . '/core/lib/company.lib.php';

	if (is_object($langs)) {
		$langs->load('easyocr@easyocr');
	}

	// ── Resolve user ─────────────────────────────────────────────────────
	if (empty($userObj) || !is_object($userObj) || empty($userObj->id)) {
		dol_syslog('EasyOCR-CREATE: No user provided, auto-detecting admin...', LOG_INFO);
		require_once DOL_DOCUMENT_ROOT . '/user/class/user.class.php';
		// Pick admin from current entity (or shared), so multicompany webhooks
		// don't grab an admin from a foreign entity.
		$sql = "SELECT rowid FROM " . MAIN_DB_PREFIX . "user WHERE admin = 1 AND statut = 1";
		$sql .= " AND entity IN (" . getEntity('user') . ")";
		$sql .= " ORDER BY rowid ASC LIMIT 1";
		$res = $db->query($sql);
		if (!$res || $db->num_rows($res) < 1) {
			dol_syslog('EasyOCR-CREATE: ERROR — No admin user found', LOG_ERR);
			return ['status' => 'error', 'message' => 'No admin user found for invoice creation'];
		}
		$userObj = new User($db);
		$userObj->fetch($db->fetch_object($res)->rowid);
		dol_syslog('EasyOCR-CREATE: Using admin user id=' . $userObj->id . ' login=' . $userObj->login, LOG_INFO);
	} else {
		dol_syslog('EasyOCR-CREATE: Using provided user id=' . $userObj->id, LOG_INFO);
	}

	// ── Extract parameters with defaults ─────────────────────────────────
	$fk_soc            = isset($params['fk_soc']) ? (int) $params['fk_soc'] : 0;
	$ref_supplier      = isset($params['ref_supplier']) ? trim($params['ref_supplier']) : '';
	$datef_str         = !empty($params['datef']) ? easyocrParseDate($params['datef']) : date('Y-m-d');
	$datefWasRead      = !empty($params['datef']);
	// Currency printed on the document; '' or ours = no conversion
	$currency_raw      = isset($params['currency']) ? (string) $params['currency'] : '';
	$total_ttc_str     = isset($params['total_ttc']) ? $params['total_ttc'] : '0';
	$total_ht_str      = isset($params['total_ht']) ? $params['total_ht'] : '0';
	$total_tva_str     = isset($params['total_tva']) ? $params['total_tva'] : '';
	$total_localtax1   = isset($params['total_localtax1']) ? $params['total_localtax1'] : '0';
	$total_localtax2   = isset($params['total_localtax2']) ? $params['total_localtax2'] : '0';
	$date_echeance_str = isset($params['date_echeance']) ? trim($params['date_echeance']) : '';
	$notes             = isset($params['notes']) ? $params['notes'] : '';
	$default_tax_rate  = isset($params['default_tax_rate']) ? floatval($params['default_tax_rate']) : 0;
	$invoice_status    = isset($params['invoice_status']) ? $params['invoice_status'] : '';
	$invoice_type      = isset($params['invoice_type']) ? (int) $params['invoice_type'] : 0;
	$journal_code      = isset($params['journal_code']) ? trim($params['journal_code']) : '';
	// facture_fourn.import_key is varchar(14): a longer value makes the UPDATE
	// below fail outright under STRICT_TRANS_TABLES instead of being truncated.
	$import_key        = isset($params['import_key']) ? $params['import_key'] : 'easyocr-ai';
	$import_key        = dol_trunc((string) $import_key, 14, 'right', 'UTF-8', 1);

	// Supplier data
	$supplier_name    = isset($params['supplier_name']) ? trim($params['supplier_name']) : '';
	$supplier_tax_id  = isset($params['supplier_tax_id']) ? trim($params['supplier_tax_id']) : '';
	$supplier_address = isset($params['supplier_address']) ? trim($params['supplier_address']) : '';
	$supplier_city    = isset($params['supplier_city']) ? trim($params['supplier_city']) : '';
	$supplier_zip     = isset($params['supplier_zip']) ? trim($params['supplier_zip']) : '';
	$supplier_country = isset($params['supplier_country']) ? trim($params['supplier_country']) : '';
	$supplier_phone   = isset($params['supplier_phone']) ? trim($params['supplier_phone']) : '';
	$supplier_email   = isset($params['supplier_email']) ? trim($params['supplier_email']) : '';

	// Payment params
	$create_payment  = isset($params['create_payment']) ? $params['create_payment'] : '';
	$payment_bank_id = isset($params['payment_bank_id']) ? (int) $params['payment_bank_id'] : 0;
	$payment_type_id = isset($params['payment_type_id']) ? (int) $params['payment_type_id'] : 0;

	// Project link (optional) — column is fk_projet in DB, property fk_project in PHP
	$project_id      = isset($params['project_id']) ? (int) $params['project_id'] : (isset($params['fk_projet']) ? (int) $params['fk_projet'] : 0);

	// File upload params
	$file_tmp_path = isset($params['file_tmp_path']) ? $params['file_tmp_path'] : '';
	$file_name     = isset($params['file_name']) ? $params['file_name'] : '';

	// Items — accept JSON string or already-decoded array
	$items_raw = isset($params['items']) ? $params['items'] : array();
	if (is_string($items_raw)) {
		$items = json_decode($items_raw, true);
		if (!is_array($items)) $items = array();
	} else {
		$items = is_array($items_raw) ? $items_raw : array();
	}

	$supplier_created = false;
	$supplier_created_name = '';

	// Anything a person should look at before trusting the document. It goes into the
	// private note and, when the caller asks for it (the unattended webhook), keeps the
	// invoice as a draft so it is neither validated nor paid on a guess.
	$draft_on_review = !empty($params['draft_on_review']);
	$reviewCodes = array();
	$reviewNotes = array();
	$reviewAdd = function ($code, $note) use (&$reviewCodes, &$reviewNotes) {
		$reviewCodes[] = $code;
		$reviewNotes[] = $note;
	};

	dol_syslog('EasyOCR-CREATE: Params — fk_soc=' . $fk_soc . ', ref_supplier=' . $ref_supplier . ', supplier_name=' . $supplier_name . ', supplier_tax_id=' . $supplier_tax_id . ', datef=' . $datef_str . ', total_ht=' . $total_ht_str . ', total_ttc=' . $total_ttc_str . ', items=' . (is_array($items) ? count($items) : 'N/A'), LOG_INFO);

	// ── Receiver-as-supplier guard ───────────────────────────────────────
	// Classic OCR failure: the model reads the invoice RECEIVER (us) as the
	// supplier. Without this check we would look up — or worse, create — our
	// own company as a supplier in llx_societe.
	// Only applies when no supplier was chosen explicitly: with fk_soc set the
	// user already decided and the OCR tax id is not used to resolve anything.
	if (empty($fk_soc) && !empty($supplier_tax_id) && empty($conf->global->EASYOCR_ALLOW_SELF_SUPPLIER)) {
		if (easyocrIsOwnCompanyTaxId($supplier_tax_id)) {
			$msg = is_object($langs) ? $langs->trans('EasyOcrSupplierIsReceiver', $supplier_tax_id) : 'The extracted supplier tax id (' . $supplier_tax_id . ') is your own company: the OCR read the invoice receiver as the supplier. Fix the supplier before creating the invoice.';
			dol_syslog('EasyOCR-CREATE: ABORT — supplier_tax_id=' . $supplier_tax_id . ' matches our own company tax ids', LOG_ERR);
			return ['status' => 'error', 'message' => $msg, 'error_code' => 'supplier_is_receiver'];
		}

		// Same id on both sides means the model duplicated one party
		$customer_tax_id = isset($params['customer_tax_id']) ? trim($params['customer_tax_id']) : '';
		if (!empty($customer_tax_id)) {
			$normSup = easyocrNormalizeTaxId($supplier_tax_id);
			$normCus = easyocrNormalizeTaxId($customer_tax_id);
			if ($normSup !== '' && $normSup === $normCus) {
				$msg = is_object($langs) ? $langs->trans('EasyOcrSupplierEqualsCustomer', $supplier_tax_id) : 'Supplier and customer share the same tax id (' . $supplier_tax_id . '): the OCR could not tell them apart. Fix the supplier before creating the invoice.';
				dol_syslog('EasyOCR-CREATE: ABORT — supplier_tax_id equals customer_tax_id (' . $supplier_tax_id . ')', LOG_ERR);
				return ['status' => 'error', 'message' => $msg, 'error_code' => 'supplier_equals_customer'];
			}
		}
	}

	// ── Foreign-customer guard ───────────────────────────────────────────
	// The invoice is addressed to SOMEONE ELSE (e.g. a partner uploads an
	// insurance policy issued to one of his own clients). It is not a purchase
	// of ours, so it must not become a supplier invoice. Applies even with
	// fk_soc chosen: picking the supplier does not change who the receiver is.
	// Lets it through when the customer id was not read or we have no tax id
	// configured (nothing to compare against).
	$customerTaxIdRaw = isset($params['customer_tax_id']) ? trim((string) $params['customer_tax_id']) : '';
	if (empty($conf->global->EASYOCR_ALLOW_FOREIGN_CUSTOMER)
		&& strlen(easyocrNormalizeTaxId($customerTaxIdRaw)) >= 5
		&& easyocrHasOwnTaxId()
		&& !easyocrIsOwnCompanyTaxId($customerTaxIdRaw)) {
		$msg = is_object($langs) ? $langs->trans('EasyOcrCustomerNotOwnCompany', $customerTaxIdRaw) : 'This invoice is addressed to another company (tax id ' . $customerTaxIdRaw . '), not to yours, so it is not registered as a supplier invoice.';
		dol_syslog('EasyOCR-CREATE: ABORT — customer_tax_id=' . $customerTaxIdRaw . ' is not our own company', LOG_ERR);
		return ['status' => 'error', 'message' => $msg, 'error_code' => 'customer_not_own_company'];
	}

	// ── Document currency ────────────────────────────────────────────────
	// Resolved before anything is created: with no rate the document cannot be booked,
	// and a supplier created for it would be left behind with nothing attached.
	$fx = easyocrFxResolve($currency_raw, $datef_str);
	if (!empty($fx['error'])) {
		if ($fx['error'] === 'network') {
			dol_syslog('EasyOCR-CREATE: no exchange rate for ' . $fx['code'] . ' on ' . $datef_str . ' (ECB unreachable) — asking to retry', LOG_WARNING);
			$msg = is_object($langs) ? $langs->transnoentities('EasyOcrFxRateUnavailable', $fx['code'], $fx['code']) : 'The exchange rate for ' . $fx['code'] . ' could not be obtained from the ECB. Try again later or set a fixed rate in the setup.';
			return ['status' => 'retry', 'message' => $msg, 'error_code' => 'fx_rate_unavailable', 'retry_after' => 300];
		}
		dol_syslog('EasyOCR-CREATE: no exchange rate for ' . $fx['code'] . ' (the ECB does not publish it)', LOG_WARNING);
		$msg = is_object($langs) ? $langs->transnoentities('EasyOcrFxCurrencyUnknown', $fx['code']) : 'The ECB publishes no exchange rate for ' . $fx['code'] . ': set a fixed rate for it in the setup.';
		return ['status' => 'error', 'message' => $msg, 'error_code' => 'fx_currency_unknown'];
	}
	// Units of our currency per unit of the document's: 1 when nothing is converted
	$fxFactor = $fx['convert'] ? (float) $fx['factor'] : 1.0;
	// Lines for the private note that inform without asking for a review
	$fxNotes = array();
	if (!empty($fx['disabled'])) {
		$fxNotes[] = is_object($langs) ? $langs->transnoentities('EasyOcrFxDisabledNote', $fx['code']) : 'The document is in ' . $fx['code'] . ' and the currency conversion is off: the amounts were booked as printed.';
	} elseif ($fx['code'] === '' && $fx['raw'] !== '') {
		$fxNotes[] = is_object($langs) ? $langs->transnoentities('EasyOcrFxUnknownNote', $fx['raw']) : 'The document currency (' . $fx['raw'] . ') was not recognised: the amounts were booked as printed.';
	}
	if ($fx['convert'] && !$datefWasRead) {
		$reviewAdd('fx_no_date', is_object($langs) ? $langs->transnoentities('EasyOcrReviewFxNoDate', $datef_str) : 'The invoice date was not read: the exchange rate is the one of ' . $datef_str . '. Check it.');
	}
	if ($fx['convert']) {
		dol_syslog('EasyOCR-CREATE: currency ' . $fx['code'] . ' -> ' . $fx['main'] . ', tx=' . $fx['tx'] . ' (' . $fx['source'] . ($fx['rate_date'] !== '' ? ' ' . $fx['rate_date'] : '') . ')', LOG_INFO);
	}

	// ── Advisory lock to prevent race condition on concurrent webhooks ──
	// Serializes BOTH supplier search/creation AND invoice duplicate check.
	// When a batch sends multiple webhooks simultaneously, without this lock
	// two requests could both (a) create the same supplier and/or (b) pass
	// the duplicate invoice check before either commits.
	// Keys: the bare tax id, so "ESB123..." and "B123..." read by two parallel webhooks
	// wait for each other; and, when nobody picked the supplier, also its name, so a
	// correct id and a misread one of the same new supplier do too. Taken in a fixed
	// order (name, then tax id) so two requests never hold them crosswise.
	$lockKeys = array();
	if (empty($fk_soc) && easyocrSupplierNameCore($supplier_name) !== '') {
		$lockKeys[] = 'name_' . easyocrSupplierNameCore($supplier_name);
	}
	if (!empty($supplier_tax_id) && easyocrTaxIdKey($supplier_tax_id) !== '') {
		$lockKeys[] = 'tax_' . easyocrTaxIdKey($supplier_tax_id);
	} elseif (!empty($fk_soc)) {
		$lockKeys[] = 'soc_' . ((int) $fk_soc);
	}
	$lockTimeout = max(5, (int) (empty($conf->global->EASYOCR_LOCK_TIMEOUT) ? 60 : $conf->global->EASYOCR_LOCK_TIMEOUT)); // seconds
	$heldLocks = array();
	$releaseLocks = function () use ($db, &$heldLocks) {
		foreach (array_reverse($heldLocks) as $held) {
			easyocrReleaseLock($db, $held);
		}
		$heldLocks = array();
	};
	foreach ($lockKeys as $lockKey) {
		$lockName = 'eo_' . substr(md5($lockKey), 0, 30);
		$got = easyocrAcquireLock($db, $lockName, $lockTimeout);
		if ($got === true) {
			$heldLocks[] = $lockName;
		} elseif ($got === false) {
			// Another request is still creating this same supplier or invoice. Going on
			// without the lock is what lets both create it: the caller retries later.
			$releaseLocks();
			dol_syslog('EasyOCR-CREATE: lock "' . $lockName . '" busy after ' . $lockTimeout . ' s — asking the caller to retry', LOG_WARNING);
			$msg = is_object($langs) ? $langs->transnoentities('EasyOcrLockBusy') : 'Another document of the same supplier is being processed: try again in a moment.';
			return ['status' => 'retry', 'message' => $msg, 'error_code' => 'lock_busy', 'retry_after' => 30];
		}
		// null: the database has no advisory locks; nothing to serialize with
	}
	$lockAcquired = !empty($heldLocks);

	// A supplier picked by the caller comes from the browser: it must be a third party of
	// this entity and not closed (Societe::fetch() does not filter by entity)
	if (!empty($fk_soc) && !easyocrThirdpartyIsUsable($db, $fk_soc)) {
		$releaseLocks();
		dol_syslog('EasyOCR-CREATE: refused fk_soc=' . ((int) $fk_soc) . ' (other entity, closed or missing)', LOG_WARNING);
		return ['status' => 'error', 'error_code' => 'supplier_not_usable', 'message' => is_object($langs) ? $langs->transnoentities('EasyOcrSupplierNotUsable') : 'The chosen supplier does not exist, is closed or belongs to another company.'];
	}

	// ── Resolve supplier if fk_soc not provided ─────────────────────────
	// Nobody picked it (webhook, receipt): tax id under any of its forms, then the
	// exact name. Only what is still unknown is created, and a misread tax id or a
	// choice among several records is reported for review.
	$supplierTaxIdInvalid = false;
	$pendingSupplierUpgrade = 0;
	if (empty($fk_soc) && ($supplier_tax_id !== '' || $supplier_name !== '')) {
		$resolved = easyocrResolveSupplierForDocument($supplier_tax_id, $supplier_name, $supplier_country);
		$supplierTaxIdInvalid = $resolved['tax_id_invalid'];
		$cif_clean = easyocrNormalizeTaxId($supplier_tax_id);

		if ($resolved['fk_soc'] > 0) {
			$fk_soc = (int) $resolved['fk_soc'];
			// A customer with this tax id becomes a supplier only once the document is
			// really created (not on a duplicate or a refused document)
			if ($resolved['needs_upgrade']) {
				$pendingSupplierUpgrade = $fk_soc;
			}
			if (!empty($resolved['closed'])) {
				$reviewAdd('supplier_closed', is_object($langs) ? $langs->transnoentities('EasyOcrReviewSupplierClosed', $supplier_tax_id, $fk_soc) : 'The third party with the tax id ' . $supplier_tax_id . ' (id ' . $fk_soc . ') is closed: reopen it or check the invoice belongs to it.');
			}
			if (count($resolved['candidates']) > 1) {
				$candidateList = implode(', ', $resolved['candidates']);
				if ($resolved['via'] === 'tax_id') {
					$reviewAdd('supplier_ambiguous_tax_id', is_object($langs) ? $langs->transnoentities('EasyOcrReviewSupplierAmbiguousTaxId', $supplier_tax_id, $candidateList, $fk_soc) : 'Several third parties share the tax id ' . $supplier_tax_id . ' (ids ' . $candidateList . '); used ' . $fk_soc . '.');
				} else {
					$reviewAdd('supplier_ambiguous_name', is_object($langs) ? $langs->transnoentities('EasyOcrReviewSupplierAmbiguousName', $supplier_name, $candidateList, $fk_soc) : 'Several suppliers are named ' . $supplier_name . ' (ids ' . $candidateList . '); used ' . $fk_soc . '.');
				}
			}
			if ($supplierTaxIdInvalid) {
				$reviewAdd('tax_id_invalid', is_object($langs) ? $langs->transnoentities('EasyOcrReviewTaxIdInvalid', $supplier_tax_id) : 'The tax id read (' . $supplier_tax_id . ') is not valid: the supplier was found by its name.');
			} elseif ($resolved['via'] === 'name') {
				// Found by name and not confirmed by the tax id: a namesake (another legal
				// form, another branch) is possible, so a person confirms it once
				if ($supplier_tax_id !== '') {
					$reviewAdd('supplier_by_name', is_object($langs) ? $langs->transnoentities('EasyOcrReviewSupplierByName', $supplier_name, $supplier_tax_id) : 'The supplier was found by its name (' . $supplier_name . '), not by the tax id ' . $supplier_tax_id . ', which it does not have: check it is the same company and add the tax id to it.');
				} else {
					$reviewAdd('supplier_by_name_only', is_object($langs) ? $langs->transnoentities('EasyOcrReviewSupplierByNameOnly', $supplier_name) : 'No tax id was read: the supplier was found only by its name (' . $supplier_name . '). Check it is the right one.');
				}
			}
		}
		dol_syslog('EasyOCR-CREATE: supplier lookup — fk_soc=' . $fk_soc . ', via=' . ($resolved['via'] ?: 'none') . ', tax_id_invalid=' . ($supplierTaxIdInvalid ? 'YES' : 'NO') . ', candidates=' . implode(',', $resolved['candidates']), LOG_INFO);

		// 3) Create new supplier (only with a tax id, as before: a name alone is not an identity)
		// The webhook acts for the user who launched the batch: without "create third
		// parties" it must not create one (allow_supplier_create = false)
		$allowSupplierCreate = !isset($params['allow_supplier_create']) || !empty($params['allow_supplier_create']);
		if (empty($fk_soc) && !empty($supplier_name) && $supplier_tax_id !== '' && !$allowSupplierCreate) {
			$releaseLocks();
			return ['status' => 'error', 'error_code' => 'supplier_create_forbidden', 'message' => is_object($langs) ? $langs->transnoentities('EasyOcrSupplierCreateNotAllowed', $supplier_name) : 'The supplier ' . $supplier_name . ' does not exist and this user may not create third parties.'];
		}
		if (empty($fk_soc) && !empty($supplier_name) && $supplier_tax_id !== '') {
			// Pre-analyze items to detect localtax (RE/IRPF) requirements
			$has_recargo = false;
			$has_irpf = false;
			$irpf_value = 0;

			if (is_array($items)) {
				foreach ($items as $item) {
					if (!empty($item['taxes']) && is_array($item['taxes'])) {
						foreach ($item['taxes'] as $tax) {
							$taxType = strtolower($tax['tax_type'] ?? '');
							$taxRate = floatval($tax['tax_rate'] ?? 0);
							if (in_array($taxType, ['re', 'recargo', 'recargo_equivalencia'])) {
								$has_recargo = true;
							}
							if (in_array($taxType, ['irpf', 'retencion', 'withholding'])) {
								$has_irpf = true;
								$irpf_value = $taxRate;
							}
						}
					}
				}
			}

			$newSoc = new Societe($db);
			$newSoc->name        = $supplier_name;
			$newSoc->client      = 0;
			$newSoc->fournisseur = 1;
			$newSoc->status      = 1;
			easyocrApplyTaxIdToSociete($newSoc, $supplier_tax_id, $supplierTaxIdInvalid, $supplier_country);

			if (!empty($supplier_address)) $newSoc->address = $supplier_address;
			if (!empty($supplier_city))    $newSoc->town    = $supplier_city;
			if (!empty($supplier_zip))     $newSoc->zip     = $supplier_zip;
			if (!empty($supplier_phone))   $newSoc->phone   = $supplier_phone;
			if (!empty($supplier_email))   $newSoc->email   = $supplier_email;

			// Configure localtax based on detected taxes in invoice
			if ($has_recargo) {
				$newSoc->localtax1_assuj = 1;
				$newSoc->localtax1_value = 0; // Let Dolibarr calculate from tax tables
			}
			if ($has_irpf && $irpf_value > 0) {
				$newSoc->localtax2_assuj = 1;
				$newSoc->localtax2_value = -abs($irpf_value); // Negative for IRPF
			}

			// Resolve country
			if (!empty($supplier_country)) {
				$cc = trim($supplier_country);
				$sqlC = "SELECT rowid FROM " . MAIN_DB_PREFIX . "c_country WHERE (code='" . $db->escape(strtoupper(substr($cc, 0, 2))) . "' OR label LIKE '" . $db->escape($cc) . "%') AND active=1 LIMIT 1";
				$resC = $db->query($sqlC);
				if ($resC && $db->num_rows($resC) > 0) $newSoc->country_id = $db->fetch_object($resC)->rowid;
			} elseif (!empty($newSoc->country_code)) {
				$sqlCC = "SELECT rowid FROM " . MAIN_DB_PREFIX . "c_country WHERE code='" . $db->escape($newSoc->country_code) . "' AND active=1 LIMIT 1";
				$resCC = $db->query($sqlCC);
				if ($resCC && $db->num_rows($resCC) > 0) $newSoc->country_id = $db->fetch_object($resCC)->rowid;
			}

			$newSoc->get_codefournisseur();

			$createdId = $newSoc->create($userObj);
			if ($createdId > 0) {
				$fk_soc = $createdId;
				$supplier_created = true;
				// Indexed now, before the lock is released: the next document of this same
				// new supplier must find it even if the trigger is off or the sync mark moved
				easyocrSupplierKeyRefresh($db, $createdId);
				$supplier_created_name = $newSoc->name;
				if ($supplierTaxIdInvalid) {
					$reviewAdd('tax_id_invalid_created', is_object($langs) ? $langs->transnoentities('EasyOcrReviewTaxIdInvalidCreated', $supplier_tax_id) : 'The tax id read (' . $supplier_tax_id . ') is not valid and no supplier has that name: a new one was created. Check its tax id.');
				}
			} else {
				$errorDetails = [];
				$errorDetails[] = "Main error: " . ($newSoc->error ?: 'Unknown error');
				if (!empty($newSoc->errors)) {
					$errorDetails[] = "Additional: " . implode(', ', $newSoc->errors);
				}
				$errorDetails[] = "Name: '" . ($newSoc->name ?: 'N/A') . "'";
				$errorDetails[] = "CIF: '" . ($supplier_tax_id ?: 'N/A') . "'";
				if (!empty($db->lasterror())) {
					$errorDetails[] = "DB: " . $db->lasterror();
				}
				$releaseLocks();
				return ['status' => 'error', 'message' => 'Error creating supplier. ' . implode(' | ', $errorDetails)];
			}
		}
	}

	// Still no supplier?
	if (empty($fk_soc)) {
		$msg = is_object($langs) ? $langs->trans('EasyOcrAISupplierRequired') : 'Supplier required';
		dol_syslog('EasyOCR-CREATE: ERROR — No supplier resolved. tax_id=' . $supplier_tax_id . ', name=' . $supplier_name, LOG_ERR);
		$releaseLocks();
		return ['status' => 'error', 'message' => $msg];
	}
	dol_syslog('EasyOCR-CREATE: Supplier resolved — fk_soc=' . $fk_soc . ', created=' . ($supplier_created ? 'YES' : 'NO'), LOG_INFO);

	// ── Parse totals ─────────────────────────────────────────────────────
	$total_ht  = easyocrParseNumber($total_ht_str);
	$total_ttc = easyocrParseNumber($total_ttc_str);
	// A VAT of 0 is a value read (exempt invoices), not a missing one. Only when nothing
	// came is it derived, and then the surcharge and the withholding are taken out: with
	// IRPF, total - base alone gives a negative VAT that the header check cannot see.
	$tvaWasRead = ($total_tva_str !== '' && $total_tva_str !== null);
	if ($tvaWasRead) {
		$total_tva = easyocrParseNumber($total_tva_str);
	} else {
		$fbLt1 = (float) easyocrParseNumber($total_localtax1);
		$fbLt2 = abs((float) easyocrParseNumber($total_localtax2)) * ($total_ht < 0 ? -1 : 1);
		$total_tva = $total_ttc - $total_ht - $fbLt1 + $fbLt2;
		$isProposalDoc = isset($params['document_type']) && in_array(strtolower(trim((string) $params['document_type'])), array('supplier_proposal', 'proposal', 'presupuesto'), true);
		if (!$isProposalDoc && (abs($total_ttc) >= 0.005 || abs($total_ht) >= 0.005)) {
			$reviewAdd('tax_not_read', is_object($langs) ? $langs->transnoentities('EasyOcrReviewTaxNotRead', price($total_tva)) : 'The VAT amount was not read: it was worked out from the totals (' . $total_tva . '). Check it against the document.');
		}
	}

	// ── Duplicate check ──────────────────────────────────────────────────
	// The invoices already booked keep the amount in our currency
	$dup = easyocrFindDuplicateSupplierInvoice($fk_soc, $ref_supplier, $fx['convert'] ? round($total_ttc * $fxFactor, 2) : $total_ttc, $datef_str);
	if ($dup !== null) {
		$existing = $dup['row'];
		if ($dup['kind'] === 'ref') {
			$msg = is_object($langs) ? $langs->trans('EasyOcrDuplicateRefSupplier', $ref_supplier, $existing->ref) : 'Duplicate ref_supplier: ' . $ref_supplier . ' (existing: ' . $existing->ref . ')';
		} else {
			$msg = is_object($langs) ? $langs->trans('EasyOcrDuplicateAmountDate', $existing->ref) : 'Probable duplicate (same supplier + amount + date): ' . $existing->ref;
		}
		dol_syslog('EasyOCR-CREATE: DUPLICATE (' . $dup['kind'] . ') fk_soc=' . $fk_soc . ' ref_supplier=' . $ref_supplier . ' => existing id=' . $existing->rowid . ' ref=' . $existing->ref, LOG_WARNING);
		$releaseLocks();
		return [
			'status' => 'repeat',
			'message' => $msg,
			'existing_id' => $existing->rowid,
			'existing_ref' => $existing->ref,
			'existing_ref_supplier' => $existing->ref_supplier,
			// Aliases for webhook compatibility
			'invoice_id' => $existing->rowid,
			'invoice_ref' => $existing->ref,
			'supplier_id' => $fk_soc,
		];
	}

	// ── Load supplier object (payment info + localtax calc) ──────────────
	$socTmp = new Societe($db);
	$socTmp->fetch($fk_soc);

	// ── Document currency against the supplier's own (multicurrency only) ──
	// The supplier record keeps its usual currency only with multicurrency on (the field
	// is not even shown otherwise). A document in another currency than the record says
	// may be a misread currency, and then every amount is converted wrong: a person looks.
	$fxSupplierCheck = function_exists('isModEnabled') ? isModEnabled('multicurrency') : !empty($conf->multicurrency->enabled);
	if ($fxSupplierCheck && empty($fx['disabled']) && !empty($socTmp->id)) {
		$supCurrency = strtoupper(trim((string) $socTmp->multicurrency_code));
		$docCurrency = $fx['code'];
		if ($docCurrency !== '' && $supCurrency !== '' && $docCurrency !== $supCurrency) {
			$reviewAdd('fx_supplier_currency', is_object($langs) ? $langs->transnoentities('EasyOcrReviewFxSupplierCurrency', $docCurrency, $supCurrency) : 'The document is in ' . $docCurrency . ' and the supplier record says ' . $supCurrency . ': check the currency.');
		} elseif ($docCurrency === '' && $supCurrency !== '' && $supCurrency !== $fx['main']) {
			$reviewAdd('fx_supplier_currency', is_object($langs) ? $langs->transnoentities('EasyOcrReviewFxCurrencyNotRead', $supCurrency, $fx['main']) : 'The document currency was not read and the supplier record says ' . $supCurrency . ': the amounts were booked in ' . $fx['main'] . ' as printed.');
		} elseif ($docCurrency !== '' && $docCurrency !== $fx['main'] && $supCurrency === '') {
			$fxNotes[] = is_object($langs) ? $langs->transnoentities('EasyOcrFxSupplierNoCurrency', $docCurrency) : 'The supplier record has no currency and this document is in ' . $docCurrency . '.';
		}
	}

	// Payment defaults: supplier record first, then the most frequent values of
	// its recent invoices (the supplier record is usually left empty).
	$supplier_payment_mode = 0;
	$supplier_payment_cond = 0;
	$supplier_payment_account = 0;
	if (!empty($socTmp->id)) {
		$paymentDefaults = easyocrGetSupplierPaymentDefaults($fk_soc);
		$supplier_payment_mode    = (int) $paymentDefaults['mode_reglement_id'];
		$supplier_payment_cond    = (int) $paymentDefaults['cond_reglement_id'];
		$supplier_payment_account = (int) $paymentDefaults['fk_account'];
		dol_syslog('EasyOCR-CREATE: Payment defaults (' . $paymentDefaults['source'] . ') — cond=' . $supplier_payment_cond . ', mode=' . $supplier_payment_mode . ', account=' . $supplier_payment_account, LOG_DEBUG);
	}

	// ── Which document: supplier invoice (default) or supplier proposal ────
	// One pipeline, two Dolibarr documents. The supplier proposal needs its own module
	// and its own permission, and Dolibarr keeps no field for the supplier's document
	// number there, so that number travels in ref_ext.
	$document_type = isset($params['document_type']) ? strtolower(trim((string) $params['document_type'])) : '';
	$is_proposal = in_array($document_type, array('supplier_proposal', 'proposal', 'presupuesto'), true);
	if ($is_proposal) {
		if (!easyocrProposalModuleEnabled()) {
			$msg = is_object($langs) ? $langs->trans('EasyOcrErrorProposalModuleOff') : 'The supplier proposals module is not enabled';
			$releaseLocks();
			return ['status' => 'error', 'message' => $msg];
		}
		if (!easyocrCheckRight($userObj, 'supplier_proposal', 'creer')) {
			$msg = is_object($langs) ? $langs->trans('EasyOcrErrorProposalNoPermission') : 'No permission to create supplier proposals';
			$releaseLocks();
			return ['status' => 'error', 'message' => $msg];
		}

		// Same document from the same supplier = same proposal. The supplier's number is
		// kept in ref_ext, which is the only field a proposal has for a foreign reference.
		if ($ref_supplier !== '') {
			$sql_dup_p = "SELECT rowid, ref FROM " . MAIN_DB_PREFIX . "supplier_proposal";
			$sql_dup_p .= " WHERE fk_soc = " . ((int) $fk_soc);
			$sql_dup_p .= " AND ref_ext = '" . $db->escape(dol_trunc($ref_supplier, 250, 'right', 'UTF-8', 1)) . "'";
			$sql_dup_p .= " AND entity IN (" . getEntity('supplier_proposal') . ")";
			$resql_dup_p = $db->query($sql_dup_p);
			if ($resql_dup_p && $db->num_rows($resql_dup_p) > 0) {
				$existingProposal = $db->fetch_object($resql_dup_p);
				$msg = is_object($langs) ? $langs->trans('EasyOcrDuplicateRefSupplier', $ref_supplier, $existingProposal->ref) : 'Duplicate ref_supplier: ' . $ref_supplier . ' (existing: ' . $existingProposal->ref . ')';
				dol_syslog('EasyOCR-CREATE: DUPLICATE proposal ref_ext=' . $ref_supplier . ' for fk_soc=' . $fk_soc . ' => existing id=' . $existingProposal->rowid, LOG_WARNING);
				$releaseLocks();
				return [
					'status' => 'repeat',
					'message' => $msg,
					'existing_id' => $existingProposal->rowid,
					'existing_ref' => $existingProposal->ref,
					'existing_ref_supplier' => $ref_supplier,
					'document_type' => 'supplier_proposal',
					'supplier_id' => $fk_soc,
				];
			}
		}
	}

	// A supplier proposal cannot be paid and its totals are the sum of its lines: the
	// gap between the printed totals and the lines is reported, not forced.
	$totalsWarnings = easyocrCheckTotalsConsistency(
		$items,
		array('total_ht' => $total_ht, 'total_tva' => $total_tva)
	);
	foreach ($totalsWarnings as $tw) {
		$reviewAdd('lines_mismatch', is_object($langs) ? $langs->transnoentities('EasyOcrTotalsMismatchNote', $tw['field'], price($tw['computed']), price($tw['expected'])) : 'Mismatch on ' . $tw['field'] . ': lines ' . $tw['computed'] . ', document ' . $tw['expected']);
	}
	// The raw VAT string, not $total_tva: that one falls back to total - base when the
	// VAT was not read, which would make the check pass by construction.
	$headerWarnings = easyocrCheckHeaderTotals(array(
		'total_ht'        => $total_ht_str,
		'total_tva'       => $total_tva_str,
		'total_ttc'       => $total_ttc_str,
		'total_localtax1' => $total_localtax1,
		'total_localtax2' => $total_localtax2,
	));
	foreach ($headerWarnings as $hw) {
		$reviewAdd('header_mismatch', is_object($langs) ? $langs->transnoentities('EasyOcrReviewHeaderTotals', price($hw['computed']), price($hw['expected'])) : 'Base + taxes (' . $hw['computed'] . ') does not match the document total (' . $hw['expected'] . ').');
		dol_syslog('EasyOCR-CREATE: HEADER TOTALS MISMATCH — base+taxes=' . $hw['computed'] . ', total=' . $hw['expected'], LOG_WARNING);
	}

	// ── Create invoice / supplier proposal ───────────────────────────────
	if ($is_proposal) {
		require_once DOL_DOCUMENT_ROOT . '/supplier_proposal/class/supplier_proposal.class.php';
		$facture = new SupplierProposal($db);
	} else {
		$facture = new FactureFournisseur($db);
	}
	$facture->socid = $fk_soc;
	// Foreign currency: the invoice is kept in it (amounts as printed plus the rate) when
	// multicurrency is on and the currency is declared there. Otherwise it is booked in
	// our currency and the printed amounts stay in the private note. Only invoices: the
	// supplier proposal ignores the rate it is given and takes the one of today from the
	// multicurrency table, so it is always converted.
	$fxNative = false;
	if ($fx['convert']) {
		$multicurrencyOn = function_exists('isModEnabled') ? isModEnabled('multicurrency') : !empty($conf->multicurrency->enabled);
		if (!$is_proposal && $multicurrencyOn) {
			require_once DOL_DOCUMENT_ROOT . '/multicurrency/class/multicurrency.class.php';
			$fxNative = (MultiCurrency::getIdFromCode($db, $fx['code']) > 0);
		}
		$fxNotes[] = easyocrFxNote($fx, array('total_ht' => $total_ht, 'total_tva' => $total_tva, 'total_ttc' => $total_ttc), $langs);
		if (!$fxNative) {
			// Why it was converted: a proposal always is; an invoice because multicurrency is
			// off, or because that currency is not declared in it
			if ($is_proposal) {
				$fxWhy = is_object($langs) ? $langs->transnoentities('EasyOcrFxProposalConverted', $fx['code'], $fx['main']) : '';
			} elseif ($multicurrencyOn) {
				$fxWhy = is_object($langs) ? $langs->transnoentities('EasyOcrFxNotInMulticurrency', $fx['code'], $fx['main']) : '';
			} else {
				$fxWhy = is_object($langs) ? $langs->transnoentities('EasyOcrFxMulticurrencyOffNote', $fx['main']) : '';
			}
			$fxNotes[] = $fxWhy !== '' ? $fxWhy : 'Booked in ' . $fx['main'] . ': the amounts in ' . $fx['code'] . ' are only kept in this note.';
		}
	}
	$facture->multicurrency_code = $fxNative ? $fx['code'] : $conf->currency;
	if ($fxNative) {
		// Given explicitly, create() keeps it instead of reading the multicurrency table
		$facture->multicurrency_tx = $fx['tx'];
	}
	$facture->date = dol_mktime(
		12, 0, 0,
		date('m', strtotime($datef_str)),
		date('d', strtotime($datef_str)),
		date('Y', strtotime($datef_str))
	);
	if ($project_id > 0) {
		$facture->fk_project = $project_id;
	}

	if ($is_proposal) {
		// The supplier's own number has no column in a supplier proposal: ref_ext is the
		// native field for a reference that comes from outside Dolibarr.
		if ($ref_supplier !== '') {
			$facture->ref_ext = dol_trunc($ref_supplier, 250);
		}
		$noteLines = array();
		if ($ref_supplier !== '') {
			$noteLines[] = $langs->trans('EasyOcrProposalSupplierRef', $ref_supplier);
		}
		$noteLines[] = $langs->trans('EasyOcrProposalSupplierDate', dol_print_date($facture->date, 'day'));
		$validUntil = isset($params['valid_until']) ? trim((string) $params['valid_until']) : '';
		if ($validUntil !== '') {
			$noteLines[] = $langs->trans('EasyOcrProposalValidUntil', $validUntil);
		}
		foreach ($fxNotes as $fn) {
			$noteLines[] = $fn;
		}
		// The review list already carries the line/total mismatches
		foreach ($reviewNotes as $rn) {
			$noteLines[] = $rn;
		}
		$facture->note_private = (!empty($notes) ? $notes . "\n" : '') . implode("\n", $noteLines);
	} else {
		$facture->ref_supplier = $ref_supplier;
		$facture->type = (!empty($invoice_type) && in_array((int) $invoice_type, [0, 2, 3, 5])) ? (int) $invoice_type : 0;
		$facture->special_code = 0;
		$facture->import_key = $import_key;

		if ($supplier_payment_mode > 0) {
			$facture->mode_reglement_id = $supplier_payment_mode;
		}
		if ($supplier_payment_cond > 0) {
			$facture->cond_reglement_id = $supplier_payment_cond;
		}
		$noteParts = array();
		if (!empty($notes)) {
			$noteParts[] = $notes;
		}
		if (!empty($fxNotes)) {
			$noteParts[] = implode("\n", $fxNotes);
		}
		if (!empty($reviewNotes)) {
			$noteParts[] = (is_object($langs) ? $langs->transnoentities('EasyOcrReviewHeader') : 'EasyOCR — to review:') . "\n- " . implode("\n- ", $reviewNotes);
		}
		if (!empty($noteParts)) {
			$facture->note_private = implode("\n\n", $noteParts);
		}
		if (!empty($date_echeance_str)) {
			$date_ech = easyocrParseDate($date_echeance_str);
			$facture->date_echeance = dol_mktime(
				12, 0, 0,
				date('m', strtotime($date_ech)),
				date('d', strtotime($date_ech)),
				date('Y', strtotime($date_ech))
			);
		}
	}

	dol_syslog('EasyOCR-CREATE: Creating ' . ($is_proposal ? 'supplier proposal' : 'invoice') . ' — socid=' . $facture->socid . ', ref_supplier=' . $ref_supplier . ', date=' . date('Y-m-d', $facture->date), LOG_INFO);
	$newId = $facture->create($userObj);
	if ($newId <= 0) {
		$msg = is_object($langs) ? $langs->trans($is_proposal ? 'EasyOcrErrorCreatingProposal' : 'EasyOcrErrorCreatingInvoice') : 'Error creating document';
		dol_syslog('EasyOCR-CREATE: ERROR creating document: ' . $facture->error . ' | errors: ' . implode(', ', $facture->errors ?? []), LOG_ERR);
		// A supplier created a moment ago only for this document would stay behind with
		// nothing attached, and the next attempt would find it as an unconfirmed match
		if ($supplier_created && $fk_soc > 0) {
			$orphan = new Societe($db);
			if ($orphan->fetch($fk_soc) > 0 && $orphan->delete($fk_soc, $userObj) > 0) {
				easyocrSupplierKeyDelete($db, $fk_soc);
				dol_syslog('EasyOCR-CREATE: removed the supplier ' . $fk_soc . ' created for the failed document', LOG_INFO);
			}
		}
		$releaseLocks();
		return ['status' => 'error', 'message' => $msg . ': ' . $facture->error];
	}
	dol_syslog('EasyOCR-CREATE: Document created OK — id=' . $newId, LOG_INFO);
	if ($pendingSupplierUpgrade > 0) {
		easyocrUpgradeToSupplier($pendingSupplierUpgrade);
	}

	// Set import_key and journal code (invoice only: the proposal table has neither)
	if (!$is_proposal) {
		// journal_code is not written: facture_fourn.fk_account is the BANK account, and the
		// journal row id stored there pointed the invoice at whatever bank had that id
		$sql_upd = "UPDATE " . MAIN_DB_PREFIX . "facture_fourn SET import_key = '" . $db->escape($import_key) . "'";
		$sql_upd .= " WHERE rowid = " . ((int) $newId);
		if (!$db->query($sql_upd)) {
			// Not fatal, but it used to fail silently and lose the origin tag
			dol_syslog('EasyOCR-CREATE: could not set import_key/journal — ' . $db->lasterror(), LOG_WARNING);
		}
	} elseif ($ref_supplier !== '') {
		// SupplierProposal::create() does not insert ref_ext even though the column exists,
		// so the supplier's number has to be written afterwards. It is the key the
		// duplicate check reads.
		$sql_upd_ref = "UPDATE " . MAIN_DB_PREFIX . "supplier_proposal SET ref_ext = '" . $db->escape(dol_trunc($ref_supplier, 250, 'right', 'UTF-8', 1)) . "' WHERE rowid = " . ((int) $newId);
		if (!$db->query($sql_upd_ref)) {
			dol_syslog('EasyOCR-CREATE: could not set ref_ext on the proposal — ' . $db->lasterror(), LOG_WARNING);
		}
	}

	// ── Add lines — full tax support (IVA/TVA, RE, IRPF) + product matching ─
	$lineErrors = array();
	if (!empty($items)) {
		$lineIndex = 0;
		foreach ($items as $item) {
			$lineIndex++;
			$desc = !empty($item['description']) ? $item['description'] : 'Línea';
			// easyocrParseNumber, not floatval: a hand-edited "3,5" would become 3
			$qty = !empty($item['quantity']) ? easyocrParseNumber($item['quantity']) : 1;
			if ($qty == 0) {
				$qty = 1;
			}
			$unit_price = isset($item['unit_price']) && $item['unit_price'] !== '' ? easyocrParseNumber($item['unit_price']) : 0;
			// Discount cascade: explicit % -> absolute amount -> implicit gap between
			// qty*unit_price and net_amount. Resolved against the unit price as printed
			// on the document, before any reconstruction below.
			$discount = easyocrResolveLineDiscount($item, $qty, $unit_price);
			$itemType = isset($item['item_type']) ? strtolower(trim($item['item_type'])) : '';
			// Réf. produit fournisseur (CODE OCR): capturar SIEMPRE, antes del gate de producto,
			// para conservarla también en líneas service/discount/surcharge/other. Se persiste abajo en addline().
			$lineRef = isset($item['code']) ? trim((string) $item['code']) : '';

			// Tax handling — parse IVA rate from AI data
			$tva_rate = 0;
			if (!empty($item['taxes']) && is_array($item['taxes'])) {
				foreach ($item['taxes'] as $tax) {
					$taxType = strtolower($tax['tax_type'] ?? '');
					$taxRate = floatval($tax['tax_rate'] ?? 0);
					if (in_array($taxType, ['tva', 'iva', 'vat'])) {
						$tva_rate = $taxRate;
					}
				}
			}

			// Fallback: flat tax_rate field
			if ($tva_rate == 0 && !empty($item['tax_rate'])) {
				$tva_rate = floatval($item['tax_rate']);
			}
			// Final fallback: default tax rate
			if ($tva_rate == 0 && $default_tax_rate > 0) {
				$tva_rate = $default_tax_rate;
				dol_syslog("EasyOCR: Line #$lineIndex using default_tax_rate=$default_tax_rate (line had empty taxes)", LOG_DEBUG);
			}

			// Resolve localtax from Dolibarr tax tables (RE / IRPF based on fiscal regime)
			$localtax1_rate = get_localtax($tva_rate, 1, $mysoc, $socTmp);
			$localtax2_rate = get_localtax($tva_rate, 2, $mysoc, $socTmp);

			// Reconstruct the gross unit price when the document did not print one
			$unit_price = easyocrResolveLineUnitPrice($item, $qty, $discount, $unit_price);
			// Everything above works on the printed amounts; from here on, our currency.
			// Not rounded: when the invoice keeps the currency, the core gets the printed
			// price back from it (pu x rate)
			$unit_price = $unit_price * $fxFactor;

			// Product matching — skip for discount/surcharge/other types.
			// The OCR "code" is the SUPPLIER's article reference, so fk_product is resolved in order:
			//   1) supplier ref (product_fournisseur_price.ref_fourn) for this supplier -> links the EXISTING product
			//   2) internal product ref / barcode                                       -> in case the code is the internal ref
			//   3) auto-create product                                                  -> opt-in only (EASYOCR_AI_AUTOCREATE_PRODUCT), OFF by default
			$fk_product = 0;
			$skipProductMatch = in_array($itemType, ['discount', 'surcharge', 'other', '']);

			// A product picked by hand in the review screen wins over any lookup:
			// the user has seen the document and the match, we have not.
			if (!empty($item['fk_product']) && (int) $item['fk_product'] > 0) {
				$explicitProductId = (int) $item['fk_product'];
				$sqlChk = "SELECT rowid FROM " . MAIN_DB_PREFIX . "product";
				$sqlChk .= " WHERE rowid = " . $explicitProductId;
				$sqlChk .= " AND entity IN (" . getEntity('product') . ") LIMIT 1";
				$resChk = $db->query($sqlChk);
				if ($resChk && $db->num_rows($resChk) > 0) {
					$fk_product = $explicitProductId;
					$skipProductMatch = true;
					dol_syslog("EasyOCR: line #$lineIndex uses user-selected fk_product=$fk_product", LOG_DEBUG);
				} else {
					dol_syslog("EasyOCR: line #$lineIndex ignored out-of-entity fk_product=$explicitProductId", LOG_WARNING);
				}
			}

			if (!$skipProductMatch && $lineRef !== '') {
				// 1) PRIMARY: supplier reference (ref_fourn) registered for this supplier
				$sqlPfp = "SELECT fk_product FROM " . MAIN_DB_PREFIX . "product_fournisseur_price";
				$sqlPfp .= " WHERE fk_soc = " . ((int) $fk_soc);
				$sqlPfp .= " AND ref_fourn = '" . $db->escape($lineRef) . "'";
				$sqlPfp .= " AND entity IN (" . getEntity('product') . ") LIMIT 1";
				$resPfp = $db->query($sqlPfp);
				if ($resPfp && $db->num_rows($resPfp) > 0) {
					$fk_product = (int) $db->fetch_object($resPfp)->fk_product;
					dol_syslog("EasyOCR: line #$lineIndex matched fk_product=$fk_product by ref_fourn='$lineRef' (fk_soc=$fk_soc)", LOG_DEBUG);
				}

				// 2) FALLBACK: internal product ref / barcode (code may be the internal ref)
				if ($fk_product == 0) {
					$sqlProd = "SELECT rowid FROM " . MAIN_DB_PREFIX . "product";
					$sqlProd .= " WHERE (ref = '" . $db->escape($lineRef) . "'";
					$sqlProd .= " OR barcode = '" . $db->escape($lineRef) . "')";
					$sqlProd .= " AND entity IN (" . getEntity('product') . ") LIMIT 1";
					$resProd = $db->query($sqlProd);
					if ($resProd && $db->num_rows($resProd) > 0) {
						$fk_product = (int) $db->fetch_object($resProd)->rowid;
					}
				}

				// 3) AUTO-CREATE (opt-in, OFF by default): only when no existing product matched
				if ($fk_product == 0 && !empty($conf->global->EASYOCR_AI_AUTOCREATE_PRODUCT)) {
					$newProduct = new Product($db);
					$newProduct->ref = $lineRef;
					$newProduct->label = $desc;
					$newProduct->status = 1;        // On sale
					$newProduct->status_buy = 1;     // On purchase
					$newProduct->type = 0;           // Product
					if (in_array($itemType, ['service', 'shipping', 'fee'])) {
						$newProduct->type = 1;       // Service
					}
					$newProduct->price = abs($unit_price);
					$newProduct->price_base_type = 'HT';
					$newProduct->tva_tx = $tva_rate;
					$newProduct->localtax1_tx = $localtax1_rate;
					$newProduct->localtax2_tx = $localtax2_rate;
					$prodId = $newProduct->create($userObj);
					if ($prodId > 0) {
						$fk_product = $prodId;
					} else {
						dol_syslog("EasyOCR: product auto-create failed for code='$lineRef' (line #$lineIndex): " . $newProduct->error, LOG_WARNING);
					}
				}
			}

			// Determine line type: 0=product, 1=service
			$line_type = 0;
			if (in_array($itemType, ['service', 'shipping', 'fee', 'surcharge', 'discount'])) {
				$line_type = 1;
			}

			dol_syslog("EasyOCR addline #$lineIndex: ref=$lineRef, desc=$desc, pu=$unit_price, tva=$tva_rate, ltx1=$localtax1_rate, ltx2=$localtax2_rate, qty=$qty, fk_prod=$fk_product, disc=$discount, type=$line_type", LOG_DEBUG);

			$addLineResult = easyocrAddDocumentLine($facture, $is_proposal, array(
				'desc'       => $desc,
				'pu'         => $unit_price,
				'qty'        => $qty,
				'txtva'      => $tva_rate,
				'tx1'        => $localtax1_rate,
				'tx2'        => $localtax2_rate,
				'fk_product' => $fk_product,
				'remise'     => $discount,
				'type'       => $line_type,
				'ref'        => $lineRef,
			));

			if ($addLineResult < 0) {
				dol_syslog("EasyOCR addline #$lineIndex FAILED: " . $facture->error, LOG_ERR);
				$lineErrors[] = "Line $lineIndex ($desc): " . $facture->error;
				// The header totals are forced below, so the invoice would look right while a
				// line is missing: never validated or paid like that
				$reviewAdd('line_failed', is_object($langs) ? $langs->transnoentities('EasyOcrReviewLineFailed', $lineIndex, $desc) : 'Line ' . $lineIndex . ' (' . $desc . ') could not be added: the invoice is missing it.');
			}
		}
	} else {
		// Fallback: single line with totals
		$tva_tx = easyocrCalcTaxRate($total_ht, $total_tva);
		$localtax1_tx = get_localtax($tva_tx, 1, $mysoc, $socTmp);
		$localtax2_tx = get_localtax($tva_tx, 2, $mysoc, $socTmp);
		// A template may give the line its own text (the description it extracted)
		$lineDesc = (isset($params['line_desc']) && trim((string) $params['line_desc']) !== '') ? (string) $params['line_desc'] : (is_object($langs) ? $langs->trans('EasyOcrInvoiceLineDesc') : 'Invoice total');
		$singleLineResult = easyocrAddDocumentLine($facture, $is_proposal, array(
			'desc'      => $lineDesc,
			'pu'        => $total_ht * $fxFactor,
			'qty'       => 1,
			'txtva'     => $tva_tx,
			'tx1'       => $localtax1_tx,
			'tx2'       => $localtax2_tx,
		));
		if ($singleLineResult < 0) {
			dol_syslog('EasyOCR single line FAILED: ' . $facture->error, LOG_ERR);
			$lineErrors[] = 'Line 1 (' . $lineDesc . '): ' . $facture->error;
			$reviewAdd('line_failed', is_object($langs) ? $langs->transnoentities('EasyOcrReviewLineFailed', 1, $lineDesc) : 'Line 1 (' . $lineDesc . ') could not be added: the invoice is missing it.');
		}
	}

	// ── Override totals with OCR values (before validation) ──────────────
	// Invoice only: a supplier proposal keeps the sum of its own lines, so a misread
	// line stays visible instead of being hidden under the printed total.
	$ocr_total_ht  = $total_ht;
	$ocr_total_tva = $total_tva;
	$ocr_total_ttc = $total_ttc;
	$ocr_localtax1 = easyocrParseNumber($total_localtax1);
	$ocr_localtax2 = easyocrParseNumber($total_localtax2);

	if (!$is_proposal && abs((float) $ocr_total_ttc) < 0.005 && abs((float) $ocr_total_ht) < 0.005) {
		// No total was read (or the service renamed the field): forcing 0 over real lines
		// would hide them. The lines' own sum stays, and someone looks at it.
		$reviewAdd('totals_missing', is_object($langs) ? $langs->transnoentities('EasyOcrReviewTotalsMissing') : 'The document totals were not read: the invoice keeps the sum of its lines. Check it against the document.');
		easyocrAppendPrivateNote($facture, 'facture_fourn', end($reviewNotes));
	} elseif (!$is_proposal) {
		// Printed amounts converted one by one, as a person converting the document would.
		// Without a conversion they go through untouched, as before.
		$toOurs = function ($v) use ($fx, $fxFactor) {
			return $fx['convert'] ? round((float) $v * $fxFactor, 2) : (float) $v;
		};
		$sql_totals = "UPDATE " . MAIN_DB_PREFIX . "facture_fourn SET";
		$sql_totals .= " total_ht = " . $toOurs($ocr_total_ht);
		$sql_totals .= ", tva = " . $toOurs($ocr_total_tva);
		$sql_totals .= ", total_ttc = " . $toOurs($ocr_total_ttc);
		if ($ocr_localtax1 != 0) {
			$sql_totals .= ", localtax1 = " . $toOurs($ocr_localtax1);
		}
		if ($ocr_localtax2 != 0) {
			// Withholding: negative on an invoice, positive on a credit note
			$sql_totals .= ", localtax2 = " . $toOurs(abs($ocr_localtax2) * ((float) $ocr_total_ht < 0 ? 1 : -1));
		}
		if ($fxNative) {
			// The document's own totals, in its currency: what the payment is made against
			$sql_totals .= ", multicurrency_total_ht = " . round((float) $ocr_total_ht, 2);
			$sql_totals .= ", multicurrency_total_tva = " . round((float) $ocr_total_tva, 2);
			$sql_totals .= ", multicurrency_total_ttc = " . round((float) $ocr_total_ttc, 2);
		}
		$sql_totals .= " WHERE rowid = " . ((int) $newId);
		if (!$db->query($sql_totals)) {
			dol_syslog('EasyOCR-CREATE: could not set the document totals — ' . $db->lasterror(), LOG_ERR);
		}

		dol_syslog("EasyOCR: Updated invoice totals - HT: $ocr_total_ht, TVA: $ocr_total_tva, TTC: $ocr_total_ttc, LTX1: $ocr_localtax1, LTX2: $ocr_localtax2", LOG_DEBUG);
	}

	// ── Validate or leave as draft ───────────────────────────────────────
	$ref = '(PROV' . $newId . ')';
	if (empty($invoice_status)) {
		$invoice_status = !empty($conf->global->EASYOCR_INVOICE_DRAFT) ? 'draft' : 'validated';
	}
	// Unattended and something to review: never validate (or pay) on a guess
	$forcedDraft = false;
	if (easyocrShouldForceDraft($draft_on_review, $reviewCodes, $invoice_status)) {
		$invoice_status = 'draft';
		$forcedDraft = true;
		dol_syslog('EasyOCR-CREATE: kept as DRAFT for review — ' . implode(',', array_unique($reviewCodes)), LOG_WARNING);
	}
	dol_syslog('EasyOCR-CREATE: Document status target=' . $invoice_status . ', EASYOCR_INVOICE_DRAFT=' . ($conf->global->EASYOCR_INVOICE_DRAFT ?? 'NOT_SET'), LOG_INFO);
	if ($invoice_status !== 'draft') {
		// A supplier proposal is validated with valid(), not with validate()
		$result = $is_proposal ? $facture->valid($userObj) : $facture->validate($userObj);
		if ($result <= 0) {
			$msg = is_object($langs) ? $langs->trans('EasyOcrErrorValidating') : 'Error validating';
			$errMsg = $msg . ': ' . $facture->error;
			if (!empty($lineErrors)) {
				$errMsg .= ' | Line errors: ' . implode('; ', $lineErrors);
			}
			dol_syslog('EasyOCR-CREATE: ERROR validating: ' . $errMsg, LOG_ERR);
			// The document exists: it stays a draft with the reason, attached to its PDF,
			// instead of an error with no id that leaves an orphan draft behind
			$reviewAdd('validate_failed', is_object($langs) ? $langs->transnoentities('EasyOcrReviewValidateFailed', $facture->error) : 'It could not be validated (' . $facture->error . '): it is left as a draft.');
			easyocrAppendPrivateNote($facture, $is_proposal ? 'supplier_proposal' : 'facture_fourn', end($reviewNotes));
			$invoice_status = 'draft';
			$forcedDraft = true;
			$facture->fetch($newId);
		} else {
			$facture->fetch($newId);
			$ref = $facture->ref;
		}
	} else {
		$facture->fetch($newId);
	}

	// ── Attach PDF to the document ───────────────────────────────────────
	if (!empty($file_tmp_path) && file_exists($file_tmp_path)) {
		$ref_clean = dol_sanitizeFileName($ref);
		$destDir = easyocrDocumentDir($facture, $is_proposal, $ref_clean);
		// ECM keeps the path relative to the data root, entity folder included
		$reldir = ltrim(preg_replace('/^' . preg_quote(DOL_DATA_ROOT, '/') . '/', '', $destDir), '/\\');

		if (!@is_dir($destDir)) {
			@mkdir($destDir, 0755, true); // Native mkdir avoids dol_mkdir open_basedir issue
		}

		$fileName = easyocrSafeAttachmentName($file_name);
		// Only prefix with ref when invoice is validated (clean ref).
		// Draft refs like (PROVx) contain parentheses that cause URL issues
		// and Dolibarr renames files starting with the old ref on validation anyway.
		if ($invoice_status !== 'draft') {
			$destFileName = $ref_clean . '-' . $fileName;
		} else {
			$destFileName = $fileName;
		}
		$destFullPath = $destDir . '/' . $destFileName;

		// A file uploaded in this request goes through Dolibarr's upload checks (antivirus
		// when configured); otherwise dol_move, and copy() as fallback for webhook / CLI
		if (is_uploaded_file($file_tmp_path)) {
			// No fallback here: a file the antivirus refused must not get in another way
			// Success is exactly 1: an antivirus refusal comes back as an 'Error...' string,
			// which PHP 8 compares as greater than 0
			$moveResult = dol_move_uploaded_file($file_tmp_path, $destFullPath, 1, 0, 0, 1, 'file');
			$fileMoved = ($moveResult === 1 || $moveResult === true);
			if (!$fileMoved) {
				dol_syslog('EasyOCR-CREATE: the uploaded file was refused (' . $destFileName . ')', LOG_WARNING);
			}
		} else {
			$fileMoved = @dol_move($file_tmp_path, $destFullPath, 0, 1, 0, 0);
			if (!$fileMoved) {
				$fileMoved = @copy($file_tmp_path, $destFullPath);
			}
		}
		if ($fileMoved) {
			$ecmfile = new EcmFiles($db);
			$ecmfile->filepath = $reldir;
			$ecmfile->filename = $destFileName;
			$ecmfile->fullpath_orig = $fileName;
			$ecmfile->gen_or_uploaded = 'uploaded';
			$ecmfile->src_object_type = $is_proposal ? 'supplier_proposal' : 'supplier_invoice';
			$ecmfile->src_object_id = $newId;
			$ecmfile->fk_user_c = $userObj->id;
			$ecmfile->create($userObj);
		}
	}

	// ── Create payment (invoice only: a proposal has nothing to pay) ─────
	// No explicit bank account: reuse the one this supplier's recent invoices
	// were paid into, so the webhook does not need it configured up front.
	if (!$is_proposal && $create_payment == '1' && $payment_bank_id <= 0 && $supplier_payment_account > 0) {
		$payment_bank_id = $supplier_payment_account;
		dol_syslog('EasyOCR-CREATE: payment_bank_id defaulted to ' . $payment_bank_id . ' from supplier payment history', LOG_INFO);
	}
	$paymentError = '';
	if (!$is_proposal && $create_payment == '1' && $payment_bank_id > 0 && $invoice_status !== 'draft') {
		$paymentError = easyocrPaySupplierInvoice($facture, $userObj, $payment_bank_id, $payment_type_id > 0 ? $payment_type_id : 6, $ref_supplier);
	}

	// ── Release advisory lock ────────────────────────────────────────────
	$releaseLocks();

	// ── Totals consistency ───────────────────────────────────────────────
	// On an invoice the document totals are forced by SQL, so a misread line stays
	// hidden: Dolibarr would show correct totals over incorrect lines. Both documents
	// report the gap (the proposal also carries it in its private note).
	foreach ($totalsWarnings as $tw) {
		dol_syslog('EasyOCR-CREATE: TOTALS MISMATCH on ' . $ref . ' — ' . $tw['field'] . ': lines=' . $tw['computed'] . ', document=' . $tw['expected'] . ', diff=' . $tw['diff'], LOG_WARNING);
	}

	// ── Return result ────────────────────────────────────────────────────
	dol_syslog('EasyOCR-CREATE: SUCCESS — id=' . $newId . ', ref=' . $ref . ', fk_soc=' . $fk_soc . ', draft=' . ($invoice_status === 'draft' ? 'YES' : 'NO') . ', line_errors=' . count($lineErrors) . ', totals_warnings=' . count($totalsWarnings), LOG_INFO);
	return [
		'status'           => 'ok',
		'id'               => $newId,
		'ref'              => $ref,
		'document_type'    => $is_proposal ? 'supplier_proposal' : 'supplier_invoice',
		'supplier_id'      => $fk_soc,
		'supplier_created' => $supplier_created,
		'supplier_name'    => $supplier_created_name,
		'is_draft'         => ($invoice_status === 'draft'),
		'line_errors'      => $lineErrors,
		'totals_warnings'  => $totalsWarnings,
		'header_warnings'  => $headerWarnings,
		'review_codes'     => array_values(array_unique($reviewCodes)),
		'review_notes'     => $reviewNotes,
		'forced_draft'     => $forcedDraft,
		'payment_error'    => $paymentError,
		// Conversion applied, if any: native = the invoice is kept in that currency
		'fx'               => $fx['convert'] ? array('currency' => $fx['code'], 'tx' => $fx['tx'], 'source' => $fx['source'], 'rate_date' => $fx['rate_date'], 'native' => $fxNative) : null,
		'fx_notes'         => $fxNotes,
		// Aliases for webhook compatibility
		'invoice_id'       => $newId,
		'invoice_ref'      => $ref,
	];
}

/**
 * Create a Dolibarr expense report (nota de gastos) from OCR/AI structured data.
 *
 * Mirror of easyocrCreateInvoiceFromOCR() but targeting the native ExpenseReport
 * object — the correct model when an EMPLOYEE pays a receipt out of pocket and
 * expects reimbursement. Used by the mobile scan-expense view (AI-only feature).
 *
 * The receipt is a single line: qty=1 with the paid total as unit price. Dolibarr's
 * addline() uses a TTC base, so it derives HT/VAT internally from total + rate.
 *
 * Expected $params (receipt-oriented subset):
 *   - datef            string Ticket date (Y-m-d or flexible); defaults to today
 *   - total_ttc        string Total paid (TTC) — the line unit price
 *   - vat_rate         float  VAT rate for the line (0 if unknown)
 *   - merchant         string Merchant name / description (line comment)
 *   - fk_c_type_fees   int    Expense type (dictionary c_type_fees); 0 if unknown
 *   - project_id       int    Project to link the line to (optional)
 *   - validate         bool   Validate the report after creation (else left Draft)
 *   - file_tmp_path    string Temp path of the receipt photo
 *   - file_name        string Original filename of the photo
 * @param  array      $params
 * @param  User|null  $userObj  The employee the expense is for (defaults to logged user)
 * @return array                status, id, ref, is_draft, expense_id, expense_ref
 */
function easyocrCreateExpenseFromOCR($params, $userObj = null)
{
	global $db, $conf, $langs, $user;

	if (empty($db) && !empty($GLOBALS['db'])) $db = $GLOBALS['db'];
	if (empty($db) || !is_object($db)) {
		return ['status' => 'error', 'message' => 'Database connection not available ($db is null)'];
	}
	if (empty($userObj) || !is_object($userObj)) {
		$userObj = (isset($user) && is_object($user) && !empty($user->id)) ? $user : null;
	}
	if (empty($userObj) || empty($userObj->id)) {
		return ['status' => 'error', 'message' => 'No user context for expense report'];
	}
	if (empty($conf->expensereport->enabled)) {
		return ['status' => 'error', 'message' => 'ExpenseReport module not enabled'];
	}

	require_once DOL_DOCUMENT_ROOT . '/expensereport/class/expensereport.class.php';
	require_once DOL_DOCUMENT_ROOT . '/ecm/class/ecmfiles.class.php';

	// ExpenseReportLine::addline() uses the global $mysoc as the "seller" for the VAT
	// calc. In the AJAX context $mysoc can be empty → PHP "Creating default object from
	// empty value" warning that also pollutes the JSON response. Ensure it's a real object.
	global $mysoc;
	if (empty($mysoc) || !is_object($mysoc)) {
		require_once DOL_DOCUMENT_ROOT . '/societe/class/societe.class.php';
		$mysoc = new Societe($db);
		$mysoc->setMysoc($conf);
	}

	// ── Parse inputs with the shared helpers ─────────────────────────────
	$datef_str  = isset($params['datef']) ? trim($params['datef']) : '';
	$dateParsed = !empty($datef_str) ? easyocrParseDate($datef_str) : date('Y-m-d');
	$ticketTs   = dol_mktime(12, 0, 0, (int) date('m', strtotime($dateParsed)), (int) date('d', strtotime($dateParsed)), (int) date('Y', strtotime($dateParsed)));

	$total_ttc  = isset($params['total_ttc']) ? easyocrParseNumber($params['total_ttc']) : 0;
	$vat_rate   = isset($params['vat_rate']) ? (float) $params['vat_rate'] : 0;
	$merchant   = isset($params['merchant']) ? trim($params['merchant']) : '';
	$comments   = $merchant !== '' ? $merchant : (is_object($langs) ? $langs->trans('EasyOcrExpenseDefaultComment') : 'Gasto');
	$fk_type    = isset($params['fk_c_type_fees']) ? (int) $params['fk_c_type_fees'] : 0;
	$project_id = isset($params['project_id']) ? (int) $params['project_id'] : 0;
	$doValidate = !empty($params['validate']);

	if ($total_ttc <= 0) {
		return ['status' => 'error', 'message' => 'Invalid or missing total amount'];
	}

	$db->begin();

	$expense = new ExpenseReport($db);
	$expense->fk_user_author = $userObj->id;   // the employee the report is FOR (see class note)
	$expense->date_debut     = $ticketTs;
	$expense->date_fin       = $ticketTs;
	$expense->note_private   = 'EasyOCR scan-expense' . ($merchant !== '' ? ' — ' . $merchant : '');

	$newId = $expense->create($userObj);
	if ($newId <= 0) {
		$db->rollback();
		return ['status' => 'error', 'message' => 'Error creating expense report: ' . $expense->error];
	}
	// addline() requires the in-memory status to be DRAFT (create() leaves it unset)
	$expense->status = ExpenseReport::STATUS_DRAFT;

	// ── Attach the receipt photo (ECM) and link it to the line ───────────
	$fk_ecm_files  = 0;
	$file_tmp_path = isset($params['file_tmp_path']) ? $params['file_tmp_path'] : '';
	$file_name     = isset($params['file_name']) ? $params['file_name'] : '';
	if (!empty($file_tmp_path) && file_exists($file_tmp_path)) {
		$ref_clean = dol_sanitizeFileName($expense->ref);
		$reldir    = 'expensereport/' . $ref_clean;
		$destDir   = DOL_DATA_ROOT . '/' . $reldir;
		if (!@is_dir($destDir)) @mkdir($destDir, 0755, true); // native mkdir avoids open_basedir issue
		$fileName     = easyocrSafeAttachmentName($file_name !== '' ? $file_name : 'receipt.jpg');
		$destFullPath = $destDir . '/' . $fileName;
		$fileMoved = @dol_move($file_tmp_path, $destFullPath, 0, 1, 0, 0);
		if (!$fileMoved) $fileMoved = @copy($file_tmp_path, $destFullPath);
		if ($fileMoved) {
			$ecmfile = new EcmFiles($db);
			$ecmfile->filepath        = $reldir;
			$ecmfile->filename        = $fileName;
			$ecmfile->fullpath_orig   = $fileName;
			$ecmfile->gen_or_uploaded = 'uploaded';
			$ecmfile->src_object_type = 'expensereport';
			$ecmfile->src_object_id   = $newId;
			$ecmfile->fk_user_c       = $userObj->id;
			$resEcm = $ecmfile->create($userObj);
			if ($resEcm > 0) $fk_ecm_files = $ecmfile->id;
			else dol_syslog('EasyOCR-EXPENSE: ECM create failed: ' . $ecmfile->error, LOG_WARNING);
		}
	}

	// ── Add the single expense line (TTC base -> HT/VAT derived) ─────────
	$lineRes = $expense->addline(
		1,             // qty
		$total_ttc,    // unit price (addline uses a TTC base)
		$fk_type,      // fk_c_type_fees
		$vat_rate,     // vatrate
		$ticketTs,     // date
		$comments,     // comments
		$project_id,   // fk_project
		0,             // fk_c_exp_tax_cat
		0,             // type
		$fk_ecm_files  // fk_ecm_files (receipt photo)
	);
	if ($lineRes <= 0) {
		$db->rollback();
		return ['status' => 'error', 'message' => 'Error adding expense line: ' . $expense->error];
	}

	$db->commit();

	// ── Optionally validate (only if the setting allows it) ──────────────
	$isDraft = true;
	if ($doValidate) {
		$vres = $expense->setValidate($userObj);
		if ($vres > 0) {
			$isDraft = false;
		} else {
			dol_syslog('EasyOCR-EXPENSE: setValidate failed, left as draft: ' . $expense->error, LOG_WARNING);
		}
	}

	dol_syslog('EasyOCR-EXPENSE: created id=' . $newId . ', ref=' . $expense->ref . ', user=' . $userObj->id . ', ttc=' . $total_ttc . ', draft=' . ($isDraft ? 'YES' : 'NO'), LOG_INFO);

	return [
		'status'      => 'ok',
		'id'          => $newId,
		'ref'         => $expense->ref,
		'is_draft'    => $isDraft,
		'expense_id'  => $newId,
		'expense_ref' => $expense->ref,
	];
}

/**
 * Create a Dolibarr "various payment" (pago diverso) from OCR/AI data.
 *
 * Simplest target: a single bank movement without a third party. Chosen when the
 * company doesn't use the Expense Reports module. Weaker model on purpose: NO
 * employee/reimbursement link and NO VAT breakdown (a single amount out of a bank).
 *
 * Requires a configured bank account and payment mode (EASYOCR_EXPENSE_VARIOUS_*).
 * The receipt VAT is not split — the paid total is recorded as the outgoing amount.
 *
 * Expected $params: datef, total_ttc, merchant, project_id, file_tmp_path, file_name
 * @param  array      $params
 * @param  User|null  $userObj
 * @return array                status, id, ref, is_draft, ...
 */
function easyocrCreateVariousPaymentFromOCR($params, $userObj = null)
{
	global $db, $conf, $langs, $user;

	if (empty($db) && !empty($GLOBALS['db'])) $db = $GLOBALS['db'];
	if (empty($db) || !is_object($db)) {
		return ['status' => 'error', 'message' => 'Database connection not available ($db is null)'];
	}
	if (empty($userObj) || !is_object($userObj)) {
		$userObj = (isset($user) && is_object($user) && !empty($user->id)) ? $user : null;
	}
	if (empty($userObj) || empty($userObj->id)) {
		return ['status' => 'error', 'message' => 'No user context for various payment'];
	}

	require_once DOL_DOCUMENT_ROOT . '/compta/bank/class/paymentvarious.class.php';
	require_once DOL_DOCUMENT_ROOT . '/ecm/class/ecmfiles.class.php';

	$bankId   = !empty($conf->global->EASYOCR_EXPENSE_VARIOUS_BANK_ID) ? (int) $conf->global->EASYOCR_EXPENSE_VARIOUS_BANK_ID : 0;
	$payType  = !empty($conf->global->EASYOCR_EXPENSE_VARIOUS_PAYMENT_TYPE) ? (int) $conf->global->EASYOCR_EXPENSE_VARIOUS_PAYMENT_TYPE : 0;
	$acctCode = !empty($conf->global->EASYOCR_EXPENSE_VARIOUS_ACCOUNT) ? trim($conf->global->EASYOCR_EXPENSE_VARIOUS_ACCOUNT) : '';

	// With the Bank module on, create() requires a bank account + payment mode.
	if (isModEnabled('banque') && ($bankId <= 0 || $payType <= 0)) {
		return ['status' => 'error', 'message' => is_object($langs) ? $langs->trans('EasyOcrExpenseVariousNotConfigured') : 'Configure a bank account and payment mode for the various payment target'];
	}

	// Parse inputs with shared helpers
	$datef_str  = isset($params['datef']) ? trim($params['datef']) : '';
	$dateParsed = !empty($datef_str) ? easyocrParseDate($datef_str) : date('Y-m-d');
	$ticketTs   = dol_mktime(12, 0, 0, (int) date('m', strtotime($dateParsed)), (int) date('d', strtotime($dateParsed)), (int) date('Y', strtotime($dateParsed)));
	$total_ttc  = isset($params['total_ttc']) ? easyocrParseNumber($params['total_ttc']) : 0;
	$merchant   = isset($params['merchant']) ? trim($params['merchant']) : '';
	$project_id = isset($params['project_id']) ? (int) $params['project_id'] : 0;

	if ($total_ttc <= 0) {
		return ['status' => 'error', 'message' => 'Invalid or missing total amount'];
	}

	$label = 'EasyOCR' . ($merchant !== '' ? ' — ' . $merchant : ' — ' . (is_object($langs) ? $langs->trans('EasyOcrExpenseDefaultComment') : 'gasto'));

	$pv = new PaymentVarious($db);
	$pv->datep            = $ticketTs;
	$pv->datev            = $ticketTs;
	$pv->sens             = '0'; // 0 = money OUT of the bank (expense)
	$pv->amount           = $total_ttc;
	$pv->label            = $label;
	$pv->type_payment     = $payType;
	$pv->fk_account       = $bankId;
	$pv->accountid        = $bankId; // legacy alias used by create()
	$pv->accountancy_code = $acctCode;
	$pv->fk_project       = $project_id;
	$pv->fk_user_author   = $userObj->id;

	$newId = $pv->create($userObj);
	if ($newId <= 0) {
		return ['status' => 'error', 'message' => 'Error creating various payment: ' . $pv->error];
	}

	// Attach the receipt photo (best-effort). Various payments have no standard
	// document tab, but we store + ECM-link the file for traceability.
	$file_tmp_path = isset($params['file_tmp_path']) ? $params['file_tmp_path'] : '';
	$file_name     = isset($params['file_name']) ? $params['file_name'] : '';
	if (!empty($file_tmp_path) && file_exists($file_tmp_path)) {
		$reldir  = 'easyocr/expense_various/' . $newId;
		$destDir = DOL_DATA_ROOT . '/' . $reldir;
		if (!@is_dir($destDir)) @mkdir($destDir, 0755, true);
		$fileName     = easyocrSafeAttachmentName($file_name !== '' ? $file_name : 'receipt.jpg');
		$destFullPath = $destDir . '/' . $fileName;
		$moved = @dol_move($file_tmp_path, $destFullPath, 0, 1, 0, 0);
		if (!$moved) $moved = @copy($file_tmp_path, $destFullPath);
		if ($moved) {
			$ecmfile = new EcmFiles($db);
			$ecmfile->filepath        = $reldir;
			$ecmfile->filename        = $fileName;
			$ecmfile->fullpath_orig   = $fileName;
			$ecmfile->gen_or_uploaded = 'uploaded';
			$ecmfile->src_object_type = 'payment_various';
			$ecmfile->src_object_id   = $newId;
			$ecmfile->fk_user_c       = $userObj->id;
			$ecmfile->create($userObj);
		}
	}

	dol_syslog('EasyOCR-VARIOUS: created id=' . $newId . ', amount=' . $total_ttc . ', bank=' . $bankId . ', payType=' . $payType, LOG_INFO);

	return [
		'status'      => 'ok',
		'id'          => $newId,
		'ref'         => $pv->ref ?: $newId,
		'is_draft'    => false,
		'expense_id'  => $newId,
		'expense_ref' => $pv->ref ?: $newId,
	];
}


/**
 * Schema revision of this build.
 *
 * Bump it whenever a file is added to sql/ that has to reach installations already
 * running. Dolibarr executes sql/ only when the module is ENABLED: _load_tables() is
 * called from init(), and an installation updated by replacing files never runs it.
 * The table then does not exist and every call to the feature using it fails with a
 * "table doesn't exist", invisible to the user. Measured in production: the
 * anti-duplicate table was missing for weeks because the module had been updated by
 * files and never re-enabled, and every document processed in that time was registered
 * nowhere.
 */
define('EASYOCR_SCHEMA_REVISION', 4);

/**
 * Apply the SQL files shipped in sql/ when this installation has not applied them yet.
 *
 * Runs at most once per revision. The mark lives in llx_const, so once applied the
 * common case costs no query at all: constants are already loaded in $conf->global.
 *
 * @return bool     True when the schema is up to date (or was just repaired)
 */
function easyocrEnsureSchema()
{
	global $conf, $db;

	if (!is_object($db) || empty($conf->easyocr->enabled)) {
		return false;
	}
	if ((string) getDolGlobalString('EASYOCR_SCHEMA_REVISION') === (string) EASYOCR_SCHEMA_REVISION) {
		return true;
	}
	// Never inside someone else's transaction: the first include after an update may
	// come from a trigger, and DDL there would commit the core's work half done. The
	// next page load does it.
	if (easyocrDbInTransaction($db)) {
		return false;
	}
	// A file that keeps failing (a statement this database does not accept) is retried at
	// most once an hour, not on every request: each try reruns every .sql file
	$failMark = getDolGlobalString('EASYOCR_SCHEMA_FAILED');
	if (preg_match('/^'.preg_quote((string) EASYOCR_SCHEMA_REVISION, '/').'@(\d+)$/', $failMark, $fm) && (time() - (int) $fm[1]) < 3600) {
		return false;
	}

	// Mind the file name: in the repository (and in the ZIP, and on Linux) it is
	// modEasyocr.class.php, without the capital O. Windows checks it out capitalised,
	// but asking for it that way fails on a production server. PHP ignores case in the
	// CLASS name, never in the FILE name.
	$dir = dol_buildpath('/easyocr/sql/', 0);
	if (!is_dir($dir)) {
		return false;
	}

	dol_include_once('/core/lib/admin.lib.php');

	// Same criterion and same order as DolibarrModules::_load_tables(), which is protected
	// and cannot be called from here: first the tables and their changes, then the keys
	// (.key.sql). run_sql() tolerates the "already exists" of a half-applied schema, the
	// same way it does on module activation.
	$tables = array();
	$keys = array();
	foreach (array('', 'tables/', 'data/') as $subdir) {
		$found = glob($dir.$subdir.'llx_*.sql');
		if (!is_array($found)) {
			continue;
		}
		foreach ($found as $file) {
			if (preg_match('/\.key\.sql$/i', $file)) {
				$keys[] = $file;
			} else {
				$tables[] = $file;
			}
		}
	}
	if (empty($tables) && empty($keys)) {
		return false;
	}
	sort($tables);
	sort($keys);

	$errors = 0;
	foreach (array_merge($tables, $keys) as $file) {
		$result = run_sql($file, !getDolGlobalString('MAIN_DISPLAY_SQL_INSTALL_LOG') ? 1 : 0, '', 1);
		if ($result > 0) {
			continue;
		}

		// A schema that is already applied is a success, not a failure: "table already
		// exists", "duplicate column" or "duplicate key name" are what an up-to-date
		// installation answers. run_sql() only swallows those on its own from Dolibarr 16
		// on (on 14 and 15 the same file returns KO), so they are filtered here instead of
		// trusting the return value, which changes meaning between versions.
		$sqlerror = $db->lasterror();
		if (stripos($sqlerror, 'already exists') !== false || stripos($sqlerror, 'duplicate') !== false) {
			continue;
		}

		$errors++;
		dol_syslog('EasyOCR: error applying '.basename($file).' - '.$sqlerror, LOG_ERR);
	}

	// What re-enabling the module would also do: its parts (the trigger, from 2.9.0)
	// and its menu entries are registered from the descriptor, so an installation updated
	// by replacing files gets them without anyone having to switch the module off and on.
	if (dol_include_once('/easyocr/core/modules/modEasyocr.class.php') && class_exists('modEasyocr')) {
		$mod = new modEasyocr($db);
		$mod->delete_module_parts();
		$mod->insert_module_parts();
		$mod->delete_menus();
		$mod->insert_menus();
	}

	// 2.9.0 replaces the instance_id webhook URL with a token. An installation that was in
	// use before (API key set) gets 30 days for the batches already sent with the old URL;
	// a fresh install never had one and gets no window (see easyocrWebhookLegacyEligible).
	if ((int) getDolGlobalString('EASYOCR_SCHEMA_REVISION') < 3
		&& getDolGlobalString('EASYOCR_WEBHOOK_LEGACY_UNTIL') === ''
		&& trim(getDolGlobalString('EASYOCR_AI_APIKEY')) !== '') {
		dolibarr_set_const($db, 'EASYOCR_WEBHOOK_LEGACY_UNTIL', (string) (dol_now() + 30 * 86400), 'chaine', 0, '', $conf->entity);
	}

	// 2.10.0 converts documents in another currency itself. An installation already in use
	// may have custom instructions telling the AI to convert (the usual workaround until
	// now): switching it on by itself would convert those documents twice. It stays off
	// there until someone turns it on in the setup; a fresh install gets it on.
	if ((int) getDolGlobalString('EASYOCR_SCHEMA_REVISION') < 4
		&& !isset($conf->global->EASYOCR_FX_ENABLED)
		&& trim(getDolGlobalString('EASYOCR_AI_APIKEY')) !== '') {
		dolibarr_set_const($db, 'EASYOCR_FX_ENABLED', '0', 'chaine', 0, '', $conf->entity);
	}

	if ($errors) {
		// No revision mark: it is tried again, at most once an hour (EASYOCR_SCHEMA_FAILED)
		dol_syslog('EasyOCR: could not apply the schema of revision '.EASYOCR_SCHEMA_REVISION.' ('.$errors.' errors)', LOG_ERR);
		dolibarr_set_const($db, 'EASYOCR_SCHEMA_FAILED', EASYOCR_SCHEMA_REVISION.'@'.time(), 'chaine', 0, '', $conf->entity);
		return false;
	}

	dolibarr_set_const($db, 'EASYOCR_SCHEMA_REVISION', (string) EASYOCR_SCHEMA_REVISION, 'chaine', 0, '', $conf->entity);
	if (getDolGlobalString('EASYOCR_SCHEMA_FAILED') !== '') {
		dolibarr_del_const($db, 'EASYOCR_SCHEMA_FAILED', $conf->entity);
	}

	return true;
}

/**
 * Is a transaction open on this connection?
 *
 * With the DebugBar module on, $db is a wrapper whose transaction_opened stays at 0:
 * the real level is on the wrapped connection.
 *
 * @param  object $db Database handler
 * @return bool
 */
function easyocrDbInTransaction($db)
{
	if (!is_object($db)) {
		return false;
	}
	if (!empty($db->transaction_opened)) {
		return true;
	}
	return isset($db->db) && is_object($db->db) && !empty($db->db->transaction_opened);
}

// Repair the schema on the first page load after an update done by replacing files.
easyocrEnsureSchema();

require_once __DIR__.'/easyocr_inbox.lib.php';

/**
 * Public entry point for other modules: receive a document into EasyOcr's local inbox.
 *
 * Contract published for EasyScan (and any other module of ours), loaded with
 * dol_include_once('/easyocr/lib/easyocr.lib.php'). It never calls the AI service: the file
 * is copied to the inbox (DOL_DATA_ROOT[/<entity>]/easyocr/inbox) and recorded in
 * llx_easyocr_inbox, where the user processes it later from EasyOcr (batch or viewer),
 * at the normal cost and when he decides.
 *
 * Checks, in this order: module enabled in the current entity, easyocr write permission,
 * user entity, source path inside DOL_DATA_ROOT and inside this entity's area, size
 * (easyocrInboxMaxBytes()), real PDF by its first bytes. The name is sanitised. The same
 * PDF still pending is not queued twice: the existing row is returned.
 *
 * @param  string              $rutaAbsoluta Absolute path of the PDF, inside DOL_DATA_ROOT
 * @param  User                $user         User handing it over
 * @param  array<string,mixed> $opciones     'origen' (e.g. 'easyscan'), 'nombre' (visible name),
 *                                           'fk_facture_fourn' (supplier invoice, if it exists)
 * @return array{ok:bool,id:int,url:string,error:string}  Plus 'codigo' (machine reason) and
 *                                           'duplicado' when the document was already pending
 */
function easyocr_recibir_documento($rutaAbsoluta, $user, array $opciones = array())
{
	return easyocrInboxReceive($rutaAbsoluta, $user, $opciones);
}

