<?php
/**
 * Rotation shell — helpers for admin playlist editor and board.php.
 */

require_once dirname(__DIR__) . '/config.php';
require_once __DIR__ . '/grafana_lib.php';

function rotation_normalize_screen_key(string $key): string
{
    $key = strtolower(preg_replace('/[^a-z0-9_\-]/i', '', $key));
    return $key !== '' ? $key : 'main';
}

function rotation_global_fade_ms(): int
{
    return max(0, (int)cfg('rotation.FADE_MS', 800));
}

function rotation_global_settle_ms(): int
{
    return max(0, (int)cfg('rotation.SETTLE_MS', 1200));
}

function rotation_global_hang_ms(): int
{
    return max(0, (int)cfg('rotation.HANG_MS', 20000));
}

/** Global default wall-clock format (false = 12-hour AM/PM). */
function rotation_global_clock_24h(): bool
{
    return (bool)cfg('rotation.CLOCK_24H', false);
}

/** Per-display clock format; screen may override global default. */
function rotation_screen_clock_24h(string $screen): bool
{
    $screen = rotation_normalize_screen_key($screen);
    $screensCfg = cfg('rotation.SCREENS', ['main' => 'Main Display']);
    if (!is_array($screensCfg)) {
        return rotation_global_clock_24h();
    }
    foreach ($screensCfg as $k => $v) {
        if (rotation_normalize_screen_key((string)$k) !== $screen || !is_array($v)) {
            continue;
        }
        if (array_key_exists('clock_24h', $v)) {
            return !empty($v['clock_24h']);
        }
        break;
    }

    return rotation_global_clock_24h();
}

/** @param array<string,mixed>|null $scr @return array{fade_ms:int,settle_ms:int,hang_ms:int} */
function rotation_screen_transition_from_scr(?array $scr): array
{
    $fade = rotation_global_fade_ms();
    $settle = rotation_global_settle_ms();
    $hang = rotation_global_hang_ms();
    if ($scr !== null) {
        if (isset($scr['fade_ms']) && trim((string)$scr['fade_ms']) !== '') {
            $fade = max(0, (int)$scr['fade_ms']);
        }
        if (isset($scr['settle_ms']) && trim((string)$scr['settle_ms']) !== '') {
            $settle = max(0, (int)$scr['settle_ms']);
        }
        if (isset($scr['hang_ms']) && trim((string)$scr['hang_ms']) !== '') {
            $hang = max(0, (int)$scr['hang_ms']);
        }
    }

    return ['fade_ms' => $fade, 'settle_ms' => $settle, 'hang_ms' => $hang];
}

/** @return array{name:string,shuffle:bool,show_ticker:bool,show_clock:bool,show_debug:bool,keyboard_nav:bool,weighted:bool,fade_ms:int,settle_ms:int,hang_ms:int,schedule:array{enabled:bool,off:int,on:int},cec:array{enabled:bool,off:int,on:int,device:int}} */
function rotation_screen_settings(string $screen = 'main'): array
{
    require_once __DIR__ . '/signage_theme_lib.php';
    $screen = rotation_normalize_screen_key($screen);
    $screensCfg = cfg('rotation.SCREENS', ['main' => 'Main Display']);
    $scr = null;
    if (is_array($screensCfg)) {
        foreach ($screensCfg as $k => $v) {
            if (rotation_normalize_screen_key((string)$k) === $screen) {
                $scr = $v;
                break;
            }
        }
    }
    $transition = rotation_screen_transition_from_scr(null);
    $defaults = [
        'name' => $screen === 'main' ? 'Main Display' : $screen,
        'shuffle' => false,
        'show_ticker' => true,
        'show_clock' => true,
        'show_debug' => false,
        'keyboard_nav' => false,
        'weighted' => false,
        'fade_ms' => $transition['fade_ms'],
        'settle_ms' => $transition['settle_ms'],
        'hang_ms' => $transition['hang_ms'],
        'schedule' => rotation_schedule_defaults(),
        'cec' => rotation_cec_defaults(),
        'hero_strip' => rotation_hero_strip_from_screen(null),
        'theme' => 'lake_night',
        'font_pack' => 'signage',
    ];
    if ($scr === null) {
        return $defaults;
    }
    if (is_string($scr)) {
        return [
            'name' => $scr,
            'shuffle' => false,
            'show_ticker' => true,
            'show_clock' => true,
            'show_debug' => false,
            'keyboard_nav' => false,
            'weighted' => false,
            'fade_ms' => $transition['fade_ms'],
            'settle_ms' => $transition['settle_ms'],
            'hang_ms' => $transition['hang_ms'],
            'schedule' => rotation_schedule_defaults(),
            'cec' => rotation_cec_defaults(),
            'hero_strip' => rotation_hero_strip_from_screen(is_array($scr) ? $scr : null),
            'theme' => 'lake_night',
            'font_pack' => 'signage',
        ];
    }
    if (!is_array($scr)) {
        return $defaults;
    }
    $name = trim((string)($scr['name'] ?? ''));
    $showTicker = !array_key_exists('show_ticker', $scr) || !empty($scr['show_ticker']);
    $showClock = !array_key_exists('show_clock', $scr) || !empty($scr['show_clock']);
    $showDebug = !empty($scr['show_debug']);
    $keyboardNav = !empty($scr['keyboard_nav']);
    $weighted = !empty($scr['weighted']);
    $transition = rotation_screen_transition_from_scr($scr);

    return [
        'name' => $name !== '' ? $name : ($screen === 'main' ? 'Main Display' : $screen),
        'shuffle' => !empty($scr['shuffle']),
        'show_ticker' => $showTicker,
        'show_clock' => $showClock,
        'show_debug' => $showDebug,
        'keyboard_nav' => $keyboardNav,
        'weighted' => $weighted,
        'fade_ms' => $transition['fade_ms'],
        'settle_ms' => $transition['settle_ms'],
        'hang_ms' => $transition['hang_ms'],
        'schedule' => rotation_schedule_from_screen($scr),
        'cec' => rotation_cec_from_screen($scr),
        'hero_strip' => rotation_hero_strip_from_screen(is_array($scr) ? $scr : null),
        'theme' => signage_theme_for_screen($screen),
        'font_pack' => signage_font_pack_for_screen($screen),
    ];
}

/** Per-display ticker (global Alert Ticker setting must also be on). Emergency ticker overrides all. */
function rotation_screen_ticker_enabled(string $screen): bool
{
    require_once __DIR__ . '/emergency_lib.php';
    if (emergency_ticker_forces_display()) {
        return true;
    }
    if (!signage_ticker_enabled()) {
        return false;
    }

    return rotation_screen_settings($screen)['show_ticker'];
}

/** Per-display clock overlay when boards load in this screen's rotation. */
function rotation_screen_clock_enabled(string $screen): bool
{
    return rotation_screen_settings($screen)['show_clock'];
}

/** Whether this display should show a blank screen right now (schedule window, rotation timezone). */
function rotation_screen_blank_active(string $screen): bool
{
    $sched = rotation_screen_settings($screen)['schedule'];

    return rotation_blank_schedule_active($sched);
}

function rotation_admin_screen_row(string $key, $rv): array
{
    $key = rotation_normalize_screen_key($key);
    $row = is_array($rv) ? $rv : ['name' => (string)$rv];
    $sched = rotation_schedule_from_screen($row);
    $cec = rotation_cec_from_screen($row);
    return [
        '_key' => $key,
        'name' => (string)($row['name'] ?? ''),
        'shuffle' => !empty($row['shuffle']),
        'show_ticker' => !array_key_exists('show_ticker', $row) || !empty($row['show_ticker']),
        'show_clock' => !array_key_exists('show_clock', $row) || !empty($row['show_clock']),
        'clock_format' => array_key_exists('clock_24h', $row)
            ? (!empty($row['clock_24h']) ? '24' : '12')
            : '',
        'show_debug' => !empty($row['show_debug']),
        'keyboard_nav' => !empty($row['keyboard_nav']),
        'weighted' => !empty($row['weighted']),
        'fade_ms' => isset($row['fade_ms']) ? (string)(int)$row['fade_ms'] : '',
        'settle_ms' => isset($row['settle_ms']) ? (string)(int)$row['settle_ms'] : '',
        'hang_ms' => isset($row['hang_ms']) ? (string)(int)$row['hang_ms'] : '',
        'schedule_enabled' => $sched['enabled'],
        'cec_enabled' => $cec['enabled'],
        'cec_off' => (string)$sched['off'],
        'cec_on' => (string)$sched['on'],
        'weekdays' => array_key_exists('weekdays', $sched) ? $sched['weekdays'] : null,
    ];
}

/** @return array{enabled:bool,off:int,on:int} */
function rotation_schedule_defaults(): array
{
    return ['enabled' => false, 'off' => 23, 'on' => 6];
}

/** @return list<array{short:string,full:string}> */
function rotation_weekday_options(): array
{
    return [
        ['short' => 'Mon', 'full' => 'Monday'],
        ['short' => 'Tue', 'full' => 'Tuesday'],
        ['short' => 'Wed', 'full' => 'Wednesday'],
        ['short' => 'Thu', 'full' => 'Thursday'],
        ['short' => 'Fri', 'full' => 'Friday'],
        ['short' => 'Sat', 'full' => 'Saturday'],
        ['short' => 'Sun', 'full' => 'Sunday'],
    ];
}

/** @return list<string> Full weekday names */
function rotation_parse_weekdays(string $raw): array
{
    $raw = trim($raw);
    if ($raw === '') {
        return [];
    }
    $out = [];
    foreach (preg_split('/\s*,\s*/', $raw) as $part) {
        $part = trim($part);
        if ($part === '') {
            continue;
        }
        foreach (rotation_weekday_options() as $opt) {
            $full = $opt['full'];
            if (strcasecmp($part, $full) === 0
                || strcasecmp($part, $opt['short']) === 0
                || (strlen($part) >= 3 && strncasecmp($part, $full, strlen($part)) === 0)) {
                $out[$full] = true;
                break;
            }
        }
    }

    return array_keys($out);
}

/** @param list<string> $raw @return list<string> */
function rotation_normalize_weekdays_list(array $raw): array
{
    $out = [];
    foreach ($raw as $item) {
        foreach (rotation_parse_weekdays((string)$item) as $day) {
            $out[$day] = true;
        }
    }
    $list = array_keys($out);
    usort($list, static function ($a, $b) {
        $order = array_column(rotation_weekday_options(), 'full');
        return array_search($a, $order, true) <=> array_search($b, $order, true);
    });

    return $list;
}

/**
 * Weekdays from admin POST. Null when the form did not include weekday controls.
 * @return list<string>|null
 */
function rotation_weekdays_from_post_row(array $row): ?array
{
    if (!array_key_exists('weekdays', $row)) {
        return null;
    }
    if (!is_array($row['weekdays'])) {
        return rotation_normalize_weekdays_list([trim((string)$row['weekdays'])]);
    }
    $days = [];
    foreach ($row['weekdays'] as $item) {
        foreach (rotation_parse_weekdays((string)$item) as $day) {
            $days[$day] = true;
        }
    }

    return array_keys($days);
}

/** @param list<string>|null $selected Full names; null = all days (legacy / unset) */
function rotation_admin_weekdays_html(string $namePrefix, ?array $selected): void
{
    $allSelected = $selected === null;
    $selSet = [];
    if (is_array($selected)) {
        foreach ($selected as $day) {
            $selSet[(string)$day] = true;
        }
    }
    echo '<div class="rotation-weekdays" title="Active on these days only; other days stay blank all day. All seven = every day.">';
    foreach (rotation_weekday_options() as $opt) {
        $full = $opt['full'];
        $checked = $allSelected || !empty($selSet[$full]);
        echo '<label class="rotation-weekday"><input type="checkbox" name="' . h($namePrefix . '[weekdays][]') . '" value="' . h($full) . '"'
            . ($checked ? ' checked' : '') . '> ' . h($opt['short']) . '</label>';
    }
    echo '</div>';
}

function rotation_now(): DateTimeImmutable
{
    try {
        return new DateTimeImmutable('now', new DateTimeZone(rotation_timezone()));
    } catch (Throwable $e) {
        return new DateTimeImmutable('now');
    }
}

/** @param list<string> $weekdays Full weekday names */
function rotation_today_in_weekdays(array $weekdays, ?DateTimeInterface $now = null): bool
{
    if ($weekdays === []) {
        return false;
    }
    $now = $now ?? rotation_now();
    $today = $now->format('l');
    foreach ($weekdays as $day) {
        if (strcasecmp($today, (string)$day) === 0) {
            return true;
        }
    }

    return false;
}

/**
 * True when the blank schedule says the display should be dark now.
 * @param array{enabled?:bool,off?:int,on?:int,weekdays?:list<string>} $sched
 */
function rotation_blank_schedule_active(array $sched, ?DateTimeInterface $now = null): bool
{
    $now = $now ?? rotation_now();
    if (array_key_exists('weekdays', $sched)) {
        $weekdays = is_array($sched['weekdays']) ? $sched['weekdays'] : [];
        if ($weekdays === [] || !rotation_today_in_weekdays($weekdays, $now)) {
            return true;
        }
    }
    if (empty($sched['enabled'])) {
        return false;
    }

    return rotation_in_off_window(
        (int)($sched['off'] ?? 23),
        (int)($sched['on'] ?? 6),
        (int)$now->format('G')
    );
}

/** CEC standby follows blank weekdays and optional overnight hours. */
function rotation_cec_standby_active(array $cec, array $sched, ?DateTimeInterface $now = null): bool
{
    if (empty($cec['enabled'])) {
        return false;
    }
    $probe = [
        'enabled' => !empty($sched['enabled']),
        'off' => $cec['off'],
        'on' => $cec['on'],
    ];
    if (array_key_exists('weekdays', $sched)) {
        $probe['weekdays'] = $sched['weekdays'];
    }

    return rotation_blank_schedule_active($probe, $now);
}

/** @param array<string,mixed> $scr @return array{off:int,on:int} */
function rotation_screen_off_hours(array $scr): array
{
    $off = 23;
    $on = 6;
    foreach (['schedule', 'cec'] as $blockKey) {
        $block = is_array($scr[$blockKey] ?? null) ? $scr[$blockKey] : [];
        if (isset($block['off'])) {
            $off = max(0, min(23, (int)$block['off']));
        }
        if (isset($block['on'])) {
            $on = max(0, min(23, (int)$block['on']));
        }
    }
    if (isset($scr['cec_off']) && trim((string)$scr['cec_off']) !== '') {
        $off = max(0, min(23, (int)$scr['cec_off']));
    }
    if (isset($scr['cec_on']) && trim((string)$scr['cec_on']) !== '') {
        $on = max(0, min(23, (int)$scr['cec_on']));
    }

    return ['off' => $off, 'on' => $on];
}

/** @param array<string,mixed> $scr @return array{enabled:bool,off:int,on:int} */
function rotation_schedule_from_screen(array $scr): array
{
    $sched = rotation_schedule_defaults();
    $hours = rotation_screen_off_hours($scr);
    $sched['off'] = $hours['off'];
    $sched['on'] = $hours['on'];

    if (array_key_exists('schedule', $scr) && is_array($scr['schedule'])) {
        $block = $scr['schedule'];
        $sched['enabled'] = !empty($block['enabled']);
        if (isset($block['off'])) {
            $sched['off'] = max(0, min(23, (int)$block['off']));
        }
        if (isset($block['on'])) {
            $sched['on'] = max(0, min(23, (int)$block['on']));
        }
        if (array_key_exists('weekdays', $block)) {
            $sched['weekdays'] = rotation_normalize_weekdays_list(
                is_array($block['weekdays']) ? $block['weekdays'] : []
            );
        }

        return $sched;
    }

    if (!empty($scr['schedule_enabled'])) {
        $sched['enabled'] = true;

        return $sched;
    }

    // Legacy configs only had CEC — blank the screen on the same hours (works without HDMI-CEC).
    $cec = rotation_cec_from_screen($scr);
    if ($cec['enabled']) {
        $sched['enabled'] = true;
        $sched['off'] = $cec['off'];
        $sched['on'] = $cec['on'];
    }

    return $sched;
}

/** @param array<string,mixed> $row @return array{off:int,on:int} */
function rotation_blank_hours_from_post_row(array $row): array
{
    $off = trim((string)($row['cec_off'] ?? ''));
    $on = trim((string)($row['cec_on'] ?? ''));

    return [
        'off' => $off !== '' ? max(0, min(23, (int)$off)) : 23,
        'on' => $on !== '' ? max(0, min(23, (int)$on)) : 6,
    ];
}

/** Merge Display settings table POST onto an existing screen registry entry (preserves theme, hero, location, …). */
function rotation_apply_screens_table_post_row(array $existing, array $row, string $key): array
{
    $base = $existing;
    if (!is_array($base)) {
        $base = is_string($base) && trim($base) !== '' ? ['name' => trim($base)] : [];
    }
    $name = trim((string)($row['name'] ?? ''));
    if ($name !== '') {
        $base['name'] = $name;
    } elseif (!isset($base['name']) || trim((string)$base['name']) === '') {
        $base['name'] = $key === 'main' ? 'Main Display' : $key;
    }

    return rotation_apply_screen_post_row($base, $row, true, false, $key, true, false);
}

/**
 * Kiosk-tab-only fields (hero bar, location, sports, glance, RSS ticker fallback) — not the Display settings table.
 *
 * @param array<string,mixed> $entry
 * @param array<string,mixed> $row SCREEN_OPTS[] row
 */
function rotation_apply_screen_kiosk_extras_post_row(array $entry, array $row, string $screenKey = ''): array
{
    if (empty($row['_screen_opts_form'])) {
        return $entry;
    }

    return rotation_apply_screen_post_row($entry, $row, false, true, $screenKey);
}

/**
 * Merge admin POST fields for one display onto a screen registry entry.
 * @param array<string,mixed> $entry
 * @param array<string,mixed> $row SCREENS[] or SCREEN_OPTS[] row
 */
