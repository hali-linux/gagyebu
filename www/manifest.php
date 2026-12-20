<?php
/**
 * 홈 화면에 추가(PWA) 정보
 */
require __DIR__ . '/app/bootstrap.php';

header('Content-Type: application/manifest+json; charset=UTF-8');
header('Cache-Control: public, max-age=3600');

echo json_encode([
    'name' => app_name(),
    'short_name' => str_cut(app_name(), 12),
    'description' => '영수증과 함께 기록하는 우리집 지출 가계부',
    'lang' => 'ko',
    'start_url' => './index.php',
    'scope' => './',
    'display' => 'standalone',
    'background_color' => '#F4F2ED',
    'theme_color' => '#6149A1',
    'icons' => [
        ['src' => 'assets/img/icon-192.png?v=' . APP_VERSION, 'sizes' => '192x192', 'type' => 'image/png'],
        ['src' => 'assets/img/icon-512.png?v=' . APP_VERSION, 'sizes' => '512x512', 'type' => 'image/png'],
        ['src' => 'assets/img/icon-maskable-512.png?v=' . APP_VERSION, 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
        ['src' => 'assets/img/icon.svg?v=' . APP_VERSION, 'sizes' => 'any', 'type' => 'image/svg+xml'],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
