<?php
declare(strict_types=1);

/*
 * 统一入口
 *
 * - /api/*        → app/api
 * - /admin-api/*  → app/admin
 * - /h5, /manage  → 静态前端（Nginx 直接处理；内置服务器由本文件兜底）
 */

$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$uri = rtrim($uri, '/') ?: '/';

// 静态文件直接返回
$file = __DIR__ . str_replace('/', DIRECTORY_SEPARATOR, $uri);
if ($uri !== '/' && is_file($file) && !str_ends_with($uri, '/' ) && !str_starts_with($uri, '/api') && !str_starts_with($uri, '/admin-api')) {
    return false;
}

if ($uri === '/' || $uri === '') {
    header('Location: /h5/');
    exit;
}

// 前端单页应用入口
if (preg_match('#^/(h5|manage)#', $uri)) {
    $app  = str_starts_with($uri, '/h5') ? 'h5' : 'manage';
    $html = __DIR__ . '/' . $app . '/index.html';
    if (is_file($html)) {
        header('Content-Type: text/html; charset=utf-8');
        readfile($html);
        return true;
    }
}

require __DIR__ . '/index.php';