function rotation_apply_screen_post_row(
    array $entry,
    array $row,
    bool $includeIdentity = false,
    bool $kioskExtrasOnly = false,
    string $screenKey = '',
    bool $applyKioskDisplayFlags = true,
    bool $applyScopeExtras = true
): array {
    if ($kioskExtrasOnly) {
        if (isset($row['hero_strip'])) {
            $entry['hero_strip'] = true;
            $slots = rotation_hero_strip_slots_from_post($row);
            if ($slots !== []) {
                $entry['hero_strip_slots'] = $slots;
                unset($entry['hero_strip_source'], $entry['hero_strip_key']);
            } else {
                unset($entry['hero_strip_slots']);
                $source = strtolower(trim((string)($row['hero_strip_source'] ?? '')));
                if (
                    in_array($source, ['kuma', 'zabbix', 'announce', 'ntfy'], true)
                    && (!function_exists('admin_can_hero_strip_source') || admin_can_hero_strip_source($source))
                ) {
                    $entry['hero_strip_source'] = $source;
                } else {
                    unset($entry['hero_strip_source']);
                }
                $heroKey = trim((string)($row['hero_strip_key'] ?? ''));
                if ($heroKey !== '') {
                    $entry['hero_strip_key'] = $heroKey;
                } else {
                    unset($entry['hero_strip_key']);
                }
            }
            $heroHeight = trim((string)($row['hero_strip_height'] ?? ''));
            if ($heroHeight !== '') {
                $entry['hero_strip_height'] = max(60, min(240, (int)$heroHeight));
            } else {
                unset($entry['hero_strip_height']);
            }
        } elseif (array_key_exists('hero_strip', $row)) {
            unset(
                $entry['hero_strip'],
                $entry['hero_strip_source'],
                $entry['hero_strip_key'],
                $entry['hero_strip_height'],
                $entry['hero_strip_slots']
            );
        }
        require_once __DIR__ . '/screen_scope_lib.php';
        $entry = rotation_apply_screen_scope_post_row($entry, $row, $screenKey);
        unset($entry['_screen_opts_form']);
        $entry = rotation_apply_screen_theme_from_post_row($entry, $row);

        return $entry;
    }

    if ($includeIdentity) {
        $name = trim((string)($row['name'] ?? ''));
        if ($name !== '') {
            $entry['name'] = $name;
        }
        if (isset($row['keyboard_nav'])) {
            $entry['keyboard_nav'] = true;
        } else {
            unset($entry['keyboard_nav']);
        }
        $entry['show_clock'] = isset($row['show_clock']);
        $cf = trim((string)($row['clock_format'] ?? ''));
        if ($cf === '24') {
            $entry['clock_24h'] = true;
        } elseif ($cf === '12') {
            $entry['clock_24h'] = false;
        } else {
            unset($entry['clock_24h']);
        }
    }
    if ($includeIdentity || !empty($row['_screen_opts_form'])) {
        if (isset($row['shuffle'])) {
            $entry['shuffle'] = true;
        } else {
            unset($entry['shuffle']);
        }
        if (isset($row['weighted'])) {
            $entry['weighted'] = true;
        } else {
            unset($entry['weighted']);
        }
    }

    if ($applyKioskDisplayFlags) {
        $entry['show_ticker'] = isset($row['show_ticker']);
        $entry['show_debug'] = isset($row['show_debug']);

        foreach (['fade_ms', 'settle_ms', 'hang_ms'] as $transKey) {
            $tv = trim((string)($row[$transKey] ?? ''));
            if ($tv === '') {
                unset($entry[$transKey]);
            } else {
                $entry[$transKey] = max(0, (int)$tv);
            }
        }

        $hours = rotation_blank_hours_from_post_row($row);
        $schedule = [
            'enabled' => isset($row['schedule_enabled']),
            'off' => $hours['off'],
            'on' => $hours['on'],
        ];
        $weekdaysPosted = rotation_weekdays_from_post_row($row);
        if ($weekdaysPosted !== null) {
            $normalized = rotation_normalize_weekdays_list($weekdaysPosted);
            if (count($normalized) !== 7) {
                $schedule['weekdays'] = $normalized;
            }
        } elseif (isset($entry['schedule']) && is_array($entry['schedule']) && array_key_exists('weekdays', $entry['schedule'])) {
            $schedule['weekdays'] = $entry['schedule']['weekdays'];
        }
        $entry['schedule'] = $schedule;

        if (isset($row['cec_enabled'])) {
            $entry['cec'] = [
                'enabled' => true,
                'off' => $hours['off'],
                'on' => $hours['on'],
                'device' => max(0, min(15, (int)($entry['cec']['device'] ?? 0))),
            ];
        } else {
            unset($entry['cec']);
        }
    }

    if ($includeIdentity || !empty($row['_screen_opts_form'])) {
        if (isset($row['hero_strip'])) {
            $entry['hero_strip'] = true;
            $slots = rotation_hero_strip_slots_from_post($row);
            if ($slots !== []) {
                $entry['hero_strip_slots'] = $slots;
                unset($entry['hero_strip_source'], $entry['hero_strip_key']);
            } else {
                unset($entry['hero_strip_slots']);
                $source = strtolower(trim((string)($row['hero_strip_source'] ?? '')));
                if (
                    in_array($source, ['kuma', 'zabbix', 'announce', 'ntfy'], true)
                    && (!function_exists('admin_can_hero_strip_source') || admin_can_hero_strip_source($source))
                ) {
                    $entry['hero_strip_source'] = $source;
                } else {
                    unset($entry['hero_strip_source']);
                }
                $heroKey = trim((string)($row['hero_strip_key'] ?? ''));
                if ($heroKey !== '') {
                    $entry['hero_strip_key'] = $heroKey;
                } else {
                    unset($entry['hero_strip_key']);
                }
            }
            $heroHeight = trim((string)($row['hero_strip_height'] ?? ''));
            if ($heroHeight !== '') {
                $entry['hero_strip_height'] = max(60, min(240, (int)$heroHeight));
            } else {
                unset($entry['hero_strip_height']);
            }
        } elseif (array_key_exists('hero_strip', $row)) {
            unset(
                $entry['hero_strip'],
                $entry['hero_strip_source'],
                $entry['hero_strip_key'],
                $entry['hero_strip_height'],
                $entry['hero_strip_slots']
            );
        }
    }

    if ($applyScopeExtras && ($includeIdentity || !empty($row['_screen_opts_form']))) {
        require_once __DIR__ . '/screen_scope_lib.php';
        $entry = rotation_apply_screen_scope_post_row($entry, $row, $screenKey);
    }

    unset($entry['schedule_enabled'], $entry['cec_enabled'], $entry['cec_off'], $entry['cec_on'], $entry['_screen_opts_form']);

    $entry = rotation_apply_screen_theme_from_post_row($entry, $row);

    return $entry;
}

/** @param array<string,mixed> $entry @param array<string,mixed> $row */
function rotation_apply_screen_theme_from_post_row(array $entry, array $row): array
{
    if (!array_key_exists('theme', $row) && !array_key_exists('font_pack', $row)) {
        return $entry;
    }

    if (array_key_exists('theme', $row)) {
        require_once __DIR__ . '/signage_theme_lib.php';
        $themeRaw = trim((string)($row['theme'] ?? ''));
        if ($themeRaw === '') {
            unset($entry['theme']);
        } else {
            $themeKey = signage_normalize_theme_key($themeRaw);
            if ($themeKey !== '' && signage_theme_preset($themeKey) !== null) {
                $entry['theme'] = $themeKey;
            } else {
                unset($entry['theme']);
            }
        }
    }

    if (array_key_exists('font_pack', $row)) {
        require_once __DIR__ . '/signage_theme_lib.php';
        $fontRaw = trim((string)($row['font_pack'] ?? ''));
        if ($fontRaw === '') {
            unset($entry['font_pack']);
        } else {
            $fontKey = signage_normalize_font_pack_key($fontRaw);
            if ($fontKey !== '' && signage_font_pack($fontKey) !== null) {
                $entry['font_pack'] = $fontKey;
            } else {
                unset($entry['font_pack']);
            }
        }
    }

    return $entry;
}

/** @return list<string> User ids with shared edit access to a display. */
function rotation_screen_shared_editors(string $screen): array
{
    $screen = rotation_normalize_screen_key($screen);
    $screensCfg = cfg('rotation.SCREENS', ['main' => 'Main Display']);
    if (!is_array($screensCfg)) {
        return [];
    }
    foreach ($screensCfg as $k => $v) {
        if (rotation_normalize_screen_key((string)$k) !== $screen || !is_array($v)) {
            continue;
        }
        $raw = $v['shared_editors'] ?? [];
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $uid) {
            $uid = trim((string)$uid);
            if ($uid !== '') {
                $out[$uid] = true;
            }
        }

        return array_keys($out);
    }

    return [];
}

/** @return list<string> Display keys where the user is a shared editor. */
function rotation_shared_editor_screen_keys(string $userId): array
{
    $userId = trim($userId);
    if ($userId === '') {
        return [];
    }
    $out = [];
    foreach (rotation_screens() as $key => $_meta) {
        $key = rotation_normalize_screen_key((string)$key);
        if ($key === '') {
            continue;
        }
        if (in_array($userId, rotation_screen_shared_editors($key), true)) {
            $out[] = $key;
        }
    }
    sort($out);

    return $out;
}

/** @param list<string> $posted */
function rotation_normalize_shared_editors(array $posted): array
{
    $out = [];
    foreach ($posted as $uid) {
        $uid = trim((string)$uid);
        if ($uid !== '') {
            $out[$uid] = true;
        }
    }
    $ids = array_keys($out);
    sort($ids);

    return $ids;
}

/** @param array<string,mixed> $row POST row from SCREEN_OPTS */
function rotation_hero_strip_slots_from_post(array $row): array
{
    $raw = $row['hero_strip_slots'] ?? null;
    if (!is_array($raw)) {
        return [];
    }
    $allowed = ['kuma', 'zabbix', 'announce', 'ntfy'];
    $out = [];
    foreach ($raw as $slot) {
        if (!is_array($slot)) {
            continue;
        }
        $source = strtolower(trim((string)($slot['source'] ?? '')));
        if (!in_array($source, $allowed, true)) {
            continue;
        }
        if (!function_exists('admin_can_hero_strip_source')) {
            require_once __DIR__ . '/users_lib.php';
        }
        if (!admin_can_hero_strip_source($source)) {
            continue;
        }
        $out[] = [
            'source' => $source,
            'key' => trim((string)($slot['key'] ?? '')),
        ];
        if (count($out) >= 4) {
            break;
        }
    }

    return $out;
}

/** @param list<mixed> $rawSlots from settings.json */
function rotation_hero_strip_slots_from_config(array $rawSlots): array
{
    $allowed = ['kuma', 'zabbix', 'announce', 'ntfy'];
    $out = [];
    foreach ($rawSlots as $slot) {
        if (!is_array($slot)) {
            continue;
        }
        $source = strtolower(trim((string)($slot['source'] ?? '')));
        if (!in_array($source, $allowed, true)) {
            continue;
        }
        if (!function_exists('admin_can_hero_strip_source')) {
            require_once __DIR__ . '/users_lib.php';
        }
        if (!admin_can_hero_strip_source($source)) {
            continue;
        }
        $out[] = [
            'source' => $source,
            'key' => trim((string)($slot['key'] ?? '')),
        ];
        if (count($out) >= 4) {
            break;
        }
    }

    return $out;
}

/** @param array<string,mixed>|null $scr */
function rotation_hero_strip_from_screen(?array $scr): array
{
    $defaults = [
        'enabled' => false,
        'source' => '',
        'key' => '',
        'height' => 120,
        'slots' => [],
    ];
    if (!is_array($scr)) {
        return $defaults;
    }
    if (empty($scr['hero_strip'])) {
        return $defaults;
    }
    $height = max(60, min(240, (int)($scr['hero_strip_height'] ?? 120)));
    $slots = [];
    if (isset($scr['hero_strip_slots']) && is_array($scr['hero_strip_slots'])) {
        $slots = rotation_hero_strip_slots_from_config($scr['hero_strip_slots']);
    }
    if ($slots === []) {
        $source = strtolower(trim((string)($scr['hero_strip_source'] ?? '')));
        if (in_array($source, ['kuma', 'zabbix', 'announce', 'ntfy'], true)) {
            $slots[] = [
                'source' => $source,
                'key' => trim((string)($scr['hero_strip_key'] ?? '')),
            ];
        }
    }
    $firstSource = (string)($slots[0]['source'] ?? '');
    $firstKey = (string)($slots[0]['key'] ?? '');

    return [
        'enabled' => true,
        'source' => $firstSource,
        'key' => $firstKey,
        'height' => $height,
        'slots' => $slots,
    ];
}

/** @return array{enabled:bool,off:int,on:int,device:int} */
function rotation_cec_defaults(): array
{
    return ['enabled' => false, 'off' => 23, 'on' => 6, 'device' => 0];
}

/** @param array<string,mixed> $scr @return array{enabled:bool,off:int,on:int,device:int} */
function rotation_cec_from_screen(array $scr): array
{
    $cec = rotation_cec_defaults();
    $hours = rotation_screen_off_hours($scr);
    $cec['off'] = $hours['off'];
    $cec['on'] = $hours['on'];
    $block = is_array($scr['cec'] ?? null) ? $scr['cec'] : [];
    if (!empty($block['enabled']) || !empty($scr['cec_enabled'])) {
        $cec['enabled'] = true;
    }
    if (isset($block['device'])) {
        $cec['device'] = max(0, min(15, (int)$block['device']));
    }

    return $cec;
}

function rotation_timezone(): string
{
    $tz = trim((string)cfg('rotation.TIMEZONE', cfg('index.TIMEZONE', 'America/Detroit')));
    return $tz !== '' ? $tz : 'America/Detroit';
}

/** Current hour (0–23) in the rotation timezone. */
function rotation_current_hour(): int
{
    return (int)rotation_now()->format('G');
}

/** Minutes since local midnight (0–1439) in the rotation timezone. */
function rotation_minutes_since_midnight(?DateTimeInterface $now = null): int
{
    $now = $now ?? rotation_now();

    return ((int)$now->format('G') * 60) + (int)$now->format('i');
}

/** Parse a window time — whole hour (7) or HH:MM (7:30) — to minutes since midnight. */
function rotation_parse_time(mixed $v): ?int
{
    if ($v === null || $v === '') {
        return null;
    }
    if (is_int($v)) {
        return max(0, min(23, $v)) * 60;
    }
    $v = trim((string)$v);
    if ($v === '') {
        return null;
    }
    if (preg_match('/^(\d{1,2}):(\d{2})$/', $v, $m)) {
        $h = max(0, min(23, (int)$m[1]));
        $min = max(0, min(59, (int)$m[2]));

        return $h * 60 + $min;
    }
    if (preg_match('/^\d+$/', $v)) {
        return max(0, min(23, (int)$v)) * 60;
    }

    return null;
}

/** @deprecated Use rotation_parse_time() */
function rotation_parse_hour(mixed $v): ?int
{
    $min = rotation_parse_time($v);

    return $min === null ? null : intdiv($min, 60);
}

/** Format minutes since midnight for storage/display (7 or 7:30). */
function rotation_format_time_value(int $minutes): int|string
{
    $minutes = max(0, min(1439, $minutes));
    if ($minutes % 60 === 0) {
        return intdiv($minutes, 60);
    }

    return sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60);
}

/** Human label for one window endpoint. */
function rotation_format_time_label(int $minutes): string
{
    return (string)rotation_format_time_value($minutes);
}

/** Whether $nowMin falls in a from/to range (end exclusive; overnight supported). */
function rotation_minutes_in_range(int $fromMin, int $toMin, int $nowMin): bool
{
    if ($fromMin <= $toMin) {
        return $nowMin >= $fromMin && $nowMin < $toMin;
    }

    return $nowMin >= $fromMin || $nowMin < $toMin;
}

/** @deprecated Use rotation_minutes_in_range() */
function rotation_hour_in_range(int $from, int $to, int $hour): bool
{
    return rotation_minutes_in_range($from * 60, $to * 60, $hour * 60);
}

/**
 * Normalized minute windows for a playlist row.
 *
 * @return list<array{from_min:int,to_min:int,weight?:int}>
 */
function rotation_page_window_ranges(array $page): array
{
    $out = [];
    if (!empty($page['windows']) && is_array($page['windows'])) {
        foreach ($page['windows'] as $w) {
            if (!is_array($w)) {
                continue;
            }
            $fromMin = rotation_parse_time($w['from'] ?? null);
            $toMin = rotation_parse_time($w['to'] ?? null);
            if ($fromMin !== null && $toMin !== null) {
                $row = ['from_min' => $fromMin, 'to_min' => $toMin];
                $wRaw = trim((string)($w['weight'] ?? ''));
                if ($wRaw !== '') {
                    $wt = max(1, min(20, (int)$wRaw));
                    if ($wt > 1) {
                        $row['weight'] = $wt;
                    }
                }
                $out[] = $row;
            }
        }
        if ($out !== []) {
            return $out;
        }
    }
    $fromMin = rotation_parse_time($page['from'] ?? null);
    $toMin = rotation_parse_time($page['to'] ?? null);
    if ($fromMin !== null && $toMin !== null) {
        return [['from_min' => $fromMin, 'to_min' => $toMin]];
    }

    return [];
}

/** @return list<array{from:int,to:int}> @deprecated */
function rotation_page_windows(array $page): array
{
    return array_map(static fn(array $w): array => [
        'from' => intdiv($w['from_min'], 60),
        'to' => intdiv($w['to_min'], 60),
    ], rotation_page_window_ranges($page));
}

/** Optional weekday filter on a playlist row — null means every day. @return list<string>|null */
function rotation_page_weekdays(array $page): ?array
{
    if (!array_key_exists('weekdays', $page)) {
        return null;
    }
    if (!is_array($page['weekdays'])) {
        $parsed = rotation_parse_weekdays((string)$page['weekdays']);

        return $parsed === [] ? null : $parsed;
    }

    $normalized = rotation_normalize_weekdays_list($page['weekdays']);

    return $normalized === [] ? null : $normalized;
}

function rotation_page_weekdays_active(array $page, ?DateTimeInterface $now = null): bool
{
    $days = rotation_page_weekdays($page);
    if ($days === null) {
        return true;
    }

    return rotation_today_in_weekdays($days, $now);
}

/** Human label for admin/diagnose, e.g. "7:30–9×5, 16–18". Empty when all day. */
function rotation_page_windows_label(array $page): string
{
    $parts = [];
    foreach (rotation_page_window_ranges($page) as $w) {
        $label = rotation_format_time_label($w['from_min']) . '–' . rotation_format_time_label($w['to_min']);
        if (!empty($w['weight']) && (int)$w['weight'] > 1) {
            $label .= '×' . (int)$w['weight'];
        }
        $parts[] = $label;
    }

    return implode(', ', $parts);
}

/** Default page weight (1–20). */
function rotation_page_base_weight(array $page): int
{
    $w = (int)($page['weight'] ?? 0);

    return ($w > 0) ? max(1, min(20, $w)) : 1;
}

/** Effective weight for weighted rotation — uses the active window's weight when set. */
function rotation_page_effective_weight(array $page, DateTimeInterface|int|null $now = null): int
{
    $base = rotation_page_base_weight($page);
    if (!$now instanceof DateTimeInterface) {
        if (is_int($now)) {
            $now = rotation_now()->setTime($now, 0);
        } else {
            $now = rotation_now();
        }
    }
    $windows = rotation_page_window_ranges($page);
    if ($windows === []) {
        return $base;
    }
    $nowMin = rotation_minutes_since_midnight($now);
    $matched = null;
    foreach ($windows as $w) {
        if (!rotation_minutes_in_range((int)$w['from_min'], (int)$w['to_min'], $nowMin)) {
            continue;
        }
        if (!empty($w['weight']) && (int)$w['weight'] > 1) {
            $matched = $matched === null
                ? (int)$w['weight']
                : max($matched, (int)$w['weight']);
        }
    }
    if ($matched !== null) {
        return max(1, min(20, $matched));
    }

    return $base;
}

/** Admin snapshot label for effective weight right now — e.g. "5 (7–9 window)" or "1 (default)". */
function rotation_page_weight_snapshot_label(array $page, ?DateTimeInterface $now = null): string
{
    $now = $now ?? rotation_now();
    $eff = rotation_page_effective_weight($page, $now);
    $base = rotation_page_base_weight($page);
    $nowMin = rotation_minutes_since_midnight($now);
    $matchedWeight = null;
    $matchedLabel = null;
    foreach (rotation_page_window_ranges($page) as $w) {
        if (!rotation_minutes_in_range((int)$w['from_min'], (int)$w['to_min'], $nowMin)) {
            continue;
        }
        if (empty($w['weight']) || (int)$w['weight'] <= 1) {
            continue;
        }
        $wt = (int)$w['weight'];
        $wl = rotation_format_time_label($w['from_min']) . '–' . rotation_format_time_label($w['to_min']);
        if ($matchedWeight === null || $wt >= $matchedWeight) {
            $matchedWeight = $wt;
            $matchedLabel = $wl;
        }
    }
    if ($matchedWeight !== null && $eff === $matchedWeight && $eff !== $base) {
        return $eff . ' (' . $matchedLabel . ' window)';
    }
    if ($eff > 1) {
        return $eff . ' (default)';
    }

    return '1';
}

/** Full schedule label including weekdays when restricted. */
function rotation_page_schedule_label(array $page): string
{
    $parts = [];
    $windows = rotation_page_windows_label($page);
    if ($windows !== '') {
        $parts[] = $windows;
    }
    $days = rotation_page_weekdays($page);
    if ($days !== null) {
        $abbrevs = [];
        foreach (rotation_weekday_options() as $opt) {
            if (in_array($opt['full'], $days, true)) {
                $abbrevs[] = $opt['short'];
            }
        }
        if ($abbrevs !== []) {
            $parts[] = implode('', $abbrevs);
        }
    }

    return implode(' · ', $parts);
}

