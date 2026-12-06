<?php
declare(strict_types=1);

// Lightweight, base-path-aware web app manifest for Chrome installation.
$script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/assets/site_manifest.php'));
$basePath = dirname(dirname($script));
$basePath = rtrim($basePath, '/') . '/';
if ($basePath === '//') $basePath = '/';

$manifest = [
    'id' => $basePath,
    'name' => 'AnMirai',
    'short_name' => 'AnMirai',
    'description' => 'AnMirai portal',
    'start_url' => $basePath . 'index.php',
    'scope' => $basePath,
    'display' => 'standalone',
    'background_color' => '#ffffff',
    'theme_color' => '#084484',
    'icons' => [
        ['src' => $basePath . 'assets/app-icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => $basePath . 'assets/app-icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => $basePath . 'assets/app-icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
];

header('Content-Type: application/manifest+json; charset=UTF-8');
header('Cache-Control: public, max-age=3600');
header('X-Content-Type-Options: nosniff');
echo json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

