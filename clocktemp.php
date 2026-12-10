<?php
/**
 * Current temperature for the corner clock.
 * Uses the display location (?screen=), which falls back to the weather board location.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/screen_scope_lib.php';
require_once __DIR__ . '/lib/weather_lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$screen = signage_request_screen();
$loc = rotation_screen_location($screen);
$temp = weather_current_temperature((float)$loc['lat'], (float)$loc['lon']);

echo json_encode([
    'temp' => $temp,
    'unit' => weather_units_imperial() ? 'F' : 'C',
    'place' => (string)$loc['place'],
], JSON_UNESCAPED_SLASHES);