/** Plain-language schedule + weight explanation for admin cards. */
function rotation_page_schedule_preview_text(array $page): string
{
    $parts = [];
    $windows = rotation_page_window_ranges($page);
    if ($windows === []) {
        $parts[] = 'Plays all day';
    } else {
        $windowParts = [];
        foreach ($windows as $w) {
            $label = rotation_format_time_label($w['from_min']) . '–' . rotation_format_time_label($w['to_min']);
            if (!empty($w['weight']) && (int)$w['weight'] > 1) {
                $label .= ' (weight ' . (int)$w['weight'] . ')';
            }
            $windowParts[] = $label;
        }
        $parts[] = 'Plays ' . implode('; ', $windowParts);
    }

    $baseWeight = rotation_page_base_weight($page);
    $hasWindowWeights = false;
    foreach ($windows as $w) {
        if (!empty($w['weight']) && (int)$w['weight'] > 1) {
            $hasWindowWeights = true;
            break;
        }
    }
    if ($baseWeight > 1) {
        $parts[] = 'Default weight ' . $baseWeight . ($hasWindowWeights ? ' (when no window weight applies)' : '');
    } elseif ($hasWindowWeights) {
        $parts[] = 'Default weight 1 outside timed windows';
    }

    $days = rotation_page_weekdays($page);
    if ($days !== null) {
        $abbrevs = [];
        foreach (rotation_weekday_options() as $opt) {
            if (in_array($opt['full'], $days, true)) {
                $abbrevs[] = $opt['short'];
            }
        }
        if ($abbrevs !== []) {
            $parts[] = 'Active ' . implode('', $abbrevs);
        }
    }

    return implode(' · ', $parts);
}

/** @return list<string> Short badge labels for card header (schedule, weight). */
function rotation_page_schedule_badges(array $page): array
{
    $badges = [];
    $windowsLabel = rotation_page_windows_label($page);
    if ($windowsLabel !== '') {
        $badges[] = $windowsLabel;
    } else {
        $badges[] = 'All day';
    }

    $baseWeight = rotation_page_base_weight($page);
    $maxWindowWeight = 1;
    foreach (rotation_page_window_ranges($page) as $w) {
        if (!empty($w['weight'])) {
            $maxWindowWeight = max($maxWindowWeight, (int)$w['weight']);
        }
    }
    if ($maxWindowWeight > 1) {
        $badges[] = 'Wt up to ' . $maxWindowWeight;
    } elseif ($baseWeight > 1) {
        $badges[] = 'Wt ' . $baseWeight;
    }

    $days = rotation_page_weekdays($page);
    if ($days !== null && count($days) < 7) {
        $abbrevs = [];
        foreach (rotation_weekday_options() as $opt) {
            if (in_array($opt['full'], $days, true)) {
                $abbrevs[] = $opt['short'];
            }
        }
        if ($abbrevs !== []) {
            $badges[] = implode('', $abbrevs);
        }
    }

    return $badges;
}

/** Admin form rows — at least one blank pair when unrestricted. @return list<array{from:mixed,to:mixed,weight:mixed}> */
function rotation_page_windows_form_rows(array $page): array
{
    if (!empty($page['windows']) && is_array($page['windows'])) {
        $rows = [];
        foreach ($page['windows'] as $w) {
            if (!is_array($w)) {
                continue;
            }
            $rows[] = [
                'from' => (string)($w['from'] ?? ''),
                'to' => (string)($w['to'] ?? ''),
                'weight' => (string)($w['weight'] ?? ''),
            ];
        }
        if ($rows !== []) {
            return $rows;
        }
    }
    $from = $page['from'] ?? '';
    $to = $page['to'] ?? '';
    if ($from !== '' && $from !== null && $to !== '' && $to !== null) {
        return [['from' => (string)$from, 'to' => (string)$to, 'weight' => '']];
    }

    return [['from' => '', 'to' => '', 'weight' => '']];
}

/**
 * Parse time windows from a posted playlist row.
 *
 * @return list<array{from_min:int,to_min:int,weight?:int}>
 */
function rotation_parse_page_windows_from_row(array $row): array
{
    $windows = [];
    $raw = $row['windows'] ?? null;
    if (is_array($raw)) {
        foreach ($raw as $w) {
            if (!is_array($w)) {
                continue;
            }
            $fromMin = rotation_parse_time($w['from'] ?? null);
            $toMin = rotation_parse_time($w['to'] ?? null);
            if ($fromMin !== null && $toMin !== null) {
                $entry = ['from_min' => $fromMin, 'to_min' => $toMin];
                $wRaw = trim((string)($w['weight'] ?? ''));
                if ($wRaw !== '') {
                    $wt = max(1, min(20, (int)$wRaw));
                    if ($wt > 1) {
                        $entry['weight'] = $wt;
                    }
                }
                $windows[] = $entry;
            }
        }
    }
    if ($windows === []) {
        $fromMin = rotation_parse_time($row['from'] ?? null);
        $toMin = rotation_parse_time($row['to'] ?? null);
        if ($fromMin !== null && $toMin !== null) {
            $windows[] = ['from_min' => $fromMin, 'to_min' => $toMin];
        }
    }

    return $windows;
}

/** @param list<array{from_min:int,to_min:int,weight?:int}> $ranges */
function rotation_store_window_fields(array $ranges): array
{
    if ($ranges === []) {
        return [];
    }
    $serialize = static function (array $w): array {
        $out = [
            'from' => rotation_format_time_value($w['from_min']),
            'to' => rotation_format_time_value($w['to_min']),
        ];
        if (!empty($w['weight']) && (int)$w['weight'] > 1) {
            $out['weight'] = (int)$w['weight'];
        }

        return $out;
    };
    if (count($ranges) === 1) {
        $one = $serialize($ranges[0]);
        if (isset($one['weight'])) {
            return ['windows' => [$one]];
        }

        return ['from' => $one['from'], 'to' => $one['to']];
    }

    return ['windows' => array_map($serialize, $ranges)];
}

/** Whether a playlist row is inside its optional schedule (weekdays + time windows). */
function rotation_page_in_window(array $page, DateTimeInterface|int|null $now = null): bool
{
    if (!$now instanceof DateTimeInterface) {
        if (is_int($now)) {
            $now = rotation_now()->setTime($now, 0);
        } else {
            $now = rotation_now();
        }
    }
    if (!rotation_page_weekdays_active($page, $now)) {
        return false;
    }
    $windows = rotation_page_window_ranges($page);
    if ($windows === []) {
        return true;
    }
    $nowMin = rotation_minutes_since_midnight($now);
    foreach ($windows as $w) {
        if (rotation_minutes_in_range((int)$w['from_min'], (int)$w['to_min'], $nowMin)) {
            return true;
        }
    }

    return false;
}

/**
 * Admin “Plays now” snapshot — which saved playlist rows are eligible at this moment.
 *
 * @return array{
 *   screen:string,
 *   now:string,
 *   timezone:string,
 *   weekday:string,
 *   blank:bool,
 *   calendar_override:?array<string,mixed>,
 *   weighted:bool,
 *   shuffle:bool,
 *   eligible_count:int,
 *   rows:list<array<string,mixed>>,
 *   playing_labels:list<string>
 * }
 */
function rotation_schedule_snapshot(string $screen = 'main', ?DateTimeInterface $now = null): array
{
    require_once __DIR__ . '/slides_lib.php';
    require_once __DIR__ . '/rotation_calendar_lib.php';

    $screen = rotation_normalize_screen_key($screen);
    $now = $now ?? rotation_now();
    $settings = rotation_screen_settings($screen);
    $calOverride = rotation_calendar_override_status($screen, $now);
    $effective = rotation_screen_effective_pages($screen);
    $active = rotation_screen_active_pages($screen);
    $activeUrls = [];
    foreach ($active as $p) {
        if (!is_array($p)) {
            continue;
        }
        $u = trim((string)($p['url'] ?? ''));
        if ($u !== '') {
            $activeUrls[$u] = true;
        }
    }

    $rows = [];
    $playingLabels = [];
    foreach ($effective as $page) {
        if (!is_array($page)) {
            continue;
        }
        $url = trim((string)($page['url'] ?? ''));
        if ($url === '') {
            continue;
        }
        $skipped = !empty($page['off']);
        $inWindow = rotation_page_in_window($page, $now);
        $onWall = isset($activeUrls[$url]);
        $schedLabel = rotation_page_schedule_label($page);
        $status = 'idle';
        $reason = '';
        if ($skipped) {
            $status = 'skipped';
            $reason = 'Skip checked';
        } elseif (!$onWall) {
            $status = 'filtered';
            $reason = 'Not on wall (slide schedule, missing file, or seasonal skip)';
        } elseif (!$inWindow) {
            $status = 'scheduled';
            $reason = $schedLabel !== '' ? "Outside window ({$schedLabel})" : 'Outside time window';
        } else {
            $status = 'playing';
            $label = rotation_page_label($url);
            $playingLabels[] = $label;
        }
        $rows[] = [
            'label' => rotation_page_label($url),
            'url' => $url,
            'dwell' => rotation_page_dwell($page),
            'weight' => rotation_page_effective_weight($page, $now),
            'weight_label' => rotation_page_weight_snapshot_label($page, $now),
            'schedule' => $schedLabel,
            'status' => $status,
            'reason' => $reason,
            'in_window' => $inWindow,
            'on_wall' => $onWall,
        ];
    }

    $weighted = !empty($settings['weighted']);
    if ($weighted && $playingLabels !== []) {
        $totalWeight = 0;
        foreach ($rows as $row) {
            if (($row['status'] ?? '') === 'playing') {
                $totalWeight += (int)($row['weight'] ?? 1);
            }
        }
        if ($totalWeight > 0) {
            foreach ($rows as $i => $row) {
                if (($row['status'] ?? '') !== 'playing') {
                    continue;
                }
                $rows[$i]['weight_pct'] = round(((int)($row['weight'] ?? 1) / $totalWeight) * 100, 1);
            }
        }
    }

    return [
        'screen' => $screen,
        'now' => $now->format(rotation_screen_clock_24h($screen) ? 'H:i' : 'g:i A'),
        'timezone' => rotation_timezone(),
        'weekday' => $now->format('l'),
        'blank' => rotation_screen_blank_active($screen),
        'calendar_override' => $calOverride,
        'weighted' => !empty($settings['weighted']),
        'shuffle' => !empty($settings['shuffle']),
        'eligible_count' => count($playingLabels),
        'rows' => $rows,
        'playing_labels' => $playingLabels,
    ];
}

/** Inside the configured off window (supports overnight, e.g. off 23 / on 6). */
function rotation_in_off_window(int $offHour, int $onHour, ?int $hour = null): bool
{
    if ($offHour === $onHour) {
        return false;
    }
    $hour = $hour ?? rotation_current_hour();
    if ($offHour < $onHour) {
        return $hour >= $offHour && $hour < $onHour;
    }

    return $hour >= $offHour || $hour < $onHour;
}

/** @deprecated Use rotation_in_off_window() */
function rotation_cec_should_standby(int $offHour, int $onHour, ?int $hour = null): bool
{
    return rotation_in_off_window($offHour, $onHour, $hour);
}

function rotation_cec_revision(string $screen = 'main'): string
{
    $screen = rotation_normalize_screen_key($screen);
    $cec = rotation_screen_settings($screen)['cec'];
    $mtime = is_file(cfg_path()) ? (int)filemtime(cfg_path()) : 0;
    $blob = json_encode([
        'mtime' => $mtime,
        'screen' => $screen,
        'timezone' => rotation_timezone(),
        'cec' => $cec,
    ], JSON_UNESCAPED_SLASHES);
    return substr(sha1($blob ?: ''), 0, 12);
}

/** @return array<string,mixed> */
function rotation_cec_api_payload(string $screen = 'main'): array
{
    $screen = rotation_normalize_screen_key($screen);
    $tz = rotation_timezone();
    $hour = rotation_current_hour();
    $cec = rotation_screen_settings($screen)['cec'];
    $sched = rotation_screen_settings($screen)['schedule'];
    $standby = rotation_cec_standby_active($cec, $sched);
    return [
        'screen' => $screen,
        'timezone' => $tz,
        'hour' => $hour,
        'cec' => [
            'enabled' => $cec['enabled'],
            'off' => $cec['off'],
            'on' => $cec['on'],
            'device' => $cec['device'],
            'standby' => $standby,
        ],
        'revision' => rotation_cec_revision($screen),
    ];
}

/** @return array<string, array{name:string,shuffle?:bool,cec?:array<string,mixed>}> */
function rotation_screens(): array
{
    $screens = cfg('rotation.SCREENS', ['main' => 'Main Display']);
    if (!is_array($screens) || $screens === []) {
        return ['main' => ['name' => 'Main Display', 'shuffle' => false]];
    }
    $out = [];
    foreach ($screens as $k => $scr) {
        $nk = rotation_normalize_screen_key((string)$k);
        if ($nk === '') {
            continue;
        }
        if (is_string($scr)) {
            $out[$nk] = ['name' => $scr, 'shuffle' => false];
        } elseif (is_array($scr)) {
            $name = trim((string)($scr['name'] ?? ''));
            $entry = ['name' => $name !== '' ? $name : ($nk === 'main' ? 'Main Display' : $nk)];
            if (!empty($scr['shuffle'])) {
                $entry['shuffle'] = true;
            }
            $sched = rotation_schedule_from_screen($scr);
            if ($sched['enabled']) {
                $entry['schedule'] = [
                    'enabled' => true,
                    'off' => $sched['off'],
                    'on' => $sched['on'],
                ];
                if (array_key_exists('weekdays', $sched)) {
                    $entry['schedule']['weekdays'] = $sched['weekdays'];
                }
            }
            $cec = rotation_cec_from_screen($scr);
            if ($cec['enabled']) {
                $entry['cec'] = [
                    'enabled' => true,
                    'off' => $cec['off'],
                    'on' => $cec['on'],
                    'device' => $cec['device'],
                ];
            }
            $out[$nk] = $entry;
        }
    }
    if (!isset($out['main'])) {
        $out = ['main' => ['name' => 'Main Display', 'shuffle' => false]] + $out;
    }
    return $out;
}

/** Whether this display key exists in rotation.SCREENS (main is always registered). */
function rotation_screen_is_registered(string $screen): bool
{
    $screen = rotation_normalize_screen_key($screen);
    if ($screen === 'main') {
        return true;
    }
    foreach (rotation_screens() as $k => $_) {
        if (rotation_normalize_screen_key((string)$k) === $screen) {
            return true;
        }
    }

    return false;
}

/**
 * Registered display keys that look like typos of an unknown ?screen= value.
 *
 * @return list<string>
 */
function rotation_similar_screen_keys(string $screen, int $maxDistance = 2): array
{
    $screen = rotation_normalize_screen_key($screen);
    if ($screen === '' || $screen === 'main') {
        return [];
    }
    $out = [];
    foreach (array_keys(rotation_screens()) as $k) {
        $key = rotation_normalize_screen_key((string)$k);
        if ($key === '' || $key === $screen) {
            continue;
        }
        if (levenshtein($screen, $key) <= $maxDistance) {
            $out[] = $key;
        }
    }
    sort($out);

    return $out;
}

/** @return list<array<string,mixed>> Saved pages for one screen only (no fallback). */
function rotation_screen_own_pages(string $screen = 'main'): array
{
    require_once __DIR__ . '/rotation_pages_store_lib.php';
    $screen = rotation_normalize_screen_key($screen);
    rotation_pages_store_migrate_all_from_settings();

    return rotation_pages_store_read($screen);
}

/** URLs managed by slide/photo deploy sync (not standalone board pages). */
function rotation_is_managed_media_url(string $url): bool
{
    $url = trim($url);

    return $url !== ''
        && (rotation_is_legacy_slides_url($url)
            || rotation_is_slide_url($url)
            || rotation_is_any_rotator_url($url));
}

/** @param list<array<string,mixed>> $pages */
function rotation_playlist_has_board_pages(array $pages): bool
{
    foreach ($pages as $page) {
        if (!is_array($page)) {
            continue;
        }
        $url = trim((string)($page['url'] ?? ''));
        if ($url === '') {
            continue;
        }
        if (!rotation_is_managed_media_url($url)) {
            return true;
        }
    }

    return false;
}

/**
 * Baseline playlist before per-display overrides (legacy rotation.PAGES or starter set).
 *
 * @return list<array<string,mixed>>
 */
function rotation_inherited_playlist_pages(string $screen = 'main'): array
{
    $screen = rotation_normalize_screen_key($screen);
    if ($screen !== 'main') {
        return rotation_inherited_playlist_pages('main');
    }
    $legacy = cfg('rotation.PAGES', []);
    if (is_array($legacy) && $legacy !== []) {
        return $legacy;
    }

    return rotation_starter_pages();
}

/** @param list<array<string,mixed>> $pages @return list<array<string,mixed>> */
function rotation_playlist_media_pages(array $pages): array
{
    return array_values(array_filter($pages, static function ($page) {
        if (!is_array($page)) {
            return false;
        }
        $url = trim((string)($page['url'] ?? ''));

        return rotation_is_managed_media_url($url);
    }));
}

/**
 * When a display's saved playlist is slide/photo-only, merge in board pages from the
 * inherited baseline so deploy does not replace the whole rotation with media entries.
 *
 * @param list<array<string,mixed>> $own
 * @return list<array<string,mixed>>
 */
function rotation_combine_inherited_boards_with_own_media(string $screen, array $own): array
{
    $screen = rotation_normalize_screen_key($screen);
    $template = rotation_inherited_playlist_pages($screen);
    $ownMedia = rotation_playlist_media_pages($own);
    if ($ownMedia === []) {
        return rotation_playlist_has_board_pages($own) ? $own : $template;
    }

    $out = [];
    $mediaInserted = false;
    foreach ($template as $page) {
        if (!is_array($page)) {
            continue;
        }
        $url = trim((string)($page['url'] ?? ''));
        if (rotation_is_managed_media_url($url)) {
            if (!$mediaInserted) {
                foreach ($ownMedia as $mediaPage) {
                    $out[] = $mediaPage;
                }
                $mediaInserted = true;
            }
            continue;
        }
        $out[] = $page;
    }
    if (!$mediaInserted) {
        foreach ($ownMedia as $mediaPage) {
            $out[] = $mediaPage;
        }
    }

    return $out;
}

/**
 * Playlist that actually plays on a display — resolves mirrors, legacy PAGES, starter pages,
 * and media-only saved playlists that would otherwise hide inherited boards.
 *
 * @return list<array<string,mixed>>
 */
function rotation_resolved_playlist_pages(string $screen = 'main'): array
{
    $screen = rotation_normalize_screen_key($screen);
    $own = rotation_screen_own_pages($screen);
    if ($own === []) {
        if ($screen !== 'main') {
            // Unknown ?screen= keys must not silently inherit main (typo → wrong playlist).
            if (!rotation_screen_is_registered($screen)) {
                return [];
            }

            return rotation_resolved_playlist_pages('main');
        }

        return rotation_strip_retired_pages(rotation_inherited_playlist_pages('main'));
    }
    if (!rotation_playlist_has_board_pages($own)) {
        return rotation_strip_retired_pages(
            rotation_combine_inherited_boards_with_own_media($screen, $own)
        );
    }

    return rotation_strip_retired_pages($own);
}

/**
 * Playlist rows to use when syncing photos or slides onto a display.
 * When a screen has no saved playlist yet (mirrors main or uses starter pages),
 * start from what actually plays there so sync does not drop inherited entries.
 *
 * @return list<array<string,mixed>>
 */
function rotation_sync_source_pages(string $screen = 'main'): array
{
    return rotation_resolved_playlist_pages($screen);
}

/**
 * Build playlist rows from admin POST for one screen.
 *
 * @param array<string,mixed> $rawRows raw $_POST rows keyed by index
 * @return list<array<string,mixed>>
 */
function rotation_merge_pages_from_post(string $screen, array $rawRows): array
{
    require_once __DIR__ . '/users_lib.php';
    $screen = rotation_normalize_screen_key($screen);
    if ($screen === '') {
        return [];
    }
    require_once __DIR__ . '/rotation_pages_store_lib.php';
    $existing = rotation_pages_store_read($screen);
    $parsed = rotation_parse_pages_rows($rawRows);
    if (admin_is_super()) {
        return $parsed;
    }
    $postedUrls = [];
    foreach ($parsed as $row) {
        $url = trim((string)($row['url'] ?? ''));
        if ($url !== '') {
            $postedUrls[$url] = true;
        }
    }
    $kept = [];
    foreach ($existing as $entry) {
        if (!is_array($entry)) {
            continue;
        }
        $url = trim((string)($entry['url'] ?? ''));
        if ($url === '' || isset($postedUrls[$url])) {
            continue;
        }
        if (!admin_entry_visible($entry)) {
            $kept[] = $entry;
            continue;
        }
        $owner = admin_entry_owner($entry);
        $uid = admin_user_id();
        if ($owner !== null && $owner !== '' && $owner !== $uid) {
            $kept[] = $entry;
        }
    }
    $out = [];
    foreach ($parsed as $row) {
        $url = trim((string)($row['url'] ?? ''));
        $postRow = null;
        foreach ($rawRows as $raw) {
            if (!is_array($raw)) {
                continue;
            }
            if (trim((string)($raw['url'] ?? '')) === $url) {
                $postRow = admin_normalize_form_row($raw);
                break;
            }
        }
        $prev = null;
        foreach ($existing as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            if (trim((string)($entry['url'] ?? '')) === $url) {
                $prev = $entry;
                break;
            }
        }
        $out[] = admin_finalize_entry($row, $prev, $postRow ?? $row);
    }

    return array_merge($out, $kept);
}

