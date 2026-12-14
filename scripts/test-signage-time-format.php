<?php
/**
 * Smoke test — 12/24h clock format resolution and helpers.
 */
require_once dirname(__DIR__) . '/config.php';

$_GET = ['clockfmt' => '24'];
assert(signage_clock_24h() === true, 'clockfmt=24');
assert(signage_time_format_php() === 'H:i', '24h php format');

$_GET = ['clockfmt' => '12'];
assert(signage_clock_24h() === false, 'clockfmt=12');
assert(signage_time_format_php() === 'g:i A', '12h php format');

$_GET = ['clockfmt' => '12', 'screen' => 'main'];
assert(signage_time_format_php() === signage_time_format_php_for('main'), 'screen overrides stale clockfmt');

unset($_GET['clockfmt']);
$ts = strtotime('2026-08-06 15:30:00');
assert(signage_format_time($ts) === date('g:i A', $ts), 'default 12h format time');

$expr = signage_js_format_time_expr('now', 'tz');
assert(str_contains($expr, 'new Date().toLocaleTimeString'), 'now maps to new Date()');
assert(str_contains($expr, '{timeZone: tz}'), 'timezone js object');
assert(!str_contains($expr, '{{'), 'no double-brace js syntax error');

$_SERVER['SCRIPT_NAME'] = '/webcam.php';
$_GET['screen'] = 'soc1';
$tick = signage_clock_tick_script('clock', 'America/Detroit');
assert(str_contains($tick, 'toLocaleTimeString'), 'clock tick still formats the time');
assert(str_contains($tick, '/clocktemp.php?screen=soc1'), 'clock tick loads this display temperature');
assert(str_contains($tick, '\\u00b0') || str_contains($tick, '°'), 'temperature includes a degree sign');
assert(str_contains($tick, 'scrollWidth'), 'clock shrinks when time and temperature overflow');
assert(!str_contains($tick, '{{'), 'clock tick has no double-brace js syntax error');

echo "signage time format tests OK\n";