/** Where a display's playlist rows come from: own file, mirror main, legacy main, or starter. */
function rotation_screen_playlist_source(string $screen = 'main'): string
{
    $screen = rotation_normalize_screen_key($screen);
    if ($screen !== 'main' && !rotation_screen_is_registered($screen)) {
        return 'unknown';
    }
    if (rotation_screen_own_pages($screen) !== []) {
        return 'own';
    }
    if ($screen !== 'main') {
        return 'mirror_main';
    }
    $legacy = cfg('rotation.PAGES', []);
    if (is_array($legacy) && $legacy !== []) {
        return 'legacy_main';
    }

    return 'starter';
}

/** @return list<array<string,mixed>> Pages that will play on the wall (matches board.php). */
function rotation_screen_effective_pages(string $screen = 'main'): array
{
    require_once __DIR__ . '/rotation_calendar_lib.php';
    $override = rotation_calendar_override_pages($screen);
    if ($override !== null) {
        return $override;
    }

    return rotation_resolved_playlist_pages($screen);
}

/** @return list<array<string,mixed>> */
function rotation_screen_pages(string $screen = 'main'): array
{
    return rotation_screen_effective_pages($screen);
}

function rotation_screen_preview_url(string $screen = 'main'): string
{
    $screen = preg_replace('/[^a-z0-9_\-]/i', '', $screen);
    if ($screen === '' || $screen === 'main') {
        return 'player.php';
    }
    return 'player.php?screen=' . rawurlencode($screen);
}

function rotation_screen_kiosk_url(string $screen = 'main'): string
{
    $screen = preg_replace('/[^a-z0-9_\-]/i', '', $screen);
    if ($screen === '' || $screen === 'main') {
        return 'board.php';
    }
    return 'board.php?screen=' . rawurlencode($screen);
}

/** Whether a rotation playlist URL targets lake.php. */
function rotation_page_url_is_lake(string $url): bool
{
    $url = trim($url);
    if ($url === '' || strcasecmp($url, 'lake.php') === 0) {
        return true;
    }
    if (preg_match('~^lake\.php(?:[?#]|$)~i', $url) === 1) {
        return true;
    }
    $path = (string)(parse_url($url, PHP_URL_PATH) ?? '');

    return preg_match('~(?:^|/)lake\.php$~i', $path) === 1;
}

/** Whether a rotation playlist URL targets sports.php. */
function rotation_page_url_is_sports(string $url): bool
{
    $url = trim($url);
    if ($url === '' || strcasecmp($url, 'sports.php') === 0) {
        return true;
    }
    if (preg_match('~^sports\.php(?:[?#]|$)~i', $url) === 1) {
        return true;
    }
    $path = (string)(parse_url($url, PHP_URL_PATH) ?? '');

    return preg_match('~(?:^|/)sports\.php$~i', $path) === 1;
}

/** Whether a rotation playlist URL targets webcam.php. */
function rotation_page_url_is_webcam(string $url): bool
{
    $url = trim($url);
    if ($url === '' || strcasecmp($url, 'webcam.php') === 0) {
        return true;
    }
    if (preg_match('~^webcam\.php(?:[?#]|$)~i', $url) === 1) {
        return true;
    }
    $path = (string)(parse_url($url, PHP_URL_PATH) ?? '');

    return preg_match('~(?:^|/)webcam\.php$~i', $path) === 1;
}

/** Whether a rotation playlist URL targets splunk.php REST panels (retired — use splunkdash.php). */
function rotation_page_url_is_splunk_panels(string $url): bool
{
    $url = trim($url);
    if ($url === '' || strcasecmp($url, 'splunk.php') === 0) {
        return true;
    }
    if (preg_match('~^splunk\.php(?:[?#]|$)~i', $url) === 1) {
        return true;
    }
    $path = (string)(parse_url($url, PHP_URL_PATH) ?? '');

    return preg_match('~(?:^|/)splunk\.php$~i', $path) === 1;
}

/** Whether a playlist URL is omitted from rotation for seasonal/offline auto-skip (lake, sports, webcam). */
function rotation_page_seasonal_skip(string $url, string $screen = 'main', bool $forceWebcamProbe = true, bool $liveNetwork = true): bool
{
    $url = trim($url);
    if ($url === '') {
        return false;
    }
    if (rotation_page_url_is_splunk_panels($url)) {
        return true;
    }
    if (rotation_page_url_is_lake($url)) {
        if (!$liveNetwork) {
            return false;
        }
        $lib = __DIR__ . '/lake_lib.php';
        if (!is_file($lib)) {
            return false;
        }
        require_once $lib;

        return lake_buoy_skip_rotation();
    }
    if (rotation_page_url_is_sports($url)) {
        if (!$liveNetwork) {
            return false;
        }
        $lib = __DIR__ . '/sports_lib.php';
        if (!is_file($lib)) {
            return false;
        }
        require_once $lib;

        return sports_skip_rotation($screen);
    }
    if (rotation_page_url_is_webcam($url)) {
        $lib = __DIR__ . '/webcam_lib.php';
        if (!is_file($lib)) {
            return false;
        }
        require_once $lib;

        return webcam_skip_rotation($url, $liveNetwork && $forceWebcamProbe, !$liveNetwork);
    }
    if (preg_match('~(?:^|/)announce\.php$~i', (string)(parse_url($url, PHP_URL_PATH) ?? ''))) {
        $lib = __DIR__ . '/announce_lib.php';
        if (!is_file($lib)) {
            return false;
        }
        require_once $lib;

        return announce_skip_rotation($url);
    }

    return false;
}

/** @return list<array<string,mixed>> Active pages for the rotation shell (url set, dwell > 0, not skipped). */
function rotation_screen_active_pages(string $screen = 'main', bool $applySeasonalSkip = true, bool $forceWebcamProbe = true, bool $liveNetwork = true): array
{
    static $cache = [];

    require_once __DIR__ . '/slides_lib.php';
    $screen = rotation_normalize_screen_key($screen);
    $cacheKey = $screen . "\0" . ($applySeasonalSkip ? '1' : '0') . "\0" . ($forceWebcamProbe ? '1' : '0') . "\0" . ($liveNetwork ? '1' : '0');
    if (array_key_exists($cacheKey, $cache)) {
        return $cache[$cacheKey];
    }
    $scopeUid = null;
    if ($screen !== 'main') {
        require_once __DIR__ . '/users_lib.php';
        $scopeUid = users_screen_assignments()[$screen] ?? null;
    }

    $slideDeck = cfg('slides.SLIDES', []);
    if (!is_array($slideDeck)) {
        $slideDeck = [];
    }
    // Match registry boards: ownerless slides are global on the wall; only owned
    // slides are scoped to the display assignee (admin_filter_list_for_scope would
    // incorrectly hide every Super-only / ownerless slide on operator displays).
    if ($scopeUid !== null) {
        require_once __DIR__ . '/users_lib.php';
        $slideDeck = admin_filter_list_for_kiosk_scope($slideDeck, $scopeUid);
    }
    $activeSlides = slides_active_entries($slideDeck, null, $screen);
    $activeFiles = [];
    foreach ($activeSlides as $slide) {
        if (!slide_on_screen($slide, $screen)) {
            continue;
        }
        $activeFiles[(string)$slide['file']] = true;
    }

    $effective = rotation_screen_effective_pages($screen);
    $hasSlideEntries = false;
    foreach ($effective as $p) {
        if (!is_array($p)) {
            continue;
        }
        if (rotation_is_slide_url(trim((string)($p['url'] ?? '')))) {
            $hasSlideEntries = true;
            break;
        }
    }

    $cache[$cacheKey] = array_values(array_filter(
        $effective,
        static function ($p) use ($activeFiles, $hasSlideEntries, $screen, $applySeasonalSkip, $forceWebcamProbe, $liveNetwork) {
            if (!is_array($p)
                || trim((string)($p['url'] ?? '')) === ''
                || rotation_page_dwell($p) <= 0
                || !empty($p['off'])) {
                return false;
            }
            $url = trim((string)($p['url'] ?? ''));
            if ($hasSlideEntries && rotation_is_legacy_slides_url($url)) {
                return false;
            }
            $file = slide_rotation_parse_file($url);
            if ($file === null) {
                if ($applySeasonalSkip && rotation_page_seasonal_skip($url, $screen, $forceWebcamProbe, $liveNetwork)) {
                    return false;
                }
                if (!signage_profile_rotation_url_allowed($url)) {
                    return false;
                }

                return true;
            }

            return isset($activeFiles[$file]);
        }
    ));

    return $cache[$cacheKey];
}

/** @return list<array<string,mixed>> */
function rotation_pages_labeled(array $pages): array
{
    return array_values(array_map(static function ($p) {
        if (!is_array($p)) {
            return $p;
        }
        $url = trim((string)($p['url'] ?? ''));

        return $p + ['label' => rotation_page_label($url)];
    }, $pages));
}

/** Fingerprint of the saved rotation config for one screen — used by board.php polling. */
function rotation_config_revision(string $screen = 'main'): string
{
    $screen = rotation_normalize_screen_key($screen);
    $settings = rotation_screen_settings($screen);
    $mtime = is_file(cfg_path()) ? (int)filemtime(cfg_path()) : 0;
    require_once __DIR__ . '/rotation_pages_store_lib.php';
    $pagesPath = rotation_pages_store_path($screen);
    $pagesMtime = ($pagesPath !== null && is_file($pagesPath)) ? (int)filemtime($pagesPath) : 0;
    $activeUrls = array_values(array_filter(array_map(
        static function ($p) {
            if (!is_array($p)) {
                return '';
            }

            return trim((string)($p['url'] ?? ''));
        },
        rotation_screen_active_pages($screen, true, false, false)
    )));
    $blob = json_encode([
        'mtime' => $mtime,
        'pages_mtime' => $pagesMtime,
        'screen' => $screen,
        'page_urls' => $activeUrls,
        'shuffle' => $settings['shuffle'] && !$settings['weighted'],
        'show_ticker' => $settings['show_ticker'],
        'show_clock' => $settings['show_clock'],
        'clock_24h' => rotation_screen_clock_24h($screen),
        'show_debug' => $settings['show_debug'],
        'keyboard_nav' => $settings['keyboard_nav'],
        'weighted' => $settings['weighted'],
        'schedule' => $settings['schedule'],
        'cec' => $settings['cec'],
        'fade_ms' => $settings['fade_ms'],
        'settle_ms' => $settings['settle_ms'],
        'hang_ms' => $settings['hang_ms'],
        'theme' => $settings['theme'],
        'font_pack' => $settings['font_pack'],
        'emergency' => (static function () {
            require_once __DIR__ . '/emergency_lib.php';

            return emergency_revision_blob();
        })(),
        'calendar_overrides' => (static function () use ($screen) {
            require_once __DIR__ . '/rotation_calendar_lib.php';

            return rotation_calendar_overrides($screen);
        })(),
    ], JSON_UNESCAPED_SLASHES);
    return substr(sha1($blob ?: ''), 0, 12);
}

/**
 * Runtime payload for board.php render + ?api=1 polling.
 * @return array<string,mixed>
 */
function rotation_screen_runtime(string $screen = 'main'): array
{
    $screen = rotation_normalize_screen_key($screen);
    $settings = rotation_screen_settings($screen);
    $blank = rotation_screen_blank_active($screen);
    require_once __DIR__ . '/rotation_calendar_lib.php';
    $calendarOverride = rotation_calendar_override_status($screen);

    $runtime = [
        'screen' => $screen,
        'screen_registered' => rotation_screen_is_registered($screen),
        'playlist_source' => rotation_screen_playlist_source($screen),
        'similar_screens' => rotation_similar_screen_keys($screen),
        'timezone' => rotation_timezone(),
        'pages' => rotation_pages_labeled(rotation_screen_active_pages($screen, true, false, false)),
        'shuffle' => $settings['shuffle'] && !$settings['weighted'],
        'weighted' => $settings['weighted'],
        'show_ticker' => rotation_screen_ticker_enabled($screen),
        'show_clock' => $settings['show_clock'],
        'clock_24h' => rotation_screen_clock_24h($screen),
        'show_debug' => $settings['show_debug'],
        'keyboard_nav' => $settings['keyboard_nav'],
        'schedule' => $settings['schedule'],
        'blank' => $blank,
        'calendar_override' => $calendarOverride,
        'fade_ms' => $settings['fade_ms'],
        'settle_ms' => $settings['settle_ms'],
        'hang_ms' => $settings['hang_ms'],
        'hero_strip' => $settings['hero_strip'],
        'theme' => $settings['theme'],
        'font_pack' => $settings['font_pack'],
        'revision' => rotation_config_revision($screen),
    ];
    require_once __DIR__ . '/emergency_lib.php';

    return emergency_apply_runtime($runtime, $screen);
}

/** Default playlist when nothing is configured yet (matches board.php fallback). */
function rotation_starter_pages(): array
{
    $pages = [
        ['url' => 'weather.php',   'dwell' => 180],
        ['url' => 'lake.php',    'dwell' => 60,  'from' => 7,  'to' => 22],
        ['url' => 'photo.php',   'dwell' => 60,  'from' => 14, 'to' => 23],
        ['url' => 'webcam.php?cam=grpm', 'dwell' => 120, 'from' => 7, 'to' => 22],
        ['url' => 'air.php',     'dwell' => 60,  'from' => 6,  'to' => 22],
        ['url' => 'webcam.php?cam=grandhaven', 'dwell' => 120, 'from' => 7, 'to' => 22],
        ['url' => 'sports.php',  'dwell' => 75,  'from' => 8,  'to' => 23],
        ['url' => 'glance.php',  'dwell' => 90,  'from' => 6,  'to' => 21],
        ['url' => 'calendar.php',  'dwell' => 90,  'from' => 6,  'to' => 21],
        ['url' => 'homelab.php', 'dwell' => 45],
        ['url' => 'traffic.php', 'dwell' => 90,  'from' => 6,  'to' => 20],
        ['url' => 'camwall.php', 'dwell' => 90, 'from' => 6, 'to' => 20],
    ];

    return array_values(array_filter(
        $pages,
        static fn(array $p): bool => signage_profile_rotation_url_allowed((string)($p['url'] ?? ''))
    ));
}

/**
 * Parse rotation playlist JSON from admin save (avoids PHP max_input_vars truncation).
 *
 * @return array<string,list<array<string,mixed>>>|null screen key => raw rows, or null if invalid
 */
function rotation_pages_from_json_string(string $raw): ?array
{
    $raw = trim($raw);
    if ($raw === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return null;
    }
    $out = [];
    foreach ($decoded as $screen => $rows) {
        $screen = rotation_normalize_screen_key((string)$screen);
        if ($screen === '' || !is_array($rows)) {
            continue;
        }
        $out[$screen] = $rows;
    }

    return $out;
}

/** Drop rotation rows that target retired webcam keys (e.g. discontinued feeds). */
function rotation_strip_retired_webcam_pages(array $pages): array
{
    require_once __DIR__ . '/webcam_lib.php';

    return array_values(array_filter($pages, static function ($page) {
        if (!is_array($page)) {
            return false;
        }
        $url = trim((string)($page['url'] ?? ''));

        return $url !== '' && !webcam_rotation_url_is_retired($url);
    }));
}

/** Drop rotation rows that target splunk.php REST panel walls (retired). */
function rotation_strip_retired_splunk_panel_pages(array $pages): array
{
    return array_values(array_filter($pages, static function ($page) {
        if (!is_array($page)) {
            return false;
        }
        $url = trim((string)($page['url'] ?? ''));

        return $url !== '' && !rotation_page_url_is_splunk_panels($url);
    }));
}

/** Drop rotation rows for retired boards (webcams, Splunk REST panels, …). */
function rotation_strip_retired_pages(array $pages): array
{
    return rotation_strip_retired_splunk_panel_pages(
        rotation_strip_retired_webcam_pages($pages)
    );
}

/** Parse posted rotation page rows from admin forms. @return list<array<string,mixed>> */
function rotation_parse_pages_rows(array $rows): array
{
    $outV = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $url = trim((string)($row['url'] ?? ''));
        if ($url === '') {
            continue;
        }
        $obj = ['url' => $url];
        $dwell = (int)trim((string)($row['dwell'] ?? ''));
        $obj['dwell'] = $dwell > 0 ? $dwell : 60;
        $windows = rotation_parse_page_windows_from_row($row);
        $obj = array_merge($obj, rotation_store_window_fields($windows));
        $weekdaysPosted = rotation_weekdays_from_post_row($row);
        if ($weekdaysPosted !== null) {
            $normalizedDays = rotation_normalize_weekdays_list($weekdaysPosted);
            if ($normalizedDays !== [] && count($normalizedDays) < 7) {
                $obj['weekdays'] = $normalizedDays;
            }
        }
        $wRaw = trim((string)($row['weight'] ?? ''));
        if ($wRaw !== '') {
            $w = max(1, min(20, (int)$wRaw));
            if ($w > 1) {
                $obj['weight'] = $w;
            }
        }
        if (($row['off'] ?? '') !== '') {
            $obj['off'] = true;
        }
        $outV[] = $obj;
    }

    return rotation_strip_retired_pages($outV);
}

/** Dwell seconds for one playlist row — missing/zero defaults to 60. */
function rotation_page_dwell(array $page): int
{
    $dwell = (int)($page['dwell'] ?? 0);

    return $dwell > 0 ? $dwell : 60;
}

/**
 * Carry playlist metadata when slide/photo deploy sync rebuilds rows.
 * @param array<string,mixed> $page
 * @param array<string,mixed> $prev
 * @return array<string,mixed>
 */
function rotation_merge_page_meta(array $page, array $prev): array
{
    if (!empty($prev['windows']) && is_array($prev['windows'])) {
        $page['windows'] = $prev['windows'];
        unset($page['from'], $page['to']);
    } else {
        foreach (['from', 'to'] as $col) {
            if (array_key_exists($col, $prev) && $prev[$col] !== '' && $prev[$col] !== null) {
                $page[$col] = $prev[$col];
            }
        }
    }
    if (array_key_exists('weekdays', $prev) && is_array($prev['weekdays']) && $prev['weekdays'] !== []) {
        $page['weekdays'] = $prev['weekdays'];
    }
    if (!empty($prev['off'])) {
        $page['off'] = true;
    }
    $wRaw = trim((string)($prev['weight'] ?? ''));
    if ($wRaw !== '') {
        $w = max(1, min(20, (int)$wRaw));
        if ($w > 1) {
            $page['weight'] = $w;
        }
    }

    return $page;
}

/** Admin tooltip: per-page Weight field (1–20). */
function rotation_weight_tooltip(): string
{
    return 'Slots per weighted cycle when Weighted is on for the display. '
        . 'Blank or 1 = one slot per pass. 2–20 = that many slots (weight 3 ≈ 3× as often as weight 1). '
        . 'Per-window weight (on each time row) overrides this while that window is active. '
        . 'Every in-window board plays at least once before the cycle repeats. '
        . 'Ignored when Weighted is off. Hour windows and Skip still apply.';
}

/** Admin tooltip: display-level Weighted rotation mode. */
function rotation_weighted_mode_tooltip(): string
{
    return 'Builds a shuffled cycle from in-window playlist entries — each entry appears '
        . 'Weight times per cycle (1–20, default 1), so weight 3 is ~3× as often as weight 1. '
        . 'Every board plays at least once before the cycle repeats. '
        . 'Weighted overrides Shuffle when both are checked.';
}

function rotation_page_label(string $url): string
{
    $url = trim($url);
    if ($url === '') {
        return 'New page';
    }

    if (preg_match('/^video\.php\?v=([^&]+)/', $url, $m)) {
        require_once __DIR__ . '/video_lib.php';
        $key = urldecode($m[1]);
        $v = video_registry()[$key] ?? null;
        $title = is_array($v) ? trim((string)($v['title'] ?? '')) : '';
        return 'Video — ' . ($title !== '' ? $title : $key);
    }

    if (preg_match('/^rss\.php\?feed=([^&]+)/', $url, $m)) {
        $key = urldecode($m[1]);
        $feeds = cfg('rss.FEEDS', []);
        $name = is_array($feeds[$key] ?? null) ? trim((string)($feeds[$key]['name'] ?? '')) : '';
        return 'RSS — ' . ($name !== '' ? $name : $key);
    }

    if (preg_match('/^grafana\.php\?d=([^&]+)/', $url, $m)) {
        return 'Grafana — ' . urldecode($m[1]);
    }

    if (preg_match('/^splunkdash\.php\?d=([^&]+)/', $url, $m)) {
        $key = urldecode($m[1]);
        $dashboards = cfg('splunkdash.DASHBOARDS', []);
        $d = is_array($dashboards[$key] ?? null) ? $dashboards[$key] : null;
        $title = is_array($d) ? trim((string)($d['title'] ?? '')) : '';

        return 'Splunk — ' . ($title !== '' ? $title : $key);
    }

    if (preg_match('/^powerbi\.php\?d=([^&]+)/', $url, $m)) {
        require_once __DIR__ . '/powerbi_lib.php';
        $key = urldecode($m[1]);
        $dashboards = powerbi_dashboard_registry();
        $d = is_array($dashboards[$key] ?? null) ? $dashboards[$key] : null;
        $title = is_array($d) ? trim((string)($d['title'] ?? '')) : '';

        return 'Power BI — ' . ($title !== '' ? $title : $key);
    }

    if (preg_match('/^splunk\.php(?:\?d=([^&]+))?/', $url, $m)) {
        $key = isset($m[1]) ? urldecode($m[1]) : 'main';

        return 'Splunk panels (retired)' . ($key !== 'main' ? ' — ' . $key : '');
    }

    if (preg_match('/^zabbix\.php(?:\?d=([^&]+))?/', $url, $m)) {
        require_once __DIR__ . '/zabbix_lib.php';
        $key = isset($m[1]) ? urldecode($m[1]) : (string)(array_key_first(zabbix_pages_config()) ?: 'main');

        return 'Zabbix — ' . zabbix_page_label($key);
    }

    if (preg_match('/^tdx\.php(?:\?d=([^&]+))?/', $url, $m)) {
        require_once __DIR__ . '/tdx_lib.php';
        $key = isset($m[1]) ? urldecode($m[1]) : (string)(array_key_first(tdx_pages_config()) ?: 'main');

        return 'TeamDynamix — ' . tdx_page_label($key);
    }

    if (preg_match('/^tvguide\.php(?:\?d=([^&]+))?/', $url, $m)) {
        require_once __DIR__ . '/tvguide_lib.php';
        $key = isset($m[1]) ? urldecode($m[1]) : 'main';

        return 'TV Guide — ' . tvguide_page_label($key);
    }

    if (preg_match('/^kuma\.php(?:\?d=([^&]+))?/', $url, $m)) {
        require_once __DIR__ . '/kuma_lib.php';
        $key = isset($m[1]) ? urldecode($m[1]) : (string)(array_key_first(kuma_pages_config()) ?: 'main');

        return 'Uptime Kuma — ' . kuma_page_label($key);
    }

    if (preg_match('/^announce\.php(?:\?d=([^&]+))?/', $url, $m)) {
        require_once __DIR__ . '/announce_lib.php';
        $key = isset($m[1]) ? urldecode($m[1]) : (string)(array_key_first(announce_items_registry()) ?: 'main');

        return 'Announcement — ' . announce_item_label($key);
    }

    if (preg_match('/^webcam\.php(?:\?cam=([^&]+))?/i', $url, $m)) {
        require_once __DIR__ . '/webcam_lib.php';
        $key = isset($m[1])
            ? webcam_normalize_key(rawurldecode($m[1]))
            : (string)(array_key_first(webcam_registry()) ?? '');

        return webcam_cam_label($key !== '' ? $key : (string)(array_key_first(webcam_registry()) ?? 'webcam'));
    }

    if (preg_match('/^web\.php(?:\?d=([^&]+))?/', $url, $m)) {
        require_once __DIR__ . '/web_lib.php';
        $key = isset($m[1]) ? urldecode($m[1]) : (string)(array_key_first(web_sites_config()) ?: 'main');

        return 'Web — ' . web_site_label($key);
    }

    require_once __DIR__ . '/slides_lib.php';
    $slideFile = slide_rotation_parse_file($url);
    if ($slideFile !== null) {
        $slide = slide_deck_by_file($slideFile);
        $caption = is_array($slide) ? trim((string)($slide['caption'] ?? '')) : '';
        return 'Slide — ' . ($caption !== '' ? $caption : $slideFile);
    }

    require_once __DIR__ . '/rotator_lib.php';
    $photoFile = rotator_rotation_parse_file($url);
    if ($photoFile !== null) {
        $photo = rotator_deck_by_file($photoFile);
        $caption = is_array($photo) ? trim((string)($photo['caption'] ?? '')) : '';
        return 'Photo — ' . ($caption !== '' ? $caption : $photoFile);
    }
    $photoGroup = rotator_rotation_parse_group($url);
    if ($photoGroup !== null) {
        return 'Photos — group ' . $photoGroup;
    }
    if (rotator_is_legacy_url($url)) {
        return 'Photo rotator (all photos)';
    }

    static $boards = [
        'weather.php' => 'Weather',
        'index.php' => 'Weather',
        'lake.php' => 'Lake Michigan',
        'webcam.php' => 'Webcam',
        'bridgecam.php' => 'Mackinac Bridge cam',
        'photo.php' => 'Photo conditions',
        'air.php' => 'Air & pollen',
        'uv.php' => 'UV index',
        'wotd.php' => 'Word of the day',
        'history.php' => 'This day in history',
        'joke.php' => 'Dad jokes',
        'xkcd.php' => 'XKCD comic',
        'clocks.php' => 'World clocks',
        'sports.php' => 'Sports',
        'calendar.php' => 'Calendar',
        'glance.php' => 'Today at a glance',
        'meals.php' => 'Meal calendar',
        'family.php' => 'Calendar',
        'traffic.php' => 'Traffic map',
        'camwall.php' => 'MDOT Cams',
        'homelab.php' => 'Homelab status',
        'unifi.php' => 'UniFi network',
        'outages.php' => 'Cloud outages',
        'internet.php' => 'Internet infrastructure',
        'attacks.php' => 'Internet attacks',
        'dshieldmap.php' => 'DShield heatmap',
        'dshieldsrc.php' => 'Attack origins',
        'attackports.php' => 'Top attack ports',
        'iodamap.php' => 'Outage map',
        'radar.php' => 'Cloudflare Radar',
        'attackmap.php' => 'Attack map',
        'l3map.php' => 'L3 attack map',
        'hibp.php' => 'Data breaches',
        'cve.php' => 'New CVEs',
        'ransomware.php' => 'Ransomware tracker',
        'phish.php' => 'Phishing & brand threats',
        'signaltrace.php' => 'SignalTrace',
        'rotator.php' => 'Photo rotator',
        'slides.php' => 'Custom slides',
        'rss.php' => 'RSS stories',
        'video.php' => 'Video board',
        'splunkdash.php' => 'Splunk',
        'powerbi.php' => 'Power BI',
        'zabbix.php' => 'Zabbix monitoring',
        'tdx.php' => 'TeamDynamix tickets',
        'tvguide.php' => 'TV Guide',
        'web.php' => 'Website',
    ];

    $base = strtok($url, '?') ?: $url;
    return $boards[$base] ?? $base;
}

/** Board URL for one RSS feed (`rss.php?feed=KEY`). */
function rss_feed_url(string $feedKey): string
{
    $key = preg_replace('/[^a-z0-9_\-]/i', '', $feedKey);

    return 'rss.php?feed=' . rawurlencode($key);
}

/** Admin preview URL for one RSS feed (no ticker, safe bottom inset). */
function rss_preview_url(string $feedKey): string
{
    return signage_board_preview_url(rss_feed_url($feedKey));
}

/** @return array<string,array<string,mixed>> */
function rss_feed_registry(): array
{
    $feeds = cfg('rss.FEEDS', []);
    return is_array($feeds) ? $feeds : [];
}

/** @return array<string,array<string,mixed>> */
function rss_feeds_for_display(): array
{
    require_once __DIR__ . '/users_lib.php';

    return admin_filter_registry_for_display(rss_feed_registry());
}

/** @return array<string,array<string,mixed>> */
function splunkdash_dashboard_registry(): array
{
    $dash = cfg('splunkdash.DASHBOARDS', []);
    return is_array($dash) ? $dash : [];
}

/** @return array<string,array<string,mixed>> */
function splunkdash_dashboards_for_display(): array
{
    require_once __DIR__ . '/users_lib.php';

    return admin_filter_registry_for_display(splunkdash_dashboard_registry());
}

/**
 * Delete an RSS feed entry and drop it from rotation on allowed screens.
 * @return array{ok:bool,key?:string,error?:string}
 */
function rss_delete_feed(string $key): array
{
    require_once __DIR__ . '/users_lib.php';

    $safe = admin_normalize_registry_key($key);
    if ($safe === null) {
        return ['ok' => false, 'error' => 'Invalid feed key.'];
    }

    $registry = rss_feed_registry();
    if (admin_registry_find_entry($registry, $safe) === null) {
        return ['ok' => false, 'error' => 'Feed not found.'];
    }

    if (!cfg_update(function (array $conf) use ($safe): array {
        $registry = $conf['rss.FEEDS'] ?? [];
        if (!is_array($registry)) {
            $registry = [];
        }
        $registry = admin_remove_registry_entry($registry, $safe);
        if ($registry === []) {
            unset($conf['rss.FEEDS']);
        } else {
            $conf['rss.FEEDS'] = $registry;
        }

        return $conf;
    })) {
        return ['ok' => false, 'error' => 'Could not update settings.json.'];
    }
    cfg_reload();

    $cacheFile = SIGNAGE_ROOT . '/cache/rss_' . $safe . '.dat';
    if (is_file($cacheFile)) {
        @unlink($cacheFile);
    }

    $rotationUrl = rss_feed_url($safe);
    foreach (admin_media_rotation_sync_screens() as $screen) {
        $sync = rotation_remove_url($screen, $rotationUrl);
        if ($sync['removed']) {
            rotation_pages_write($sync['screen'], $sync['pages']);
        }
    }
    cfg_reload();

    return ['ok' => true, 'key' => $safe];
}

function splunkdash_normalize_key(string $key): string
{
    $key = preg_replace('/[^a-z0-9_\-]/i', '', $key);

    return $key !== '' ? $key : 'main';
}

function splunkdash_page_url(string $key): string
{
    return 'splunkdash.php?d=' . rawurlencode(splunkdash_normalize_key($key));
}

function splunkdash_preview_url(string $key): string
{
    return signage_board_preview_url(splunkdash_page_url($key));
}

/** Total rotation dwell for one RSS feed pass (per-story seconds × story count). */
function rotation_rss_feed_dwell(array $feed): int
{
    $perStory = (int)($feed['dwell'] ?? cfg('rss.DEFAULT_DWELL', 16));
    $stories = (int)($feed['stories'] ?? cfg('rss.DEFAULT_STORIES', 6));

    return max(30, $perStory * max(1, $stories));
}

/**
 * Quick-add presets for the rotation playlist editor.
 * @return list<array{label:string,url:string,dwell:int,group:string}>
 */
function rotation_quick_add_items(): array
{
    $items = [
        ['label' => 'Weather', 'url' => 'weather.php', 'dwell' => 180, 'group' => 'Boards'],
        ['label' => 'Lake Michigan', 'url' => 'lake.php', 'dwell' => 60, 'group' => 'Boards'],
        ['label' => 'Mackinac Bridge cam', 'url' => 'bridgecam.php', 'dwell' => 90, 'group' => 'Boards'],
        ['label' => 'Photo conditions', 'url' => 'photo.php', 'dwell' => 60, 'group' => 'Boards'],
        ['label' => 'Air & pollen', 'url' => 'air.php', 'dwell' => 60, 'group' => 'Boards'],
        ['label' => 'UV index', 'url' => 'uv.php', 'dwell' => 60, 'group' => 'Boards'],
        ['label' => 'Word of the day', 'url' => 'wotd.php', 'dwell' => 45, 'group' => 'Daily'],
        ['label' => 'This day in history', 'url' => 'history.php', 'dwell' => 60, 'group' => 'Daily'],
        ['label' => 'Dad jokes', 'url' => 'joke.php', 'dwell' => 30, 'group' => 'Daily'],
        ['label' => 'XKCD comic', 'url' => 'xkcd.php', 'dwell' => 45, 'group' => 'Daily'],
        ['label' => 'World clocks', 'url' => 'clocks.php', 'dwell' => 60, 'group' => 'Daily'],
        ['label' => 'Sports', 'url' => 'sports.php', 'dwell' => 75, 'group' => 'Boards'],
        ['label' => 'Calendar', 'url' => 'calendar.php', 'dwell' => 90, 'group' => 'Boards'],
        ['label' => 'Today at a glance', 'url' => 'glance.php', 'dwell' => 75, 'group' => 'Boards'],
        ['label' => 'Meal calendar', 'url' => 'meals.php', 'dwell' => 60, 'group' => 'Boards'],
        ['label' => 'Traffic map', 'url' => 'traffic.php', 'dwell' => 90, 'group' => 'Boards'],
        ['label' => 'MDOT Cams', 'url' => 'camwall.php', 'dwell' => 90, 'group' => 'Boards'],
        ['label' => 'Homelab', 'url' => 'homelab.php', 'dwell' => 45, 'group' => 'Boards'],
        ['label' => 'UniFi network', 'url' => 'unifi.php', 'dwell' => 45, 'group' => 'Boards'],
        ['label' => 'Cloud outages', 'url' => 'outages.php', 'dwell' => 60, 'group' => 'Boards'],
        ['label' => 'Internet infrastructure', 'url' => 'internet.php', 'dwell' => 60, 'group' => 'Boards'],
        ['label' => 'Internet attacks', 'url' => 'attacks.php', 'dwell' => 60, 'group' => 'Boards'],
        ['label' => 'DShield heatmap', 'url' => 'dshieldmap.php', 'dwell' => 60, 'group' => 'Boards'],
        ['label' => 'Attack origins', 'url' => 'dshieldsrc.php', 'dwell' => 60, 'group' => 'Boards'],
        ['label' => 'Top attack ports', 'url' => 'attackports.php', 'dwell' => 60, 'group' => 'Boards'],
        ['label' => 'Outage map', 'url' => 'iodamap.php', 'dwell' => 60, 'group' => 'Boards'],
        ['label' => 'Cloudflare Radar', 'url' => 'radar.php', 'dwell' => 60, 'group' => 'Boards'],
        ['label' => 'Attack map', 'url' => 'attackmap.php', 'dwell' => 75, 'group' => 'Boards'],
        ['label' => 'L3 attack map', 'url' => 'l3map.php', 'dwell' => 75, 'group' => 'Boards'],
        ['label' => 'Data breaches', 'url' => 'hibp.php', 'dwell' => 45, 'group' => 'Boards'],
        ['label' => 'New CVEs', 'url' => 'cve.php', 'dwell' => 45, 'group' => 'Boards'],
        ['label' => 'Ransomware tracker', 'url' => 'ransomware.php', 'dwell' => 60, 'group' => 'Boards'],
        ['label' => 'CISA KEV', 'url' => 'kev.php', 'dwell' => 60, 'group' => 'Boards'],
        ['label' => 'TLS cert expiry', 'url' => 'certexp.php', 'dwell' => 60, 'group' => 'Boards'],
        ['label' => 'Phishing & brand threats', 'url' => 'phish.php', 'dwell' => 60, 'group' => 'Boards'],
        ['label' => 'SignalTrace', 'url' => 'signaltrace.php', 'dwell' => 60, 'group' => 'Boards'],
        ['label' => 'Photo rotator', 'url' => 'rotator.php', 'dwell' => 300, 'group' => 'Media'],
    ];

    require_once __DIR__ . '/webcam_lib.php';
    foreach (webcam_registry() as $key => $cam) {
        if (!is_array($cam)) {
            continue;
        }
        if (!rotation_quick_add_entry_allowed($cam)) {
            continue;
        }
        $name = trim((string)($cam['name'] ?? $key));
        $items[] = [
            'label' => 'Webcam — ' . ($name !== '' ? $name : $key),
            'url' => webcam_cam_url((string)$key),
            'dwell' => webcam_rotation_dwell((string)$key, $cam),
            'group' => 'Boards',
        ];
    }

    $feeds = cfg('rss.FEEDS', []);
    if (is_array($feeds)) {
        foreach ($feeds as $key => $feed) {
            if (!is_array($feed)) {
                continue;
            }
            if (!rotation_quick_add_entry_allowed($feed)) {
                continue;
            }
            $items[] = [
                'label' => 'RSS — ' . trim((string)($feed['name'] ?? $key)),
                'url' => rss_feed_url((string)$key),
                'dwell' => rotation_rss_feed_dwell($feed),
                'group' => 'RSS feeds',
            ];
        }
    }

    require_once __DIR__ . '/video_lib.php';
    foreach (video_registry() as $key => $v) {
        if (!is_array($v)) {
            continue;
        }
        if (!rotation_quick_add_entry_allowed($v)) {
            continue;
        }
        $title = trim((string)($v['title'] ?? ''));
        $live = video_entry_is_live($v);
        $items[] = [
            'label' => 'Video — ' . ($title !== '' ? $title : $key),
            'url' => video_rotation_url($key),
            'dwell' => $live ? max(15, video_live_dwell()) : 60,
            'group' => 'Videos',
        ];
    }

    $dashboards = cfg('grafana.DASHBOARDS', []);
    if (is_array($dashboards)) {
        foreach ($dashboards as $key => $d) {
            if (!is_array($d)) {
                continue;
            }
            if (!rotation_quick_add_entry_allowed($d)) {
                continue;
            }
            $title = trim((string)($d['title'] ?? $key));
            $items[] = [
                'label' => 'Grafana — ' . $title,
                'url' => grafana_page_url((string)$key),
                'dwell' => 60,
                'group' => 'Dashboards',
            ];
        }
    }

    $dashboards = cfg('splunkdash.DASHBOARDS', []);
    if (is_array($dashboards)) {
        foreach ($dashboards as $key => $d) {
            if (!is_array($d)) {
                continue;
            }
            if (!rotation_quick_add_entry_allowed($d)) {
                continue;
            }
            $url = trim((string)($d['url'] ?? ''));
            if ($url === '' || str_contains($url, 'REPLACE')) {
                continue;
            }
            $title = trim((string)($d['title'] ?? $key));
            $items[] = [
                'label' => 'Splunk — ' . $title,
                'url' => splunkdash_page_url((string)$key),
                'dwell' => 60,
                'group' => 'Dashboards',
            ];
        }
    }

    require_once __DIR__ . '/powerbi_lib.php';
    $dashboards = powerbi_dashboard_registry();
    if (is_array($dashboards)) {
        foreach ($dashboards as $key => $d) {
            if (!is_array($d)) {
                continue;
            }
            if (!rotation_quick_add_entry_allowed($d)) {
                continue;
            }
            if (!powerbi_dashboard_is_configured($d)) {
                continue;
            }
            $title = trim((string)($d['title'] ?? $key));
            $items[] = [
                'label' => 'Power BI — ' . $title,
                'url' => powerbi_page_url((string)$key),
                'dwell' => 60,
                'group' => 'Dashboards',
            ];
        }
    }

    require_once __DIR__ . '/zabbix_lib.php';
    foreach (zabbix_pages_config() as $key => $page) {
        if (!is_array($page)) {
            continue;
        }
        if (!rotation_quick_add_entry_allowed($page)) {
            continue;
        }
        if (!empty($page['off'])) {
            continue;
        }
        $title = trim((string)($page['title'] ?? $key));
        $items[] = [
            'label' => 'Zabbix — ' . $title,
            'url' => zabbix_page_url((string)$key),
            'dwell' => 60,
            'group' => 'Monitoring',
        ];
    }

    require_once __DIR__ . '/tdx_lib.php';
    foreach (tdx_pages_config() as $key => $page) {
        if (!is_array($page)) {
            continue;
        }
        if (!rotation_quick_add_entry_allowed($page)) {
            continue;
        }
        if (!empty($page['off'])) {
            continue;
        }
        if ((int)($page['app_id'] ?? 0) <= 0) {
            continue;
        }
        $title = trim((string)($page['title'] ?? $key));
        $items[] = [
            'label' => 'TeamDynamix — ' . $title,
            'url' => tdx_page_url((string)$key),
            'dwell' => 60,
            'group' => 'Monitoring',
        ];
    }

    require_once __DIR__ . '/tvguide_lib.php';
    foreach (tvguide_pages_config() as $key => $page) {
        if (!is_array($page)) {
            continue;
        }
        if (!rotation_quick_add_entry_allowed($page)) {
            continue;
        }
        if (!empty($page['off'])) {
            continue;
        }
        if (tvguide_parse_station_ids($page['stations'] ?? '') === []) {
            continue;
        }
        $title = trim((string)($page['title'] ?? $key));
        $items[] = [
            'label' => 'TV Guide — ' . $title,
            'url' => tvguide_page_url((string)$key),
            'dwell' => 60,
            'group' => 'Media',
        ];
    }

    require_once __DIR__ . '/kuma_lib.php';
    foreach (kuma_pages_config() as $key => $page) {
        if (!is_array($page)) {
            continue;
        }
        if (!rotation_quick_add_entry_allowed($page)) {
            continue;
        }
        if (!empty($page['off'])) {
            continue;
        }
        if (!kuma_page_has_source($page)) {
            continue;
        }
        $title = trim((string)($page['title'] ?? $key));
        $items[] = [
            'label' => 'Uptime Kuma — ' . $title,
            'url' => kuma_page_url((string)$key),
            'dwell' => 45,
            'group' => 'Monitoring',
        ];
    }

    require_once __DIR__ . '/announce_lib.php';
    foreach (announce_items_registry() as $key => $item) {
        if (!is_array($item)) {
            continue;
        }
        if (!rotation_quick_add_entry_allowed($item)) {
            continue;
        }
        if (!empty($item['off']) || !empty($item['strip_only'])) {
            continue;
        }
        $title = trim((string)($item['title'] ?? $key));
        $items[] = [
            'label' => 'Announcement — ' . $title,
            'url' => announce_page_url((string)$key),
            'dwell' => 30,
            'group' => 'Daily',
        ];
    }

    require_once __DIR__ . '/tailscale_lib.php';
    if (tailscale_configured()) {
        $items[] = [
            'label' => 'Tailscale',
            'url' => 'tailscale.php',
            'dwell' => 45,
            'group' => 'Monitoring',
        ];
    }

    require_once __DIR__ . '/ntfy_lib.php';
    $items[] = [
        'label' => 'ntfy alerts',
        'url' => 'ntfy.php',
        'dwell' => 30,
        'group' => 'Monitoring',
    ];

    require_once __DIR__ . '/web_lib.php';
    foreach (web_sites_config() as $key => $site) {
        if (!is_array($site)) {
            continue;
        }
        if (!rotation_quick_add_entry_allowed($site)) {
            continue;
        }
        $title = trim((string)($site['title'] ?? $key));
        $items[] = [
            'label' => 'Web — ' . $title,
            'url' => web_page_url((string)$key),
            'dwell' => 60,
            'group' => 'Dashboards',
        ];
    }

    return array_values(array_filter(
        $items,
        static fn(array $item): bool => rotation_quick_add_url_allowed((string)($item['url'] ?? ''))
    ));
}

/** Map rotation quick-add URL to admin board key (basename without query). */
function rotation_quick_add_board_key(string $url): ?string
{
    $path = parse_url(trim($url), PHP_URL_PATH);
    if (!is_string($path) || $path === '') {
        return null;
    }
    $base = strtolower(basename($path));
    if (!str_ends_with($base, '.php')) {
        return null;
    }

    return preg_replace('/\.php$/', '', $base) ?: null;
}

/** Whether the current user may quick-add this rotation URL (super-only boards excluded for operators). */
function rotation_quick_add_url_allowed(string $url): bool
{
    if (!signage_profile_rotation_url_allowed($url)) {
        return false;
    }
    require_once __DIR__ . '/users_lib.php';
    if (!function_exists('admin_is_authenticated') || !admin_is_authenticated()) {
        return true;
    }
    if (admin_is_super()) {
        return true;
    }
    $board = rotation_quick_add_board_key($url);
    if ($board === null) {
        return true;
    }

    return !in_array($board, ADMIN_SUPER_ONLY_BOARDS, true);
}

/** @param array<string,mixed> $entry */
function rotation_quick_add_entry_allowed(array $entry): bool
{
    if (!function_exists('admin_entry_visible')) {
        require_once __DIR__ . '/users_lib.php';
    }
    if (function_exists('admin_is_super') && admin_is_super()) {
        return true;
    }

    return admin_entry_visible_for_deploy($entry);
}

function rotation_screen_display_name(string $screenKey, array $screens): string
{
    $scr = $screens[$screenKey] ?? null;
    if (is_array($scr)) {
        return (string)($scr['name'] ?? $screenKey);
    }
    return is_string($scr) ? $scr : $screenKey;
}

/**
 * Identity for “is this the same board?” across playlists.
 * Shell query params (noticker, settle, screen, …) are ignored.
 */
function rotation_board_url_identity(string $url): string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }
    $parts = parse_url($url);
    if (!is_array($parts)) {
        return strtolower($url);
    }
    $query = [];
    parse_str((string)($parts['query'] ?? ''), $query);
    foreach (['noticker', 'settle', 'screen', 'theme', 'font', 'frameh', 'clock', 'clockfmt', 'r', '_rs'] as $drop) {
        unset($query[$drop]);
    }
    ksort($query);
    $q = http_build_query($query);
    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    if ($scheme === 'http' || $scheme === 'https') {
        $host = strtolower((string)($parts['host'] ?? ''));
        $path = (string)($parts['path'] ?? '/');
        if ($path === '') {
            $path = '/';
        }

        return $scheme . '://' . $host . $path . ($q !== '' ? '?' . $q : '');
    }
    $path = (string)($parts['path'] ?? $url);
    $base = strtolower(basename($path));
    if ($base === '' || $base === '.' || $base === '/') {
        $base = strtolower(ltrim($path, '/'));
    }

    return $q !== '' ? $base . '?' . $q : $base;
}

/** @param array<string,string> $screenNames */
function rotation_board_export_screen_header(string $key, string $name, array $screenNames): string
{
    $name = trim($name) !== '' ? trim($name) : $key;
    $same = 0;
    foreach ($screenNames as $otherKey => $otherName) {
        $other = trim((string)$otherName) !== '' ? trim((string)$otherName) : (string)$otherKey;
        if ($other === $name) {
            $same++;
        }
    }

    return $same > 1 ? $name . ' (' . $key . ')' : $name;
}

/**
 * One row per available board, plus playlist URLs that are not in the catalog.
 * A screen cell is "yes", "skipped", or empty. Screen count is how many displays include it.
 *
 * @param list<array<string,mixed>> $catalog
 * @param array<string,list<array<string,mixed>>> $screenPages
 * @param array<string,string> $screenNames
 * @return array{headers:list<string>,rows:list<list<string>>}
 */
function rotation_board_assignment_table(array $catalog, array $screenPages, array $screenNames): array
{
    $screenKeys = array_keys($screenNames);
    /** @var array<string,array{group:string,label:string,url:string}> $index */
    $index = [];
    foreach ($catalog as $item) {
        if (!is_array($item)) {
            continue;
        }
        $url = trim((string)($item['url'] ?? ''));
        $id = rotation_board_url_identity($url);
        if ($id === '' || isset($index[$id])) {
            continue;
        }
        $group = trim((string)($item['group'] ?? ''));
        $label = trim((string)($item['label'] ?? ''));
        $index[$id] = [
            'group' => $group !== '' ? $group : 'Boards',
            'label' => $label !== '' ? $label : $url,
            'url' => $url,
        ];
    }

    /** @var array<string,array<string,string>> $assigned */
    $assigned = [];
    foreach ($screenKeys as $sk) {
        foreach ($screenPages[$sk] ?? [] as $page) {
            if (!is_array($page)) {
                continue;
            }
            $url = trim((string)($page['url'] ?? ''));
            $id = rotation_board_url_identity($url);
            if ($id === '') {
                continue;
            }
            if (!isset($index[$id])) {
                $index[$id] = [
                    'group' => 'Playlist only',
                    'label' => rotation_page_label($url),
                    'url' => $url,
                ];
            }
            $state = !empty($page['off']) ? 'skipped' : 'yes';
            if (($assigned[$id][$sk] ?? '') !== 'yes') {
                $assigned[$id][$sk] = $state;
            }
        }
    }

    $headers = ['Group', 'Board', 'URL', 'On screens', 'Screen count'];
    foreach ($screenKeys as $sk) {
        $headers[] = rotation_board_export_screen_header((string)$sk, (string)$screenNames[$sk], $screenNames);
    }

    $built = [];
    foreach ($index as $id => $meta) {
        $on = [];
        $cells = [];
        $count = 0;
        foreach ($screenKeys as $sk) {
            $state = $assigned[$id][$sk] ?? '';
            $cells[] = $state;
            if ($state === '') {
                continue;
            }
            $count++;
            $name = trim((string)$screenNames[$sk]);
            if ($name === '') {
                $name = (string)$sk;
            }
            $on[] = $name . ($state === 'skipped' ? ' (skipped)' : '');
        }
        $built[] = [
            'count' => $count,
            'group' => $meta['group'],
            'label' => $meta['label'],
            'cells' => array_merge([
                $meta['group'],
                $meta['label'],
                $meta['url'],
                implode('; ', $on),
                (string)$count,
            ], $cells),
        ];
    }
    usort($built, static function (array $a, array $b): int {
        if ($a['count'] !== $b['count']) {
            return $b['count'] <=> $a['count'];
        }
        $group = strcasecmp($a['group'], $b['group']);
        if ($group !== 0) {
            return $group;
        }

        return strcasecmp($a['label'], $b['label']);
    });

    return [
        'headers' => $headers,
        'rows' => array_map(static fn(array $row): array => $row['cells'], $built),
    ];
}

function rotation_csv_cell(string $value): string
{
    if ($value !== '' && in_array($value[0], ['=', '+', '-', '@'], true)) {
        return "'" . $value;
    }

    return $value;
}

/**
 * CSV of every quick-add board and where it already sits on the given displays.
 *
 * @param array<string,mixed> $screens
 */
function rotation_board_assignment_csv(array $screens): string
{
    $names = [];
    foreach ($screens as $key => $meta) {
        $key = rotation_normalize_screen_key((string)$key);
        if ($key === '') {
            continue;
        }
        $names[$key] = trim(rotation_screen_display_name($key, $screens));
    }
    $pages = [];
    foreach ($names as $key => $_) {
        $pages[$key] = rotation_resolved_playlist_pages($key);
    }
    $table = rotation_board_assignment_table(rotation_quick_add_items(), $pages, $names);
    $fh = fopen('php://temp', 'w+');
    if ($fh === false) {
        return '';
    }
    fwrite($fh, "\xEF\xBB\xBF");
    fputcsv($fh, array_map('rotation_csv_cell', $table['headers']), ',', '"', '\\');
    foreach ($table['rows'] as $row) {
        fputcsv($fh, array_map(static fn($cell): string => rotation_csv_cell((string)$cell), $row), ',', '"', '\\');
    }
    rewind($fh);
    $csv = stream_get_contents($fh);
    fclose($fh);

    return is_string($csv) ? $csv : '';
}

function rotation_pages_write(string $screen, array $pages): bool
{
    require_once __DIR__ . '/rotation_pages_store_lib.php';
    $screen = rotation_normalize_screen_key($screen);
    if (!rotation_pages_store_write_file($screen, $pages)) {
        return false;
    }
    $key = 'rotation.PAGES_' . $screen;
    cfg_update(static function (array $c) use ($key): array {
        unset($c[$key]);

        return $c;
    });
    cfg_reload();

    return true;
}

/**
 * Write several display playlists (and optionally the slide deck).
 * @param array<string,list<array<string,mixed>>> $screenPages screen key => playlist rows
 * @param list<array<string,mixed>>|null $slideDeck when set, replaces slides.SLIDES
 */
function rotation_pages_write_batch(array $screenPages, ?array $slideDeck = null): bool
{
    require_once __DIR__ . '/rotation_pages_store_lib.php';
    if ($slideDeck !== null) {
        if (!cfg_update(function (array $conf) use ($slideDeck): array {
            if ($slideDeck === []) {
                unset($conf['slides.SLIDES']);
            } else {
                $conf['slides.SLIDES'] = $slideDeck;
            }

            return $conf;
        })) {
            return false;
        }
    }
    if ($screenPages === []) {
        return true;
    }
    ksort($screenPages);
    foreach ($screenPages as $screen => $pages) {
        if (!is_array($pages)) {
            continue;
        }
        if (!rotation_pages_store_write_file(rotation_normalize_screen_key((string)$screen), $pages)) {
            return false;
        }
    }

    if ($screenPages !== []) {
        cfg_update(static function (array $conf) use ($screenPages): array {
            foreach (array_keys($screenPages) as $screen) {
                unset($conf['rotation.PAGES_' . rotation_normalize_screen_key((string)$screen)]);
            }

            return $conf;
        });
        cfg_reload();
    }

    return true;
}

/**
 * @return array{pages:list<array<string,mixed>>,added:bool,updated:bool,screen:string}
 */
function rotation_upsert_url(string $screen, string $url, int $dwell): array
{
    $screen = preg_replace('/[^a-z0-9_\-]/i', '', $screen);
    if ($screen === '') {
        $screen = 'main';
    }
    $url = trim($url);
    $pages = rotation_sync_source_pages($screen);
    $added = false;
    $updated = false;
    foreach ($pages as &$page) {
        if (!is_array($page)) {
            continue;
        }
        if (trim((string)($page['url'] ?? '')) !== $url) {
            continue;
        }
        if ((int)($page['dwell'] ?? 0) !== $dwell) {
            $page['dwell'] = $dwell;
            $updated = true;
        }
        unset($page);
        return ['pages' => $pages, 'added' => false, 'updated' => $updated, 'screen' => $screen];
    }
    unset($page);
    $pages[] = ['url' => $url, 'dwell' => $dwell];
    return ['pages' => $pages, 'added' => true, 'updated' => false, 'screen' => $screen];
}

function rotation_is_legacy_slides_url(string $url): bool
{
    return trim($url) === 'slides.php';
}

function rotation_is_slide_url(string $url): bool
{
    require_once __DIR__ . '/slides_lib.php';
    return slide_rotation_parse_file($url) !== null;
}

function rotation_is_legacy_rotator_url(string $url): bool
{
    require_once __DIR__ . '/rotator_lib.php';
    return rotator_is_legacy_url($url);
}

function rotation_is_photo_url(string $url): bool
{
    require_once __DIR__ . '/rotator_lib.php';
    return rotator_rotation_parse_file($url) !== null;
}

function rotation_is_rotator_group_url(string $url): bool
{
    require_once __DIR__ . '/rotator_lib.php';
    return rotator_rotation_parse_group($url) !== null;
}

function rotation_is_any_rotator_url(string $url): bool
{
    return rotation_is_legacy_rotator_url($url)
        || rotation_is_photo_url($url)
        || rotation_is_rotator_group_url($url);
}

/** @return list<array<string,mixed>> */
function rotation_strip_photo_pages(array $pages): array
{
    return array_values(array_filter($pages, static function ($page) {
        if (!is_array($page)) {
            return false;
        }
        $url = trim((string)($page['url'] ?? ''));
        return !rotation_is_any_rotator_url($url);
    }));
}

/** @return list<array<string,mixed>> */
function rotation_strip_slide_pages(array $pages): array
{
    return array_values(array_filter($pages, static function ($page) {
        if (!is_array($page)) {
            return false;
        }
        $url = trim((string)($page['url'] ?? ''));
        return !rotation_is_legacy_slides_url($url) && !rotation_is_slide_url($url);
    }));
}

/** @param list<array<string,mixed>> $pages */
function rotation_playlist_slide_count(array $pages): int
{
    $count = 0;
    foreach ($pages as $page) {
        if (!is_array($page)) {
            continue;
        }
        $url = trim((string)($page['url'] ?? ''));
        if (rotation_is_legacy_slides_url($url) || rotation_is_slide_url($url)) {
            $count++;
        }
    }

    return $count;
}

/**
 * Human page count — contiguous slide or photo blocks count as one board.
 * @return array{total:int,slide_entries:int,slide_blocks:int,photo_entries:int,photo_blocks:int}
 */
function rotation_playlist_counts(array $pageRows): array
{
    $total = 0;
    $slideEntries = 0;
    $slideBlocks = 0;
    $photoEntries = 0;
    $photoBlocks = 0;
    $inSlideBlock = false;
    $inPhotoBlock = false;

    foreach ($pageRows as $prow) {
        if (!is_array($prow)) {
            continue;
        }
        $url = trim((string)($prow['url'] ?? ''));
        if ($url === '') {
            continue;
        }
        if (rotation_is_legacy_slides_url($url) || rotation_is_slide_url($url)) {
            $slideEntries++;
            if (!$inSlideBlock) {
                $slideBlocks++;
                $total++;
                $inSlideBlock = true;
            }
            $inPhotoBlock = false;
            continue;
        }
        if (rotation_is_photo_url($url)) {
            $photoEntries++;
            if (!$inPhotoBlock) {
                $photoBlocks++;
                $total++;
                $inPhotoBlock = true;
            }
            $inSlideBlock = false;
            continue;
        }
        $inSlideBlock = false;
        $inPhotoBlock = false;
        $total++;
    }

    return [
        'total' => $total,
        'slide_entries' => $slideEntries,
        'slide_blocks' => $slideBlocks,
        'photo_entries' => $photoEntries,
        'photo_blocks' => $photoBlocks,
    ];
}

/**
 * Split saved playlist rows into normal pages and contiguous slide blocks.
 * @return list<array{type:string,items?:list<array<string,mixed>>,row?:array<string,mixed>,url?:string,index?:int}>
 */
function rotation_playlist_segments(array $pageRows): array
{
    $segments = [];
    $slideBuf = [];
    $photoBuf = [];

    $flushSlides = static function () use (&$segments, &$slideBuf): void {
        if ($slideBuf !== []) {
            $segments[] = ['type' => 'slides', 'items' => $slideBuf];
            $slideBuf = [];
        }
    };
    $flushPhotos = static function () use (&$segments, &$photoBuf): void {
        if ($photoBuf !== []) {
            $segments[] = ['type' => 'photos', 'items' => $photoBuf];
            $photoBuf = [];
        }
    };

    foreach ($pageRows as $idx => $prow) {
        if (!is_array($prow)) {
            continue;
        }
        $purl = trim((string)($prow['url'] ?? ''));
        if ($purl === '') {
            $flushSlides();
            $flushPhotos();
            $segments[] = ['type' => 'page', 'index' => $idx, 'row' => $prow, 'url' => ''];
            continue;
        }
        $isSlide = rotation_is_legacy_slides_url($purl) || rotation_is_slide_url($purl);
        if ($isSlide) {
            $flushPhotos();
            $slideBuf[] = ['index' => $idx, 'row' => $prow, 'url' => $purl];
            continue;
        }
        if (rotation_is_photo_url($purl)) {
            $flushSlides();
            $photoBuf[] = ['index' => $idx, 'row' => $prow, 'url' => $purl];
            continue;
        }
        $flushSlides();
        $flushPhotos();
        $segments[] = ['type' => 'page', 'index' => $idx, 'row' => $prow, 'url' => $purl];
    }
    $flushSlides();
    $flushPhotos();

    return $segments;
}

/**
 * Collapse slide runs for the “on the wall” summary list.
 * @return list<array{label:string,detail:string}>
 */
function rotation_effective_playlist_lines(array $pages): array
{
    $lines = [];
    $slideRun = [];
    $photoRun = [];

    $flushSlides = static function () use (&$lines, &$slideRun): void {
        if ($slideRun !== []) {
            $lines[] = rotation_format_slide_run_line($slideRun);
            $slideRun = [];
        }
    };
    $flushPhotos = static function () use (&$lines, &$photoRun): void {
        if ($photoRun !== []) {
            $lines[] = rotation_format_photo_run_line($photoRun);
            $photoRun = [];
        }
    };

    foreach ($pages as $ep) {
        if (!is_array($ep) || empty($ep['url']) || !empty($ep['off'])) {
            continue;
        }
        $url = trim((string)$ep['url']);
        if (rotation_is_legacy_slides_url($url) || rotation_is_slide_url($url)) {
            $flushPhotos();
            $slideRun[] = $ep;
            continue;
        }
        if (rotation_is_photo_url($url)) {
            $flushSlides();
            $photoRun[] = $ep;
            continue;
        }
        $flushSlides();
        $flushPhotos();
        $dwell = (int)($ep['dwell'] ?? 0);
        $lines[] = [
            'label' => rotation_page_label($url),
            'detail' => $url . ($dwell > 0 ? ' · ' . $dwell . 's' : ''),
        ];
    }
    $flushSlides();
    $flushPhotos();

    return $lines;
}

/** @param list<array<string,mixed>> $run @return array{label:string,detail:string} */
function rotation_format_slide_run_line(array $run): array
{
    $count = count($run);
    $dwells = array_values(array_filter(array_map(static fn($p) => (int)($p['dwell'] ?? 0), $run)));
    $dwellLabel = '';
    if ($dwells !== []) {
        $min = min($dwells);
        $max = max($dwells);
        $dwellLabel = $min === $max ? (' · ' . $min . 's each') : (' · ' . $min . '–' . $max . 's');
    }
    if ($count === 1 && rotation_is_legacy_slides_url(trim((string)($run[0]['url'] ?? '')))) {
        return [
            'label' => 'Custom slides (legacy)',
            'detail' => 'slides.php — deploy from Custom Slides to split into per-slide entries' . $dwellLabel,
        ];
    }

    return [
        'label' => 'Custom slides (' . $count . ')',
        'detail' => $count . ' slide' . ($count === 1 ? '' : 's') . $dwellLabel,
    ];
}

/** @param list<array<string,mixed>> $run @return array{label:string,detail:string} */
function rotation_format_photo_run_line(array $run): array
{
    $count = count($run);
    $dwells = array_values(array_filter(array_map(static fn($p) => (int)($p['dwell'] ?? 0), $run)));
    $dwellLabel = '';
    if ($dwells !== []) {
        $min = min($dwells);
        $max = max($dwells);
        $dwellLabel = $min === $max ? (' · ' . $min . 's each') : (' · ' . $min . '–' . $max . 's');
    }

    return [
        'label' => 'Photos (' . $count . ')',
        'detail' => $count . ' photo' . ($count === 1 ? '' : 's') . $dwellLabel,
    ];
}

/** @return array{pages:list<array<string,mixed>>,added:int,updated:int,removed_legacy:bool,photo_count:int,screen:string} */
function rotation_sync_photos(string $screen = 'main', ?array $deck = null): array
{
    require_once __DIR__ . '/rotator_lib.php';
    $screen = rotation_normalize_screen_key($screen);
    $pages = rotation_sync_source_pages($screen);
    $expected = rotator_rotation_pages($deck, $screen);
    $expectedByUrl = [];
    foreach ($expected as $row) {
        $expectedByUrl[$row['url']] = (int)$row['dwell'];
    }

    if ($expected === []) {
        return [
            'pages' => $pages,
            'added' => 0,
            'updated' => 0,
            'removed_legacy' => false,
            'photo_count' => 0,
            'screen' => $screen,
        ];
    }

    $insertAt = null;
    $filtered = [];
    $oldPhotoUrls = [];
    $removedLegacy = false;

    foreach ($pages as $page) {
        if (!is_array($page)) {
            continue;
        }
        $url = trim((string)($page['url'] ?? ''));
        if (rotation_is_any_rotator_url($url)) {
            if ($insertAt === null) {
                $insertAt = count($filtered);
            }
            if (rotation_is_legacy_rotator_url($url)) {
                $removedLegacy = true;
            }
            $oldPhotoUrls[$url] = $page;
            continue;
        }
        $filtered[] = $page;
    }
    if ($insertAt === null) {
        $insertAt = count($filtered);
    }

    $photoPages = [];
    $added = 0;
    $updated = 0;
    foreach ($expectedByUrl as $url => $dwell) {
        $prev = $oldPhotoUrls[$url] ?? null;
        if (!is_array($prev)) {
            $added++;
        } elseif ((int)($prev['dwell'] ?? 0) !== $dwell) {
            $updated++;
        }
        $row = ['url' => $url, 'dwell' => $dwell];
        if (is_array($prev)) {
            $row = rotation_merge_page_meta($row, $prev);
        }
        $photoPages[] = $row;
    }
    foreach (array_keys($oldPhotoUrls) as $oldUrl) {
        if (!array_key_exists($oldUrl, $expectedByUrl)) {
            $updated++;
        }
    }
    if ($removedLegacy && $expected !== []) {
        $updated = max($updated, 1);
    }

    array_splice($filtered, $insertAt, 0, $photoPages);

    return [
        'pages' => $filtered,
        'added' => $added,
        'updated' => $updated,
        'removed_legacy' => $removedLegacy,
        'photo_count' => count($photoPages),
        'screen' => $screen,
    ];
}

/** @return array{pages:list<array<string,mixed>>,removed:bool,removed_count:int,screen:string} */
function rotation_remove_all_photos(string $screen): array
{
    $screen = rotation_normalize_screen_key($screen);
    $pages = rotation_screen_own_pages($screen);
    $stripped = rotation_strip_photo_pages($pages);
    return [
        'pages' => $stripped,
        'removed' => count($stripped) < count($pages),
        'removed_count' => count($pages) - count($stripped),
        'screen' => $screen,
    ];
}

/** @return array{expected:int,synced:int,first_index:?int,last_index:?int,dwell_mismatch:int,on_playlist:bool,partial:bool} */
function rotator_rotation_sync_info(string $screen = 'main', ?array $deck = null): array
{
    require_once __DIR__ . '/rotator_lib.php';
    $screen = rotation_normalize_screen_key($screen);
    $expected = rotator_rotation_pages($deck, $screen);
    $own = rotation_screen_own_pages($screen);
    $byUrl = [];
    foreach ($own as $i => $page) {
        if (!is_array($page)) {
            continue;
        }
        $url = trim((string)($page['url'] ?? ''));
        if (rotation_is_legacy_rotator_url($url)) {
            $byUrl['__legacy__'] = ['index' => $i + 1, 'dwell' => (int)($page['dwell'] ?? 0), 'off' => !empty($page['off'])];
            continue;
        }
        if (!rotation_is_any_rotator_url($url)) {
            continue;
        }
        $byUrl[$url] = [
            'index' => $i + 1,
            'dwell' => (int)($page['dwell'] ?? 0),
            'off' => !empty($page['off']),
        ];
    }

    $synced = 0;
    $dwellMismatch = 0;
    $indices = [];
    foreach ($expected as $exp) {
        $url = $exp['url'];
        if (!isset($byUrl[$url]) || !empty($byUrl[$url]['off'])) {
            continue;
        }
        $synced++;
        $indices[] = (int)$byUrl[$url]['index'];
        if ((int)$byUrl[$url]['dwell'] !== (int)$exp['dwell']) {
            $dwellMismatch++;
        }
    }

    $expectedCount = count($expected);
    return [
        'expected' => $expectedCount,
        'synced' => $synced,
        'first_index' => $indices !== [] ? min($indices) : null,
        'last_index' => $indices !== [] ? max($indices) : null,
        'dwell_mismatch' => $dwellMismatch,
        'on_playlist' => $expectedCount > 0 && $synced === $expectedCount && !isset($byUrl['__legacy__']),
        'partial' => $synced > 0 && ($synced < $expectedCount || isset($byUrl['__legacy__'])),
    ];
}

/**
 * Per-display deploy status for the photo rotator admin panel.
 * @return array<string,array<string,mixed>>
 */
function rotator_deploy_status(?array $deck = null): array
{
    require_once __DIR__ . '/rotator_lib.php';
    $deck = rotator_deck($deck);
    $out = [];

    foreach (rotation_screens() as $key => $scr) {
        $own = rotation_screen_own_pages($key);
        $mirrorsMain = ($key !== 'main' && $own === []);
        $sync = rotator_rotation_sync_info($key, $deck);
        $deckTargeted = count(rotator_rotation_pages($deck, $key));

        $out[$key] = [
            'name' => (string)($scr['name'] ?? $key),
            'mirrors_main' => $mirrorsMain,
            'on_playlist' => $sync['on_playlist'],
            'partial' => $sync['partial'],
            'on_wall' => false,
            'sync' => $sync,
            'wall' => null,
            'deck_targeted' => $deckTargeted,
            'expected' => (int)$sync['expected'],
            'dwell_mismatch' => (int)$sync['dwell_mismatch'],
        ];
    }

    return $out;
}

/**
 * Sync photo rotation entries onto selected screens.
 * @param list<string> $screens
 * @return array{added:int,updated:int,screens:list<string>,photo_count:int,skipped:list<string>}
 */
function rotator_deploy_to_screens(array $screens, ?array $deck = null): array
{
    require_once __DIR__ . '/rotator_lib.php';
    $added = 0;
    $updated = 0;
    $photoCount = 0;
    $skipped = [];
    $done = [];
    $deployed = [];
    $pageWrites = [];
    foreach ($screens as $screen) {
        $screen = rotation_normalize_screen_key((string)$screen);
        if ($screen === '' || isset($done[$screen])) {
            continue;
        }
        $done[$screen] = true;
        $expected = rotator_rotation_pages($deck, $screen);
        if ($expected === []) {
            $skipped[] = $screen;
            continue;
        }
        $before = rotation_sync_source_pages($screen);
        $slidesBefore = rotation_playlist_slide_count($before);
        $sync = rotation_sync_photos($screen, $deck);
        $slidesAfter = rotation_playlist_slide_count($sync['pages']);
        if ($slidesBefore > 0 && $slidesAfter < $slidesBefore) {
            $skipped[] = $screen;
            continue;
        }
        $deployed[] = $screen;
        $pageWrites[$sync['screen']] = $sync['pages'];
        $added += (int)$sync['added'];
        $updated += (int)$sync['updated'];
        $photoCount = max($photoCount, (int)$sync['photo_count']);
    }
    if ($pageWrites !== []) {
        rotation_pages_write_batch($pageWrites);
        cfg_reload();
    }

    return [
        'added' => $added,
        'updated' => $updated,
        'screens' => $deployed,
        'photo_count' => $photoCount,
        'skipped' => $skipped,
    ];
}

function rotator_deploy_flash_message(array $result): string
{
    $photoCount = (int)($result['photo_count'] ?? 0);
    $screenCount = count($result['screens'] ?? []);
    $parts = [];
    if ($photoCount > 0 && $screenCount > 0) {
        $parts[] = 'synced ' . $photoCount . ' photo entr' . ($photoCount === 1 ? 'y' : 'ies')
            . ' to ' . $screenCount . ' display' . ($screenCount === 1 ? '' : 's');
    }
    if (($result['added'] ?? 0) > 0) {
        $parts[] = (int)$result['added'] . ' new photo entr' . ((int)$result['added'] === 1 ? 'y' : 'ies');
    }
    if (($result['updated'] ?? 0) > 0) {
        $parts[] = (int)$result['updated'] . ' dwell/order update' . ((int)$result['updated'] === 1 ? '' : 's');
    }
    if ($parts === []) {
        return 'Photos already synced on selected displays.';
    }
    return 'Photo rotator ' . implode('; ', $parts) . '.';
}

/** @return array{pages:list<array<string,mixed>>,added:int,updated:int,removed_legacy:bool,slide_count:int,cleared:int,screen:string} */
function rotation_sync_slides(string $screen = 'main', ?array $deck = null, ?array $scopeFiles = null, bool $allowRecovery = false): array
{
    require_once __DIR__ . '/slides_lib.php';
    $screen = rotation_normalize_screen_key($screen);
    $pages = rotation_sync_source_pages($screen);
    $deck = is_array($deck) ? $deck : cfg('slides.SLIDES', []);
    if (!is_array($deck)) {
        $deck = [];
    }
    $manageAllSlides = ($scopeFiles === null);
    $scopeSet = $manageAllSlides ? null : array_flip($scopeFiles);
    $expected = slides_rotation_pages_for_scope($deck, $screen, $scopeFiles, $allowRecovery);
    $expectedByUrl = [];
    foreach ($expected as $row) {
        $expectedByUrl[$row['url']] = (int)$row['dwell'];
    }

    // Nothing targeted at this display — strip managed slide rows so Deploy can
    // clear stale playlist entries after untargeting (previously a no-op).
    if ($expected === []) {
        $filtered = [];
        $cleared = 0;
        $removedLegacy = false;
        foreach ($pages as $page) {
            if (!is_array($page)) {
                continue;
            }
            $url = trim((string)($page['url'] ?? ''));
            if (rotation_is_legacy_slides_url($url)) {
                if (!$manageAllSlides) {
                    $filtered[] = $page;
                    continue;
                }
                $removedLegacy = true;
                $cleared++;
                continue;
            }
            if (rotation_is_slide_url($url)) {
                $file = slide_rotation_parse_file($url);
                if (!$manageAllSlides && $file !== null && !isset($scopeSet[$file])) {
                    $filtered[] = $page;
                    continue;
                }
                $cleared++;
                continue;
            }
            $filtered[] = $page;
        }

        return [
            'pages' => $filtered,
            'added' => 0,
            'updated' => $cleared > 0 ? $cleared : 0,
            'removed_legacy' => $removedLegacy,
            'slide_count' => 0,
            'cleared' => $cleared,
            'screen' => $screen,
        ];
    }

    $insertAt = null;
    $filtered = [];
    $oldSlideUrls = [];
    $removedLegacy = false;

    foreach ($pages as $page) {
        if (!is_array($page)) {
            continue;
        }
        $url = trim((string)($page['url'] ?? ''));
        if (rotation_is_legacy_slides_url($url)) {
            if (!$manageAllSlides) {
                $filtered[] = $page;
                continue;
            }
            if ($insertAt === null) {
                $insertAt = count($filtered);
            }
            $removedLegacy = true;
            continue;
        }
        if (rotation_is_slide_url($url)) {
            $file = slide_rotation_parse_file($url);
            if (!$manageAllSlides && $file !== null && !isset($scopeSet[$file])) {
                $filtered[] = $page;
                continue;
            }
            if ($insertAt === null) {
                $insertAt = count($filtered);
            }
            $oldSlideUrls[$url] = $page;
            continue;
        }
        $filtered[] = $page;
    }
    if ($insertAt === null) {
        $insertAt = count($filtered);
    }

    $slidePages = [];
    $added = 0;
    $updated = 0;
    foreach ($expectedByUrl as $url => $dwell) {
        $prev = $oldSlideUrls[$url] ?? null;
        if (!is_array($prev)) {
            $added++;
        } elseif ((int)($prev['dwell'] ?? 0) !== $dwell) {
            $updated++;
        }
        $row = ['url' => $url, 'dwell' => $dwell];
        if (is_array($prev)) {
            $row = rotation_merge_page_meta($row, $prev);
        }
        $slidePages[] = $row;
    }
    $cleared = 0;
    foreach (array_keys($oldSlideUrls) as $oldUrl) {
        if (!array_key_exists($oldUrl, $expectedByUrl)) {
            $updated++;
            $cleared++;
        }
    }
    if ($removedLegacy && $expected !== []) {
        $updated = max($updated, 1);
    }

    array_splice($filtered, $insertAt, 0, $slidePages);

    return [
        'pages' => $filtered,
        'added' => $added,
        'updated' => $updated,
        'removed_legacy' => $removedLegacy,
        'slide_count' => count($slidePages),
        'cleared' => $cleared,
        'screen' => $screen,
    ];
}

/** @deprecated Use slide_rotation_url() per slide. Kept for legacy config checks. */
function slides_rotation_url(): string
{
    return 'slides.php';
}

function slides_in_rotation(string $screen = 'main'): bool
{
    return slides_rotation_sync_info($screen)['on_playlist'];
}

/** @return array{expected:int,synced:int,first_index:?int,last_index:?int,dwell_mismatch:int,on_playlist:bool,partial:bool} */
function slides_rotation_sync_info(string $screen = 'main', ?array $deck = null): array
{
    require_once __DIR__ . '/slides_lib.php';
    $screen = rotation_normalize_screen_key($screen);
    $expected = slides_rotation_pages($deck, $screen);
    $own = rotation_screen_own_pages($screen);
    $byUrl = [];
    foreach ($own as $i => $page) {
        if (!is_array($page)) {
            continue;
        }
        $url = trim((string)($page['url'] ?? ''));
        if (rotation_is_legacy_slides_url($url)) {
            $byUrl['__legacy__'] = ['index' => $i + 1, 'dwell' => (int)($page['dwell'] ?? 0), 'off' => !empty($page['off'])];
            continue;
        }
        $file = slide_rotation_parse_file($url);
        if ($file === null) {
            continue;
        }
        $byUrl[$url] = [
            'index' => $i + 1,
            'dwell' => (int)($page['dwell'] ?? 0),
            'off' => !empty($page['off']),
            'file' => $file,
        ];
    }

    $synced = 0;
    $dwellMismatch = 0;
    $indices = [];
    foreach ($expected as $exp) {
        $url = $exp['url'];
        if (!isset($byUrl[$url]) || !empty($byUrl[$url]['off'])) {
            continue;
        }
        $synced++;
        $indices[] = (int)$byUrl[$url]['index'];
        if ((int)$byUrl[$url]['dwell'] !== (int)$exp['dwell']) {
            $dwellMismatch++;
        }
    }

    $expectedCount = count($expected);
    return [
        'expected' => $expectedCount,
        'synced' => $synced,
        'first_index' => $indices !== [] ? min($indices) : null,
        'last_index' => $indices !== [] ? max($indices) : null,
        'dwell_mismatch' => $dwellMismatch,
        'on_playlist' => $expectedCount > 0 && $synced === $expectedCount && !isset($byUrl['__legacy__']),
        'partial' => $synced > 0 && ($synced < $expectedCount || isset($byUrl['__legacy__'])),
    ];
}

/** @return array{index:int,dwell:int,from:mixed,to:mixed,off:bool}|null */
function slides_rotation_entry(string $screen = 'main'): ?array
{
    $info = slides_rotation_sync_info($screen);
    if ($info['synced'] === 0 && !$info['partial']) {
        return null;
    }
    return [
        'index' => (int)($info['first_index'] ?? 1),
        'last_index' => (int)($info['last_index'] ?? $info['first_index'] ?? 1),
        'count' => (int)$info['synced'],
        'expected' => (int)$info['expected'],
        'dwell_mismatch' => (int)$info['dwell_mismatch'],
        'off' => false,
        'from' => null,
        'to' => null,
    ];
}

/**
 * Per-display deploy status for the slides admin panel.
 * @return array<string,array<string,mixed>>
 */
function slides_deploy_status(?array $deck = null): array
{
    require_once __DIR__ . '/slides_lib.php';
    $deck = is_array($deck) ? $deck : cfg('slides.SLIDES', []);
    $out = [];

    foreach (rotation_screens() as $key => $scr) {
        $own = rotation_screen_own_pages($key);
        $mirrorsMain = ($key !== 'main' && $own === []);
        $sync = slides_rotation_sync_info($key, $deck);
        $deckTargeted = count(slides_rotation_pages($deck, $key));
        $playlistSlides = rotation_playlist_slide_count($own);

        $out[$key] = [
            'name' => (string)($scr['name'] ?? $key),
            'mirrors_main' => $mirrorsMain,
            'on_playlist' => $sync['on_playlist'],
            'partial' => $sync['partial'],
            'on_wall' => false,
            'entry' => slides_rotation_entry($key),
            'sync' => $sync,
            'wall' => null,
            'deck_targeted' => $deckTargeted,
            'playlist_slides' => $playlistSlides,
            'stale_on_playlist' => $playlistSlides > (int)$sync['expected']
                && ($playlistSlides > $deckTargeted || ($deckTargeted === 0 && $playlistSlides > 0)),
            'expected' => (int)$sync['expected'],
            'dwell_mismatch' => (int)$sync['dwell_mismatch'],
        ];
    }

    return $out;
}

/**
 * @return array{pages:list<array<string,mixed>>,removed:bool,removed_count:int,screen:string}
 */
function rotation_remove_all_slides(string $screen): array
{
    $screen = rotation_normalize_screen_key($screen);
    $pages = rotation_screen_own_pages($screen);
    $stripped = rotation_strip_slide_pages($pages);
    return [
        'pages' => $stripped,
        'removed' => count($stripped) < count($pages),
        'removed_count' => count($pages) - count($stripped),
        'screen' => $screen,
    ];
}

/**
 * @return array{pages:list<array<string,mixed>>,removed:bool,screen:string}
 */
function rotation_remove_url(string $screen, string $url): array
{
    $screen = rotation_normalize_screen_key($screen);
    $url = trim($url);
    $pages = rotation_screen_own_pages($screen);
    $removed = false;
    $pages = array_values(array_filter($pages, function ($page) use ($url, &$removed) {
        if (!is_array($page)) {
            return false;
        }
        if (trim((string)($page['url'] ?? '')) === $url) {
            $removed = true;
            return false;
        }
        return true;
    }));

    return ['pages' => $pages, 'removed' => $removed, 'screen' => $screen];
}

/**
 * Sync one rotation entry per enabled slide onto selected screens.
 * Screens with no targeted slides still sync so stale playlist rows are cleared.
 * @param list<string> $screens
 * @return array{added:int,updated:int,cleared:int,screens:list<string>,slide_count:int,skipped:list<string>,repaired:bool,empty_target:list<string>}
 */
function slides_deploy_to_screens(array $screens, ?array $deck = null): array
{
    require_once __DIR__ . '/slides_lib.php';
    $fullDeck = is_array($deck) ? $deck : cfg('slides.SLIDES', []);
    if (!is_array($fullDeck)) {
        $fullDeck = [];
    }
    $recoveryDeploy = slides_deck_targets_no_configured_screens($fullDeck)
        || slides_deck_untargeted_misconfig($fullDeck);
    $repairedDeck = slides_repair_deck($fullDeck, $recoveryDeploy);
    $deckRepaired = $repairedDeck !== $fullDeck;
    if ($deckRepaired) {
        $fullDeck = $repairedDeck;
    }
    $onDisk = count(slides_rotation_pages($fullDeck, null));
    $added = 0;
    $updated = 0;
    $clearedTotal = 0;
    $slideCount = 0;
    $skipped = [];
    $emptyTarget = [];
    $done = [];
    $deployed = [];
    $pageWrites = [];
    $anyScope = false;
    foreach ($screens as $screen) {
        $screen = rotation_normalize_screen_key((string)$screen);
        if ($screen === '') {
            continue;
        }
        $scope = slides_deploy_scope_files($fullDeck, $screen);
        if ($scope === null) {
            $anyScope = true;
            break;
        }
        if ($scope !== []) {
            $anyScope = true;
        }
    }
    if (!$anyScope) {
        foreach ($screens as $screen) {
            $screen = rotation_normalize_screen_key((string)$screen);
            if ($screen !== '') {
                $skipped[] = $screen;
            }
        }

        return [
            'added' => 0,
            'updated' => 0,
            'cleared' => 0,
            'screens' => [],
            'slide_count' => 0,
            'skipped' => array_values(array_unique($skipped)),
            'empty_target' => [],
            'repaired' => $deckRepaired,
            'recovery_deploy' => false,
            'on_disk' => $onDisk,
            'no_scope' => true,
        ];
    }
    foreach ($screens as $screen) {
        $screen = rotation_normalize_screen_key((string)$screen);
        if ($screen === '' || isset($done[$screen])) {
            continue;
        }
        $done[$screen] = true;
        $scopeFiles = slides_deploy_scope_files($fullDeck, $screen);
        if ($scopeFiles !== null && $scopeFiles === []) {
            $skipped[] = $screen;
            continue;
        }
        $expected = slides_deploy_expected_pages($fullDeck, $screen, $scopeFiles);
        $syncScope = ($recoveryDeploy && $scopeFiles === null) ? null : $scopeFiles;
        $beforeCount = rotation_playlist_slide_count(rotation_sync_source_pages($screen));
        $sync = rotation_sync_slides($screen, $fullDeck, $syncScope, $recoveryDeploy);
        $cleared = (int)($sync['cleared'] ?? 0);
        if ($expected === [] && $cleared === 0 && $beforeCount === 0) {
            // Nothing assigned and nothing to clear — not an error, just empty.
            $emptyTarget[] = $screen;
            continue;
        }
        $deployed[] = $screen;
        $pageWrites[$sync['screen']] = $sync['pages'];
        $added += (int)$sync['added'];
        $updated += (int)$sync['updated'];
        $clearedTotal += $cleared;
        $slideCount = max($slideCount, (int)$sync['slide_count']);
    }
    if ($pageWrites !== [] || $deckRepaired) {
        rotation_pages_write_batch($pageWrites, $deckRepaired ? $fullDeck : null);
        cfg_reload();
    }

    return [
        'added' => $added,
        'updated' => $updated,
        'cleared' => $clearedTotal,
        'screens' => $deployed,
        'slide_count' => $slideCount,
        'skipped' => $skipped,
        'empty_target' => array_values(array_unique($emptyTarget)),
        'repaired' => $deckRepaired,
        'recovery_deploy' => $recoveryDeploy && $deployed !== [],
        'on_disk' => $onDisk,
        'no_scope' => false,
    ];
}

function slides_deploy_flash_message(array $result): string
{
    $slideCount = (int)($result['slide_count'] ?? 0);
    $screenCount = count($result['screens'] ?? []);
    $skipped = $result['skipped'] ?? [];
    $skippedCount = is_array($skipped) ? count($skipped) : 0;
    $emptyTarget = $result['empty_target'] ?? [];
    $emptyCount = is_array($emptyTarget) ? count($emptyTarget) : 0;
    $cleared = (int)($result['cleared'] ?? 0);
    $onDisk = (int)($result['on_disk'] ?? 0);
    if (!empty($result['no_scope'])) {
        return 'No slides in the deck are yours to deploy. Ask a super admin to share slides with you or deploy as super admin.';
    }
    $parts = [];
    if ($slideCount > 0 && $screenCount > 0) {
        $parts[] = 'synced ' . $slideCount . ' slide' . ($slideCount === 1 ? '' : 's')
            . ' to ' . $screenCount . ' display' . ($screenCount === 1 ? '' : 's');
    }
    if (($result['added'] ?? 0) > 0) {
        $parts[] = (int)$result['added'] . ' new slide entr' . ((int)$result['added'] === 1 ? 'y' : 'ies');
    }
    if (($result['updated'] ?? 0) > 0 && $cleared === 0) {
        $parts[] = (int)$result['updated'] . ' dwell/order update' . ((int)$result['updated'] === 1 ? '' : 's');
    }
    if ($cleared > 0) {
        $parts[] = 'cleared ' . $cleared . ' stale slide entr' . ($cleared === 1 ? 'y' : 'ies')
            . ' from playlist' . ($screenCount === 1 ? '' : 's');
    }
    if (!empty($result['recovery_deploy'])) {
        $parts[] = 'used recovery deploy (deck slides were not assigned to any display — targeting reset in settings)';
    }
    if ($skippedCount > 0) {
        $screenMap = rotation_screens();
        $labels = [];
        foreach ($skipped as $sk) {
            $labels[] = rotation_screen_display_name((string)$sk, $screenMap);
        }
        $labelText = $labels !== [] ? implode(', ', $labels) : (string)$skippedCount . ' display' . ($skippedCount === 1 ? '' : 's');
        if ($onDisk === 0) {
            $parts[] = 'skipped ' . $labelText . ' (deck has no enabled slide files on disk — check File missing on Deck)';
        } else {
            $parts[] = 'skipped ' . $labelText . ' (no deployable slides for ' . ($skippedCount === 1 ? 'that display' : 'those displays') . ')';
        }
    }
    if ($emptyCount > 0 && $parts === [] && $screenCount === 0) {
        $screenMap = rotation_screens();
        $labels = [];
        foreach ($emptyTarget as $sk) {
            $labels[] = rotation_screen_display_name((string)$sk, $screenMap);
        }
        $which = $labels !== [] ? implode(', ', $labels) : 'the selected display(s)';
        return 'No slides target ' . $which . ' in the deck — assign displays on the Deck tab (or All displays), Save, then Deploy.';
    }
    if ($emptyCount > 0) {
        $parts[] = $emptyCount . ' display' . ($emptyCount === 1 ? '' : 's')
            . ' had no slides assigned (playlist already empty)';
    }
    if (!empty($result['repaired'])) {
        $parts[] = 'repaired display targeting in the deck';
    }
    if ($parts === []) {
        if ($skippedCount > 0) {
            if ($onDisk === 0) {
                return 'Deploy skipped — the deck lists no slide image files on the server (or every slide is disabled). Check the Deck tab for File missing warnings.';
            }
            $screenMap = rotation_screens();
            $labels = [];
            foreach ($skipped as $sk) {
                $labels[] = rotation_screen_display_name((string)$sk, $screenMap);
            }
            $which = $labels !== [] ? implode(', ', $labels) : 'the selected display(s)';
            return 'Deploy skipped for ' . $which . ' — ' . $onDisk . ' slide file'
                . ($onDisk === 1 ? '' : 's') . ' in deck but none could be pushed. Try All displays (deck) on the Deck tab, Save, then Deploy.';
        }
        return 'Slides already synced on selected displays.';
    }
    return 'Custom slides ' . implode('; ', $parts) . '.';
}

/**
 * Add or update rotation entries for every RSS feed.
 * @return array{pages:list<array<string,mixed>>,added:list<string>,updated:list<string>,screen:string}
 */
function rotation_sync_rss(string $screen = 'main'): array
{
    $screen = preg_replace('/[^a-z0-9_\-]/i', '', $screen);
    if ($screen === '') {
        $screen = 'main';
    }
    $pages = rotation_screen_own_pages($screen);
    if ($pages === [] && $screen === 'main') {
        $pages = rotation_screen_effective_pages('main');
    }
    $added = [];
    $updated = [];
    $feeds = cfg('rss.FEEDS', []);
    if (!is_array($feeds)) {
        return ['pages' => $pages, 'added' => [], 'updated' => [], 'screen' => $screen];
    }
    foreach ($feeds as $key => $feed) {
        if (!is_array($feed)) {
            continue;
        }
        if (function_exists('admin_entry_visible') && !admin_entry_visible($feed)) {
            continue;
        }
        $url = rss_feed_url((string)$key);
        $dwell = rotation_rss_feed_dwell($feed);
        $found = false;
        foreach ($pages as &$page) {
            if (!is_array($page)) {
                continue;
            }
            if (trim((string)($page['url'] ?? '')) !== $url) {
                continue;
            }
            if ((int)($page['dwell'] ?? 0) !== $dwell) {
                $page['dwell'] = $dwell;
                $updated[] = (string)$key;
            }
            $found = true;
            break;
        }
        unset($page);
        if (!$found) {
            $pages[] = ['url' => $url, 'dwell' => $dwell];
            $added[] = (string)$key;
        }
    }
    return ['pages' => $pages, 'added' => $added, 'updated' => $updated, 'screen' => $screen];
}

/** @param list<array<string,mixed>> $pages */
function rotation_playlist_filter_pages_for_profile(array $pages): array
{
    return array_values(array_filter(
        $pages,
        static fn($p): bool => is_array($p) && signage_profile_rotation_url_allowed((string)($p['url'] ?? ''))
    ));
}

/** @return array<string,list<array<string,mixed>>> */
function rotation_playlist_builtin_templates(): array
{
    if (signage_install_profile_is_work()) {
        return [];
    }
    $raw = [
        'Kitchen weeknight' => [
            ['url' => 'meals.php', 'dwell' => 60, 'from' => 16, 'to' => 21],
            ['url' => 'weather.php', 'dwell' => 90, 'from' => 16, 'to' => 21],
            ['url' => 'slides.php?slide=dinner-menu.png', 'dwell' => 45, 'from' => 16, 'to' => 21],
            ['url' => 'traffic.php', 'dwell' => 75, 'from' => 16, 'to' => 20],
        ],
        'Weekly planner' => [
            ['url' => 'glance.php', 'dwell' => 90, 'from' => 6, 'to' => 21],
            ['url' => 'calendar.php', 'dwell' => 90, 'from' => 6, 'to' => 21],
            ['url' => 'weather.php', 'dwell' => 120],
        ],
        'Security wall' => [
            ['url' => 'kev.php', 'dwell' => 60],
            ['url' => 'cve.php', 'dwell' => 45],
            ['url' => 'certexp.php', 'dwell' => 60],
            ['url' => 'phish.php', 'dwell' => 60],
            ['url' => 'ransomware.php', 'dwell' => 60],
            ['url' => 'hibp.php', 'dwell' => 45],
        ],
    ];
    $out = [];
    foreach ($raw as $name => $pages) {
        $filtered = rotation_playlist_filter_pages_for_profile($pages);
        if ($filtered !== []) {
            $out[$name] = $filtered;
        }
    }

    return $out;
}

function rotation_playlist_template_is_builtin(string $name): bool
{
    return array_key_exists(trim($name), rotation_playlist_builtin_templates());
}

/**
 * Normalize stored template (legacy page list or {owner, pages}).
 * @return array{owner: ?string, pages: list<array<string,mixed>>}|null
 */
function rotation_playlist_template_normalize_entry(mixed $raw): ?array
{
    if (!is_array($raw)) {
        return null;
    }
    if (array_key_exists('pages', $raw) && is_array($raw['pages'])) {
        $owner = trim((string)($raw['owner'] ?? ''));
        $pages = rotation_parse_pages_rows($raw['pages']);
        if ($pages === []) {
            return null;
        }

        return [
            'owner' => $owner !== '' ? $owner : null,
            'pages' => $pages,
        ];
    }
    $pages = rotation_parse_pages_rows($raw);
    if ($pages === []) {
        return null;
    }

    return ['owner' => null, 'pages' => $pages];
}

/** @return array<string,array{owner: ?string, pages: list<array<string,mixed>>}> */
function rotation_playlist_templates_stored(): array
{
    $raw = cfg('rotation.PLAYLIST_TEMPLATES', []);
    if (!is_array($raw)) {
        return [];
    }
    $out = [];
    foreach ($raw as $name => $entry) {
        if (!is_string($name) || trim($name) === '') {
            continue;
        }
        $normalized = rotation_playlist_template_normalize_entry($entry);
        if ($normalized === null) {
            continue;
        }
        $out[trim($name)] = $normalized;
    }
    ksort($out, SORT_NATURAL | SORT_FLAG_CASE);

    return $out;
}

function rotation_playlist_template_session_is_super(): bool
{
    if (!function_exists('admin_is_super')) {
        require_once __DIR__ . '/users_lib.php';
    }

    return admin_is_super();
}

function rotation_playlist_template_session_user_id(): ?string
{
    if (!function_exists('admin_user_id')) {
        require_once __DIR__ . '/users_lib.php';
    }
    $uid = admin_user_id();

    return ($uid !== null && $uid !== '') ? $uid : null;
}

/** Site templates (owner null) and the user's own templates; super sees all saved. */
function rotation_playlist_template_visible_to_session(array $entry): bool
{
    if (rotation_playlist_template_session_is_super()) {
        return true;
    }
    $owner = $entry['owner'] ?? null;
    if ($owner === null) {
        return true;
    }
    $uid = rotation_playlist_template_session_user_id();

    return $uid !== null && $owner === $uid;
}

/** @return array<string,list<array<string,mixed>>> Saved templates visible to the current admin session. */
function rotation_playlist_templates(): array
{
    $out = [];
    foreach (rotation_playlist_templates_stored() as $name => $entry) {
        if (!rotation_playlist_template_visible_to_session($entry)) {
            continue;
        }
        $out[$name] = $entry['pages'];
    }

    return $out;
}

/** Built-in presets plus saved templates visible to the current session. */
function rotation_playlist_templates_all(): array
{
    $merged = rotation_playlist_builtin_templates();
    foreach (rotation_playlist_templates() as $name => $pages) {
        $merged[$name] = $pages;
    }
    ksort($merged, SORT_NATURAL | SORT_FLAG_CASE);

    return $merged;
}

/** @return array<string,array{owner: ?string, pages: list<array<string,mixed>>}>|null */
function rotation_playlist_template_stored_entry(string $name): ?array
{
    $name = trim($name);
    if ($name === '') {
        return null;
    }
    $stored = rotation_playlist_templates_stored();

    return $stored[$name] ?? null;
}

function rotation_playlist_template_scope_label(array $entry): string
{
    if (($entry['owner'] ?? null) === null) {
        return 'site';
    }
    if (rotation_playlist_template_session_is_super()) {
        if (!function_exists('admin_username_for_id')) {
            require_once __DIR__ . '/users_lib.php';
        }

        return admin_username_for_id((string)$entry['owner']);
    }

    return 'mine';
}

/**
 * UI + JS metadata for template permissioning.
 * @return array<string,array{builtin:bool,scope:string,can_delete:bool,page_count:int}>
 */
function rotation_playlist_template_meta_for_session(): array
{
    $meta = [];
    foreach (rotation_playlist_builtin_templates() as $name => $pages) {
        $meta[$name] = [
            'builtin' => true,
            'scope' => 'builtin',
            'can_delete' => false,
            'page_count' => count($pages),
        ];
    }
    foreach (rotation_playlist_templates_stored() as $name => $entry) {
        if (!rotation_playlist_template_visible_to_session($entry)) {
            continue;
        }
        $meta[$name] = [
            'builtin' => false,
            'scope' => rotation_playlist_template_scope_label($entry),
            'can_delete' => rotation_playlist_template_can_delete($name),
            'page_count' => count($entry['pages']),
        ];
    }
    ksort($meta, SORT_NATURAL | SORT_FLAG_CASE);

    return $meta;
}

function rotation_playlist_template_can_delete(string $name): bool
{
    if (rotation_playlist_template_is_builtin($name)) {
        return false;
    }
    $entry = rotation_playlist_template_stored_entry($name);
    if ($entry === null) {
        return false;
    }
    if (rotation_playlist_template_session_is_super()) {
        return true;
    }
    $uid = rotation_playlist_template_session_user_id();
    if ($uid === null) {
        return false;
    }
    $owner = $entry['owner'] ?? null;

    return $owner !== null && $owner === $uid;
}

function rotation_playlist_template_can_save_overwrite(string $name): bool
{
    $name = trim($name);
    if ($name === '' || rotation_playlist_template_is_builtin($name)) {
        return false;
    }
    $entry = rotation_playlist_template_stored_entry($name);
    if ($entry === null) {
        return true;
    }
    if (rotation_playlist_template_session_is_super()) {
        return true;
    }
    if (!rotation_playlist_template_visible_to_session($entry)) {
        return false;
    }
    $uid = rotation_playlist_template_session_user_id();
    if ($uid === null) {
        return false;
    }
    $owner = $entry['owner'] ?? null;

    return $owner !== null && $owner === $uid;
}

/** @param list<array<string,mixed>> $pages */
function rotation_playlist_template_save(string $name, array $pages): bool
{
    $name = trim($name);
    if ($name === '' || strlen($name) > 80) {
        return false;
    }
    if (!rotation_playlist_template_can_save_overwrite($name)) {
        return false;
    }
    $pages = rotation_parse_pages_rows($pages);
    if ($pages === []) {
        return false;
    }
    $owner = rotation_playlist_template_session_is_super()
        ? null
        : rotation_playlist_template_session_user_id();
    if ($owner === null && !rotation_playlist_template_session_is_super()) {
        return false;
    }

    return cfg_update(static function (array $conf) use ($name, $pages, $owner): array {
        $templates = is_array($conf['rotation.PLAYLIST_TEMPLATES'] ?? null)
            ? $conf['rotation.PLAYLIST_TEMPLATES'] : [];
        $templates[$name] = [
            'owner' => $owner,
            'pages' => $pages,
        ];
        $conf['rotation.PLAYLIST_TEMPLATES'] = $templates;

        return $conf;
    });
}

function rotation_playlist_template_delete(string $name): bool
{
    $name = trim($name);
    if ($name === '' || !rotation_playlist_template_can_delete($name)) {
        return false;
    }

    return cfg_update(static function (array $conf) use ($name): array {
        $templates = is_array($conf['rotation.PLAYLIST_TEMPLATES'] ?? null)
            ? $conf['rotation.PLAYLIST_TEMPLATES'] : [];
        if (!array_key_exists($name, $templates)) {
            return $conf;
        }
        unset($templates[$name]);
        if ($templates === []) {
            unset($conf['rotation.PLAYLIST_TEMPLATES']);
        } else {
            $conf['rotation.PLAYLIST_TEMPLATES'] = $templates;
        }

        return $conf;
    });
}
